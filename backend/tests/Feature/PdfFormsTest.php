<?php

namespace Tests\Feature;

use App\Models\Document;
use App\Models\PdfProcessingTask;
use App\Pdf\EngineRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Forms and links: the browser rebuilds the PDF with pdf-lib, the server validates and normalises it.
 * tests/Fixtures/form.pdf was produced by pdf-lib (text field, checkbox, radio group, dropdown, link).
 */
class PdfFormsTest extends TestCase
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

    private function formFile(): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'form').'.pdf';
        copy(base_path('tests/Fixtures/form.pdf'), $path);

        return new UploadedFile($path, 'form.pdf', 'application/pdf', null, true);
    }

    private function fieldCount(Document $document): int
    {
        $json = json_decode(Process::run(['qpdf', '--json', '--json-key=acroform', $document->absolutePath()])->output(), true);

        return count($json['acroform']['fields'] ?? []);
    }

    public function test_a_form_built_in_the_browser_is_saved_as_a_copy_with_its_fields(): void
    {
        $user = $this->user();
        $doc = $this->uploadedDocument($user, 'Inscription.pdf', 1);

        $response = $this->actingAs($user)->post('/api/pdf/forms', [
            'document_id' => $doc->id, 'file' => $this->formFile(), 'mode' => 'copy', 'fields' => 4, 'links' => 1,
        ])->assertAccepted()->assertJsonPath('data.status', 'completed')->assertJsonPath('data.result.links', 1);

        $copy = Document::findOrFail(PdfProcessingTask::find($response->json('data.id'))->output_document_ids[0]);
        $this->assertSame('Inscription (formulaire).pdf', $copy->name);
        $this->assertSame(5, $this->fieldCount($copy), 'Form fields survive normalisation.');
        $this->assertSame(0, $this->fieldCount($doc->fresh()));
        $this->assertSame([], Storage::disk('local')->allFiles('client-uploads'), 'The upload is deleted after use.');
    }

    public function test_saving_in_place_keeps_the_previous_version(): void
    {
        $user = $this->user();
        $doc = $this->uploadedDocument($user, 'Contrat.pdf', 1);

        $this->actingAs($user)->post('/api/pdf/forms', ['document_id' => $doc->id, 'file' => $this->formFile(), 'mode' => 'replace'])
            ->assertAccepted();

        $this->assertSame(5, $this->fieldCount($doc->fresh()));
        $this->assertSame(1, $doc->versions()->count());
    }

    public function test_invalid_or_mismatching_files_are_rejected(): void
    {
        $user = $this->user();
        $doc = $this->uploadedDocument($user, 'Deux pages.pdf', 2);

        $this->actingAs($user)->post('/api/pdf/forms', ['document_id' => $doc->id, 'file' => $this->formFile(), 'mode' => 'copy'])
            ->assertUnprocessable()->assertJsonValidationErrors('file');

        $this->post('/api/pdf/forms', [
            'document_id' => $doc->id, 'file' => UploadedFile::fake()->createWithContent('x.pdf', '%PDF-1.4 broken'), 'mode' => 'copy',
        ])->assertUnprocessable()->assertJsonValidationErrors('file');

        $this->assertSame(0, PdfProcessingTask::count());
        $this->assertSame([], Storage::disk('local')->allFiles('client-uploads'));
    }
}
