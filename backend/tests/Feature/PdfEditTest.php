<?php

namespace Tests\Feature;

use App\Models\Document;
use App\Models\PdfProcessingTask;
use App\Pdf\EngineRegistry;
use App\Support\SimplePdfWriter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Editor saves: the browser's overlay PDF is stamped on the original (copy or in place with versions).
 */
class PdfEditTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        if (! app(EngineRegistry::class)->get('qpdf')->isAvailable()) {
            $this->markTestSkipped('qpdf is not installed.');
        }
        app(EngineRegistry::class)->flush();
        Storage::fake('local');
    }

    private function overlay(int $pages, string $text = 'OVERLAY TEXT'): UploadedFile
    {
        $writer = new SimplePdfWriter;
        for ($i = 1; $i <= $pages; $i++) {
            $writer->addPage('', ['', '', '', '', '', '', '', '', '', "{$text} {$i}"]);
        }
        $path = tempnam(sys_get_temp_dir(), 'ov').'.pdf';
        $writer->save($path);

        return new UploadedFile($path, 'overlay.pdf', 'application/pdf', null, true);
    }

    private function text(Document $document): string
    {
        return Process::run(['pdftotext', $document->absolutePath(), '-'])->output();
    }

    public function test_saving_a_copy_stamps_the_overlay_and_keeps_the_original(): void
    {
        $user = $this->user();
        $doc = $this->uploadedDocument($user, 'Contrat.pdf', 2);

        $response = $this->actingAs($user)->post('/api/pdf/edit', [
            'document_id' => $doc->id, 'overlay' => $this->overlay(2), 'mode' => 'copy', 'objects' => 3,
        ])->assertAccepted()->assertJsonPath('data.status', 'completed');

        $task = PdfProcessingTask::findOrFail($response->json('data.id'));
        $copy = Document::findOrFail($task->output_document_ids[0]);

        $this->assertNotSame($doc->id, $copy->id);
        $this->assertSame('Contrat (modifié).pdf', $copy->name);
        $this->assertSame(2, $copy->page_count);
        $this->assertStringContainsString('Page 2', $this->text($copy), 'Original content is preserved.');
        $this->assertStringContainsString('OVERLAY TEXT 2', $this->text($copy));
        $this->assertStringNotContainsString('OVERLAY', $this->text($doc->fresh()));
        $this->assertSame([], Storage::disk('local')->files('overlays/'.$user->id), 'The uploaded overlay is deleted after use.');
    }

    public function test_saving_in_place_keeps_a_restorable_version(): void
    {
        $user = $this->user();
        $doc = $this->uploadedDocument($user, 'Rapport.pdf', 1);
        $originalChecksum = $doc->checksum_sha256;

        $response = $this->actingAs($user)->post('/api/pdf/edit', [
            'document_id' => $doc->id, 'overlay' => $this->overlay(1, 'SIGNED'), 'mode' => 'replace',
        ])->assertAccepted();

        $this->assertSame([$doc->id], PdfProcessingTask::find($response->json('data.id'))->output_document_ids);
        $doc->refresh();
        $this->assertStringContainsString('SIGNED', $this->text($doc));
        $this->assertSame('Rapport.pdf', $doc->name);

        $versions = $this->getJson("/api/documents/{$doc->id}/versions")->assertOk()->assertJsonCount(1, 'data');
        $this->get($versions->json('data.0.download_url'))->assertOk()->assertDownload('Rapport (v1).pdf');
        $this->assertGreaterThan($doc->size_bytes, $user->storageUsedBytes(), 'Versions count towards the quota.');

        $this->postJson("/api/documents/{$doc->id}/versions/{$versions->json('data.0.id')}/restore")->assertOk();
        $doc->refresh();
        $this->assertSame($originalChecksum, $doc->checksum_sha256);
        $this->assertStringNotContainsString('SIGNED', $this->text($doc));
        $this->getJson("/api/documents/{$doc->id}/versions")->assertJsonCount(1, 'data');

        // The overlay is gone, so an editor save cannot be replayed.
        $this->postJson("/api/processing/{$response->json('data.id')}/retry")->assertUnprocessable();
    }

    public function test_overlays_must_match_the_document(): void
    {
        $user = $this->user();
        $doc = $this->uploadedDocument($user, 'Doc.pdf', 3);
        $theirs = $this->uploadedDocument($this->user(), 'Theirs.pdf', 1);

        $this->actingAs($user)->post('/api/pdf/edit', ['document_id' => $doc->id, 'overlay' => $this->overlay(2), 'mode' => 'copy'])
            ->assertUnprocessable()->assertJsonValidationErrors('overlay');

        $this->post('/api/pdf/edit', ['document_id' => $theirs->id, 'overlay' => $this->overlay(1), 'mode' => 'copy'])
            ->assertUnprocessable()->assertJsonValidationErrors('document_id');

        $this->post('/api/pdf/edit', [
            'document_id' => $doc->id, 'overlay' => UploadedFile::fake()->createWithContent('x.pdf', 'not a pdf'), 'mode' => 'copy',
        ])->assertUnprocessable()->assertJsonValidationErrors('overlay');

        $this->assertSame(0, PdfProcessingTask::count());
        $this->assertSame([], Storage::disk('local')->allFiles('overlays'));
    }

    public function test_drafts_are_saved_per_user_and_private(): void
    {
        $user = $this->user();
        $doc = $this->uploadedDocument($user, 'Doc.pdf', 1);
        $state = ['version' => 1, 'pages' => [['objects' => [['type' => 'Textbox', 'text' => 'Bonjour é']]]]];

        $this->actingAs($user)->getJson("/api/documents/{$doc->id}/draft")->assertOk()->assertJsonPath('data', null);
        $this->putJson("/api/documents/{$doc->id}/draft", ['state' => $state])->assertOk();
        $this->getJson("/api/documents/{$doc->id}/draft")->assertJsonPath('data.state.pages.0.objects.0.text', 'Bonjour é');

        $intruder = $this->user();
        $this->actingAs($intruder)->getJson("/api/documents/{$doc->id}/draft")->assertNotFound();
        $this->actingAs($intruder)->putJson("/api/documents/{$doc->id}/draft", ['state' => $state])->assertNotFound();

        $this->actingAs($user)->deleteJson("/api/documents/{$doc->id}/draft")->assertNoContent();
        $this->getJson("/api/documents/{$doc->id}/draft")->assertJsonPath('data', null);
    }
}
