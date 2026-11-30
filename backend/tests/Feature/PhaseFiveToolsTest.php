<?php

namespace Tests\Feature;

use App\Models\Document;
use App\Models\PdfProcessingTask;
use App\Pdf\EngineRegistry;
use App\Support\ImagePdfWriter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Process;
use Tests\TestCase;
use ZipArchive;

class PhaseFiveToolsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        app(EngineRegistry::class)->flush();
    }

    public function test_pdf_to_text_and_excel_preserve_extracted_lines(): void
    {
        $this->requireEngine('poppler');
        $user = $this->user();
        $pdf = $this->uploadedDocument($user, 'Report.pdf', 2);

        $txtTask = $this->start($user, 'pdf-to-text', [$pdf->id]);
        $text = Document::findOrFail($txtTask->output_document_ids[0]);
        $this->assertSame('txt', $text->extension);
        $this->assertStringContainsString('Advanced PDF test document', file_get_contents($text->absolutePath()));

        $xlsxTask = $this->start($user, 'pdf-to-excel', [$pdf->id]);
        $xlsx = Document::findOrFail($xlsxTask->output_document_ids[0]);
        $zip = new ZipArchive;
        $this->assertSame(true, $zip->open($xlsx->absolutePath()));
        $sheet = $zip->getFromName('xl/worksheets/sheet1.xml');
        $zip->close();
        $this->assertStringContainsString('Advanced PDF test document', $sheet);
    }

    public function test_pdf_images_and_powerpoint_have_one_output_per_page(): void
    {
        $this->requireEngine('poppler');
        $user = $this->user();
        $pdf = $this->uploadedDocument($user, 'Pages.pdf', 2);

        $images = $this->start($user, 'pdf-to-png', [$pdf->id]);
        $this->assertCount(2, $images->output_document_ids);
        foreach ($images->output_document_ids as $id) {
            $this->assertSame('image', Document::findOrFail($id)->kind->value);
        }

        $slides = $this->start($user, 'pdf-to-powerpoint', [$pdf->id]);
        $powerpoint = Document::findOrFail($slides->output_document_ids[0]);
        $zip = new ZipArchive;
        $this->assertSame(true, $zip->open($powerpoint->absolutePath()));
        $this->assertNotFalse($zip->getFromName('ppt/slides/slide1.xml'));
        $this->assertNotFalse($zip->getFromName('ppt/slides/slide2.xml'));
        $zip->close();
    }

    public function test_pdf_to_word_creates_an_editable_docx(): void
    {
        $this->requireEngine('libreoffice');
        $user = $this->user();
        $pdf = $this->uploadedDocument($user, 'Text.pdf', 1);

        $task = $this->start($user, 'pdf-to-word', [$pdf->id]);
        $docx = Document::findOrFail($task->output_document_ids[0]);
        $this->assertSame('docx', $docx->extension);
        $zip = new ZipArchive;
        $this->assertSame(true, $zip->open($docx->absolutePath()));
        $this->assertNotFalse($zip->getFromName('word/document.xml'));
        $zip->close();
    }

    public function test_html_to_pdf_uses_only_owned_html_documents(): void
    {
        $this->requireEngine('libreoffice');
        $user = $this->user();
        $html = tempnam(sys_get_temp_dir(), 'phase5').'.html';
        file_put_contents($html, '<!doctype html><html><body><h1>Phase five HTML</h1></body></html>');
        $document = Document::findOrFail($this->upload($user, new UploadedFile($html, 'Page.html', 'text/html', null, true))->assertCreated()->json('data.id'));

        $task = $this->start($user, 'html-to-pdf', [$document->id]);
        $this->assertSame('pdf', Document::findOrFail($task->output_document_ids[0])->extension);
    }

    public function test_ocr_makes_a_scanned_pdf_searchable_when_the_engine_and_languages_are_installed(): void
    {
        $this->requireEngine('ocrmypdf');
        $user = $this->user();
        $image = imagecreatetruecolor(1800, 500);
        imagefill($image, 0, 0, imagecolorallocate($image, 255, 255, 255));
        $font = '/usr/share/fonts/truetype/dejavu/DejaVuSans.ttf';
        imagettftext($image, 100, 0, 80, 300, imagecolorallocate($image, 0, 0, 0), $font, 'SEARCHABLE TEST');
        $jpg = tempnam(sys_get_temp_dir(), 'ocr').'.jpg';
        imagejpeg($image, $jpg, 95);
        imagedestroy($image);
        $pdfPath = tempnam(sys_get_temp_dir(), 'ocr').'.pdf';
        (new ImagePdfWriter)->write($jpg, $pdfPath);
        $source = Document::findOrFail($this->upload($user, new UploadedFile($pdfPath, 'Scan.pdf', 'application/pdf', null, true))->assertCreated()->json('data.id'));

        $task = $this->start($user, 'ocr-pdf', [$source->id]);
        $output = Document::findOrFail($task->output_document_ids[0]);
        $text = Process::run(['pdftotext', $output->absolutePath(), '-'])->output();
        $this->assertStringContainsString('SEARCHABLE TEST', strtoupper($text));
    }

    public function test_image_to_pdf_and_word_to_pdf_convert_owned_documents(): void
    {
        $this->requireEngine('qpdf');
        $this->requireEngine('libreoffice');
        $user = $this->user();

        $image = Document::findOrFail($this->upload($user, UploadedFile::fake()->image('scan.png', 400, 600))->assertCreated()->json('data.id'));
        $pdfTask = $this->start($user, 'image-to-pdf', [$image->id]);
        $this->assertSame('pdf', Document::findOrFail($pdfTask->output_document_ids[0])->extension);

        $docxPath = tempnam(sys_get_temp_dir(), 'phase5').'.docx';
        $zip = new ZipArchive;
        $zip->open($docxPath, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/></Types>');
        $zip->addFromString('_rels/.rels', '<?xml version="1.0"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="word/document.xml"/></Relationships>');
        $zip->addFromString('word/document.xml', '<?xml version="1.0"?><w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:body><w:p><w:r><w:t>Phase five conversion test</w:t></w:r></w:p><w:sectPr/></w:body></w:document>');
        $zip->close();
        $word = Document::findOrFail($this->upload($user, new UploadedFile($docxPath, 'Test.docx', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', null, true))->assertCreated()->json('data.id'));
        $converted = $this->start($user, 'word-to-pdf', [$word->id]);
        $this->assertSame('pdf', Document::findOrFail($converted->output_document_ids[0])->extension);
    }

    public function test_conversion_validation_rejects_wrong_kind_and_other_users_documents(): void
    {
        $user = $this->user();
        $pdf = $this->uploadedDocument($user, 'Mine.pdf', 1);
        $other = $this->uploadedDocument($this->user(), 'Other.pdf', 1);

        $this->actingAs($user)->postJson('/api/pdf/word-to-pdf', ['document_ids' => [$pdf->id]])
            ->assertUnprocessable()->assertJsonValidationErrors('document_id');
        $this->actingAs($user)->postJson('/api/pdf/pdf-to-text', ['document_ids' => [$other->id]])
            ->assertUnprocessable()->assertJsonValidationErrors('document_ids.0');
        $this->assertSame(0, PdfProcessingTask::count());
    }

    private function requireEngine(string $engine): void
    {
        if (! app(EngineRegistry::class)->get($engine)->isAvailable()) {
            $this->markTestSkipped("{$engine} is not installed.");
        }
    }

    /** @param list<string> $ids */
    private function start($user, string $tool, array $ids): PdfProcessingTask
    {
        $response = $this->actingAs($user)->postJson("/api/pdf/{$tool}", ['document_ids' => $ids])->assertAccepted();
        $task = PdfProcessingTask::findOrFail($response->json('data.id'));
        $this->assertSame('completed', $task->status->value, 'Task failed: '.$task->error_code.' '.$task->logs()->pluck('message')->implode(' | '));

        return $task;
    }
}
