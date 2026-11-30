<?php

namespace Tests\Feature;

use App\Enums\PlanTier;
use App\Jobs\RunPdfTask;
use App\Models\Document;
use App\Models\PdfProcessingTask;
use App\Models\UsageStatistic;
use App\Models\User;
use App\Pdf\EngineRegistry;
use App\Support\ImagePdfWriter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;
use ZipArchive;

/**
 * End-to-end tests of the Phase 2 tools on real PDF files, with the real qpdf and Ghostscript binaries.
 */
class PdfToolsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['qpdf', 'ghostscript', 'poppler'] as $engine) {
            if (! app(EngineRegistry::class)->get($engine)->isAvailable()) {
                $this->markTestSkipped("{$engine} is not installed.");
            }
        }
        app(EngineRegistry::class)->flush();
        Storage::fake('local');
    }

    // ---------- helpers ----------

    private function runTool(User $user, string $tool, array $payload): TestResponse
    {
        return $this->actingAs($user)->postJson("/api/pdf/{$tool}", $payload);
    }

    /** @return list<Document> */
    private function outputs(TestResponse $response): array
    {
        $task = PdfProcessingTask::findOrFail($response->json('data.id'));
        $this->assertSame('completed', $task->status->value, 'Task failed: '.$task->error_code.' '.$task->logs()->pluck('message')->implode(' | '));

        return array_map(fn (string $id) => Document::findOrFail($id), $task->output_document_ids);
    }

    /** Text of each page (the test PDFs print "Page N" on every page). */
    private function pageTexts(Document $document): array
    {
        $text = Process::run(['pdftotext', '-layout', $document->absolutePath(), '-'])->output();

        return array_map(fn (string $page) => preg_match('/Page \d+|Cover title|Image/', $page, $m) ? $m[0] : trim($page), array_slice(explode("\f", $text), 0, -1));
    }

    /** /Rotate of each page as reported by pdfinfo. */
    private function rotations(Document $document): array
    {
        $info = Process::run(['pdfinfo', '-f', '1', '-l', '9999', $document->absolutePath()])->output();
        preg_match_all('/Page\s+\d+ rot:\s+(\d+)/', $info, $m);

        return array_map('intval', $m[1]);
    }

    /** A PDF holding one noisy (hard to compress) photo-like image. */
    private function imagePdf(string $name, int $width = 1600, int $height = 1200): UploadedFile
    {
        $image = imagecreatetruecolor($width, $height);
        for ($y = 0; $y < $height; $y += 4) {
            for ($x = 0; $x < $width; $x += 4) {
                imagefilledrectangle($image, $x, $y, $x + 3, $y + 3, imagecolorallocate($image, ($x * $y) % 255, ($x + $y) % 255, random_int(0, 255)));
            }
        }
        $jpg = tempnam(sys_get_temp_dir(), 'img').'.jpg';
        imagejpeg($image, $jpg, 95);
        $pdf = tempnam(sys_get_temp_dir(), 'imgpdf').'.pdf';
        (new ImagePdfWriter)->write($jpg, $pdf);

        return new UploadedFile($pdf, $name, 'application/pdf', null, true);
    }

    // ---------- merge ----------

    public function test_merge_combines_files_images_and_a_cover_with_selection_and_rotation(): void
    {
        $user = $this->user();
        $folder = $user->folders()->create(['name' => 'Dossier']);
        $a = $this->uploadedDocument($user, 'A.pdf', 3);
        $a->update(['folder_id' => $folder->id]);
        $b = $this->uploadedDocument($user, 'B.pdf', 4);
        $image = Document::findOrFail($this->upload($user, UploadedFile::fake()->image('scan.png', 600, 800))->json('data.id'));

        $response = $this->runTool($user, 'merge', [
            'files' => [
                ['document_id' => $a->id, 'pages' => '3,1'],
                ['document_id' => $image->id, 'rotate' => 90],
                ['document_id' => $b->id, 'pages' => '2-3', 'rotate' => 180],
            ],
            'cover_title' => 'Cover title',
        ])->assertAccepted()->assertJsonPath('data.status', 'completed');

        [$merged] = $this->outputs($response);

        $this->assertSame(6, $merged->page_count);
        $this->assertSame('A (fusionné).pdf', $merged->name);
        $this->assertSame($folder->id, $merged->folder_id, 'Results are saved next to the first input.');
        $this->assertSame(['Cover title', 'Page 3', 'Page 1', '', 'Page 2', 'Page 3'], $this->pageTexts($merged));
        $this->assertSame([0, 0, 0, 90, 180, 180], $this->rotations($merged));
        $this->assertNotNull($merged->thumbnail_path);
        $this->assertSame(1, UsageStatistic::where('user_id', $user->id)->where('tool', 'merge-pdf')->value('tasks_count'));
    }

    public function test_merge_validates_inputs(): void
    {
        $user = $this->user();
        $mine = $this->uploadedDocument($user, 'mine.pdf', 2);
        $theirs = $this->uploadedDocument($this->user(), 'theirs.pdf', 2);

        $this->runTool($user, 'merge', ['files' => [['document_id' => $mine->id]]])
            ->assertUnprocessable()->assertJsonValidationErrors('files');

        $this->runTool($user, 'merge', ['files' => [['document_id' => $mine->id], ['document_id' => $theirs->id]]])
            ->assertUnprocessable()->assertJsonValidationErrors('files.1.document_id');

        $this->runTool($user, 'merge', ['files' => [['document_id' => $mine->id, 'pages' => '1-9'], ['document_id' => $mine->id]]])
            ->assertUnprocessable()->assertJsonValidationErrors('files.0.pages');

        $mine->delete();
        $this->runTool($user, 'merge', ['files' => [['document_id' => $mine->id], ['document_id' => $mine->id]]])
            ->assertUnprocessable();

        $this->assertSame(0, PdfProcessingTask::count());
    }

    // ---------- split ----------

    public function test_split_every_page_creates_a_folder_and_a_zip(): void
    {
        $user = $this->user();
        $source = $this->uploadedDocument($user, 'Rapport.pdf', 3);

        $response = $this->runTool($user, 'split', ['document_id' => $source->id, 'mode' => 'every_page'])->assertAccepted();
        $parts = $this->outputs($response);

        $this->assertCount(3, $parts);
        $this->assertSame(['Rapport (pages 1).pdf', 'Rapport (pages 2).pdf', 'Rapport (pages 3).pdf'], array_map(fn ($d) => $d->name, $parts));
        $this->assertSame(['Page 2'], $this->pageTexts($parts[1]));
        $folder = $user->folders()->where('name', 'Rapport – séparé')->firstOrFail();
        $this->assertTrue(collect($parts)->every(fn ($d) => $d->folder_id === $folder->id));

        $zip = $this->get("/api/processing/{$response->json('data.id')}/download")->assertOk()->assertHeader('Content-Type', 'application/zip');
        $file = $zip->baseResponse->getFile()->getPathname();
        $archive = new ZipArchive;
        $archive->open($file);
        $this->assertSame(3, $archive->numFiles);
    }

    public function test_split_by_ranges_after_pages_groups_and_size(): void
    {
        $user = $this->user();
        $source = $this->uploadedDocument($user, 'Long.pdf', 10);

        $ranges = $this->outputs($this->runTool($user, 'split', ['document_id' => $source->id, 'mode' => 'ranges', 'ranges' => ['1-3', '8-end', '5']]));
        $this->assertSame([3, 3, 1], array_map(fn ($d) => $d->page_count, $ranges));

        $after = $this->outputs($this->runTool($user, 'split', ['document_id' => $source->id, 'mode' => 'after', 'after' => '2, 7']));
        $this->assertSame([2, 5, 3], array_map(fn ($d) => $d->page_count, $after));

        $groups = $this->outputs($this->runTool($user, 'split', ['document_id' => $source->id, 'mode' => 'every_n', 'n' => 4]));
        $this->assertSame([4, 4, 2], array_map(fn ($d) => $d->page_count, $groups));

        // Four image pages of ~0.3 MB each, split into files of at most 0.7 MB.
        $images = array_map(fn ($i) => $this->imagePdf("p{$i}.pdf", 800, 600)->getRealPath(), range(1, 4));
        $heavy = tempnam(sys_get_temp_dir(), 'heavy').'.pdf';
        Process::run(['qpdf', '--empty', '--pages', ...$images, '--', $heavy])->throw();
        $heavyDoc = Document::findOrFail($this->upload($user, new UploadedFile($heavy, 'Heavy.pdf', 'application/pdf', null, true))->json('data.id'));
        $bySize = $this->outputs($this->runTool($user, 'split', ['document_id' => $heavyDoc->id, 'mode' => 'size', 'max_size_mb' => 0.7]));
        $this->assertGreaterThan(1, count($bySize));
        $this->assertSame(4, array_sum(array_map(fn ($d) => $d->page_count, $bySize)));

        $this->runTool($user, 'split', ['document_id' => $source->id, 'mode' => 'ranges', 'ranges' => ['4-12']])
            ->assertUnprocessable()->assertJsonValidationErrors('ranges.0');
    }

    // ---------- organize ----------

    public function test_organize_reorders_duplicates_rotates_and_inserts_pages(): void
    {
        $user = $this->user();
        $main = $this->uploadedDocument($user, 'Main.pdf', 3);
        $other = $this->uploadedDocument($user, 'Other.pdf', 2);

        $response = $this->runTool($user, 'organize', [
            'document_id' => $main->id,
            'pages' => [
                ['page' => 3],
                ['page' => 1, 'rotate' => 90],
                ['blank' => true],
                ['page' => 1, 'rotate' => 270],
                ['document_id' => $other->id, 'page' => 2],
            ],
        ])->assertAccepted();

        [$result] = $this->outputs($response);
        $this->assertSame('Main (organisé).pdf', $result->name);
        $this->assertSame(['Page 3', 'Page 1', '', 'Page 1', 'Page 2'], $this->pageTexts($result));
        $this->assertSame([0, 90, 0, 270, 0], $this->rotations($result));

        $this->runTool($user, 'organize', ['document_id' => $main->id, 'pages' => [['page' => 4]]])
            ->assertUnprocessable()->assertJsonValidationErrors('pages.0.page');
    }

    // ---------- rotate / delete / extract ----------

    public function test_rotate_delete_and_extract_pages(): void
    {
        $user = $this->user();
        $doc = $this->uploadedDocument($user, 'Doc.pdf', 5);

        [$rotated] = $this->outputs($this->runTool($user, 'rotate-pages', ['document_id' => $doc->id, 'angle' => 90, 'pages' => '2,4']));
        $this->assertSame([0, 90, 0, 90, 0], $this->rotations($rotated));

        [$all] = $this->outputs($this->runTool($user, 'rotate-pages', ['document_id' => $doc->id, 'angle' => 180]));
        $this->assertSame([180, 180, 180, 180, 180], $this->rotations($all));

        [$deleted] = $this->outputs($this->runTool($user, 'delete-pages', ['document_id' => $doc->id, 'pages' => '1, 3-4']));
        $this->assertSame(['Page 2', 'Page 5'], $this->pageTexts($deleted));
        $this->assertSame('Doc (pages supprimées).pdf', $deleted->name);

        $this->runTool($user, 'delete-pages', ['document_id' => $doc->id, 'pages' => '1-end'])
            ->assertUnprocessable()->assertJsonValidationErrors('pages');

        [$extracted] = $this->outputs($this->runTool($user, 'extract-pages', ['document_id' => $doc->id, 'pages' => '5, 2', 'output_name' => 'Sélection']));
        $this->assertSame(['Page 5', 'Page 2'], $this->pageTexts($extracted));
        $this->assertSame('Sélection.pdf', $extracted->name);

        $this->runTool($user, 'extract-pages', ['document_id' => $doc->id])->assertUnprocessable()->assertJsonValidationErrors('pages');
        $this->runTool($user, 'rotate-pages', ['document_id' => $doc->id, 'angle' => 45])->assertUnprocessable()->assertJsonValidationErrors('angle');
    }

    // ---------- compress ----------

    public function test_compress_reduces_image_heavy_pdfs_and_reports_sizes(): void
    {
        $user = $this->user();
        $doc = Document::findOrFail($this->upload($user, $this->imagePdf('Photos.pdf'))->assertCreated()->json('data.id'));

        $response = $this->runTool($user, 'compress', ['document_id' => $doc->id, 'level' => 'strong'])->assertAccepted();
        [$compressed] = $this->outputs($response);

        $result = PdfProcessingTask::find($response->json('data.id'))->result;
        $this->assertSame($doc->size_bytes, $result['original_bytes']);
        $this->assertSame($compressed->size_bytes, $result['output_bytes']);
        $this->assertLessThan($doc->size_bytes, $compressed->size_bytes);
        $this->assertGreaterThan(0, $result['reduction_percent']);
        $this->assertFalse($result['already_optimized']);
        $this->assertSame('Photos (compressé).pdf', $compressed->name);

        $custom = $this->runTool($user, 'compress', ['document_id' => $doc->id, 'level' => 'custom', 'dpi' => 72, 'quality' => 40, 'grayscale' => true, 'strip_metadata' => true]);
        $this->assertCount(1, $this->outputs($custom));
    }

    public function test_compress_keeps_the_original_when_nothing_can_be_gained(): void
    {
        $user = $this->user();
        $doc = $this->uploadedDocument($user, 'Tiny.pdf', 1);
        $before = Document::count();

        $response = $this->runTool($user, 'compress', ['document_id' => $doc->id, 'level' => 'low']);

        $this->assertSame([], $this->outputs($response));
        $this->assertTrue($response->json('data.result.already_optimized'));
        $this->assertSame($before, Document::count());
    }

    // ---------- errors, limits, access ----------

    public function test_password_protected_pdfs_are_refused_with_a_clear_message(): void
    {
        $user = $this->user();
        $plain = $this->pdfFile('plain.pdf', 2);
        $locked = tempnam(sys_get_temp_dir(), 'locked').'.pdf';
        Process::run(['qpdf', '--encrypt', 'secret', 'owner', '256', '--', $plain->getRealPath(), $locked])->throw();

        $doc = Document::findOrFail($this->upload($user, new UploadedFile($locked, 'locked.pdf', 'application/pdf', null, true))->json('data.id'));

        $this->runTool($user, 'compress', ['document_id' => $doc->id, 'level' => 'recommended'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('document_id')
            ->assertJsonPath('errors.document_id.0', fn (string $m) => str_contains($m, 'mot de passe'));
    }

    public function test_daily_limit_and_unavailable_engines_are_enforced(): void
    {
        $user = $this->user(PlanTier::Free);
        $user->activeSubscription->update(['daily_task_limit' => 1]);
        $doc = $this->uploadedDocument($user, 'Doc.pdf', 2);

        $this->runTool($user, 'rotate-pages', ['document_id' => $doc->id, 'angle' => 90])->assertAccepted();
        $this->runTool($user, 'rotate-pages', ['document_id' => $doc->id, 'angle' => 90])->assertStatus(429);

        $other = $this->user(PlanTier::Premium);
        $otherDoc = $this->uploadedDocument($other, 'Doc.pdf', 2);
        config(['pdf.binaries.qpdf' => '/nonexistent/qpdf']);
        app(EngineRegistry::class)->flush();

        $this->runTool($other, 'rotate-pages', ['document_id' => $otherDoc->id, 'angle' => 90])
            ->assertUnprocessable()->assertJsonValidationErrors('tool');
        $this->actingAs($other)->getJson('/api/tools')
            ->assertJsonPath('tools.'.array_search('merge-pdf', array_keys(config('tools.tools'))).'.status', 'unavailable');
    }

    public function test_tasks_are_private_and_can_be_listed_cancelled_and_retried(): void
    {
        Queue::fake();
        $user = $this->user();
        $doc = $this->uploadedDocument($user, 'Doc.pdf', 3);

        $id = $this->runTool($user, 'rotate-pages', ['document_id' => $doc->id, 'angle' => 90])
            ->assertAccepted()->assertJsonPath('data.status', 'pending')->json('data.id');
        Queue::assertPushed(RunPdfTask::class);

        $intruder = $this->user();
        $this->actingAs($intruder)->getJson("/api/processing/{$id}")->assertNotFound();
        $this->actingAs($intruder)->get("/api/processing/{$id}/download")->assertNotFound();
        $this->actingAs($intruder)->postJson("/api/processing/{$id}/cancel")->assertNotFound();
        $this->actingAs($intruder)->getJson('/api/processing')->assertJsonCount(0, 'data');

        $this->actingAs($user)->getJson('/api/processing')->assertJsonCount(1, 'data')->assertJsonPath('data.0.inputs.0.name', 'Doc.pdf');
        $this->postJson("/api/processing/{$id}/cancel")->assertOk()->assertJsonPath('data.status', 'cancelled');
        $this->postJson("/api/processing/{$id}/cancel")->assertStatus(409);

        // The queued job does nothing for a cancelled task.
        (new RunPdfTask($id))->handle(app(\App\Services\DocumentStore::class), app(\App\Services\ActivityLogger::class));
        $this->assertSame('cancelled', PdfProcessingTask::find($id)->status->value);
        $this->assertSame([], PdfProcessingTask::find($id)->output_document_ids ?? []);

        $retry = $this->postJson("/api/processing/{$id}/retry")->assertAccepted()->json('data.id');
        $this->assertNotSame($id, $retry);
        $this->assertSame(['angle' => 90], PdfProcessingTask::find($retry)->options);
    }

    public function test_failures_are_reported_without_leaking_internals(): void
    {
        $user = $this->user();
        $doc = $this->uploadedDocument($user, 'Doc.pdf', 2);
        // Corrupt the stored file after upload: the engine will fail.
        file_put_contents($doc->absolutePath(), '%PDF-1.4 garbage');

        $response = $this->runTool($user, 'rotate-pages', ['document_id' => $doc->id, 'angle' => 90])->assertAccepted();

        $task = PdfProcessingTask::findOrFail($response->json('data.id'));
        $this->assertSame('failed', $task->status->value);
        $this->assertSame('processing_failed', $task->error_code);
        $this->assertStringNotContainsString('qpdf', $response->json('data.error_message'));
        $this->assertGreaterThan(0, $task->logs()->where('level', 'error')->count());
        $this->assertDirectoryDoesNotExist(storage_path('app/processing/'.$task->id));
    }
}
