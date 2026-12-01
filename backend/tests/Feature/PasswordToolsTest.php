<?php

namespace Tests\Feature;

use App\Jobs\RunPdfTask;
use App\Models\PdfProcessingTask;
use App\Pdf\EngineRegistry;
use App\Pdf\Engines\QpdfEngine;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PasswordToolsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        config()->set('app.key', 'base64:'.base64_encode(random_bytes(32)));
        config()->set('tools.tools.protect-pdf.engines', []);
        config()->set('tools.tools.unlock-pdf.engines', []);
    }

    public function test_passwords_are_encrypted_in_tasks_and_never_returned_by_the_api(): void
    {
        Queue::fake();
        $user = $this->user();
        $document = $this->uploadedDocument($user);
        $document->update(['page_count' => 3]);

        $response = $this->actingAs($user)->postJson('/api/pdf/protect-pdf', [
            'document_id' => $document->id,
            'password' => 'secure passphrase',
            'password_confirmation' => 'secure passphrase',
        ])->assertAccepted()
            ->assertJsonMissingPath('data.options.password_ciphertext');

        $task = PdfProcessingTask::findOrFail($response->json('data.id'));
        $ciphertext = $task->options['password_ciphertext'];
        $this->assertNotSame('secure passphrase', $ciphertext);
        $this->assertSame('secure passphrase', Crypt::decryptString($ciphertext));

        $this->actingAs($user)->getJson("/api/processing/{$task->id}")
            ->assertOk()
            ->assertJsonMissingPath('data.options.password_ciphertext');
        Queue::assertPushed(RunPdfTask::class);
    }

    public function test_unlock_accepts_an_encrypted_document_but_rejects_missing_password(): void
    {
        Queue::fake();
        $user = $this->user();
        $document = $this->uploadedDocument($user);
        $document->update([
            'page_count' => null,
            'status' => 'failed',
            'metadata' => ['pdf' => ['encrypted' => true]],
        ]);

        $this->actingAs($user)->postJson('/api/pdf/unlock-pdf', [
            'document_id' => $document->id,
        ])->assertUnprocessable()->assertJsonValidationErrors('password');

        $response = $this->actingAs($user)->postJson('/api/pdf/unlock-pdf', [
            'document_id' => $document->id,
            'password' => 'known-password',
        ])->assertAccepted()
            ->assertJsonMissingPath('data.options.password_ciphertext');

        $task = PdfProcessingTask::findOrFail($response->json('data.id'));
        $this->assertSame('known-password', Crypt::decryptString($task->options['password_ciphertext']));
    }

    public function test_qpdf_can_encrypt_and_decrypt_with_passwords_outside_process_arguments(): void
    {
        $qpdf = app(EngineRegistry::class)->get('qpdf');
        if (! $qpdf->isAvailable()) {
            $this->markTestSkipped('qpdf is not installed.');
        }

        $workDir = sys_get_temp_dir().DIRECTORY_SEPARATOR.'advanced-pdf-qpdf-'.bin2hex(random_bytes(8));
        File::ensureDirectoryExists($workDir, 0700);
        $input = $this->pdfFile('source.pdf', 2)->getRealPath();
        $protected = $workDir.DIRECTORY_SEPARATOR.'protected.pdf';
        $unlocked = $workDir.DIRECTORY_SEPARATOR.'unlocked.pdf';
        $password = '@secure passphrase';

        try {
            $qpdf->protect($input, $protected, $password, bin2hex(random_bytes(32)), $workDir);
            $this->assertTrue($qpdf->requiresPassword($protected));
            $this->assertSame([], glob($workDir.DIRECTORY_SEPARATOR.'qpdf-job-*.json') ?: []);

            $qpdf->unlock($protected, $unlocked, $password, $workDir);
            $this->assertFalse($qpdf->requiresPassword($unlocked));
            $this->assertSame(2, $qpdf->pageCount($unlocked));
            $this->assertSame([], glob($workDir.DIRECTORY_SEPARATOR.'qpdf-job-*.json') ?: []);
        } finally {
            File::deleteDirectory($workDir);
        }
    }

    public function test_watermark_overlay_is_private_hidden_from_api_and_removed_if_cancelled_while_pending(): void
    {
        Queue::fake();
        config()->set('tools.tools.add-watermark.engines', []);
        $user = $this->user();
        $document = $this->uploadedDocument($user);
        $document->update(['page_count' => 3]);
        $this->mock(QpdfEngine::class)->shouldReceive('pageCount')->once()->andReturn(3);

        $response = $this->actingAs($user)->post('/api/pdf/add-watermark', [
            'document_id' => $document->id,
            'overlay' => $this->pdfFile('watermark.pdf', 3),
        ])->assertAccepted()
            ->assertJsonMissingPath('data.options.overlay_path');

        $task = PdfProcessingTask::findOrFail($response->json('data.id'));
        $path = $task->options['overlay_path'];
        Storage::disk('local')->assertExists($path);

        $this->actingAs($user)->postJson("/api/processing/{$task->id}/cancel")->assertOk();
        Storage::disk('local')->assertMissing($path);
        $this->assertArrayNotHasKey('overlay_path', PdfProcessingTask::findOrFail($task->id)->options ?? []);
    }
}
