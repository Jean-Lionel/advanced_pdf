<?php

namespace Tests\Feature;

use App\Enums\PlanTier;
use App\Models\ActivityLog;
use App\Models\Document;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DocumentUploadTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    public function test_a_pdf_upload_is_stored_privately_and_inspected(): void
    {
        $user = $this->user();

        $response = $this->upload($user, $this->pdfFile('Contrat client.pdf', 4))
            ->assertCreated()
            ->assertJsonPath('data.name', 'Contrat client.pdf')
            ->assertJsonPath('data.kind', 'pdf')
            ->assertJsonPath('data.page_count', 4)
            ->assertJsonPath('data.status', 'uploaded');

        $document = Document::findOrFail($response->json('data.id'));

        $this->assertStringStartsWith("documents/{$user->id}/", $document->storage_path);
        $this->assertStringNotContainsString('Contrat', $document->storage_path, 'Stored file names must not reuse client input.');
        Storage::disk('local')->assertExists($document->storage_path);
        Storage::disk('local')->assertExists($document->thumbnail_path);
        $this->assertSame(hash_file('sha256', $document->absolutePath()), $document->checksum_sha256);
        $this->assertNotNull($response->json('data.thumbnail_url'));
        $this->assertTrue(ActivityLog::where('action', 'document.uploaded')->where('subject_id', $document->id)->exists());
    }

    public function test_an_image_upload_gets_a_thumbnail(): void
    {
        $user = $this->user();
        $image = UploadedFile::fake()->image('scan.png', 800, 1100);

        $id = $this->upload($user, $image)->assertCreated()->assertJsonPath('data.kind', 'image')->json('data.id');

        $this->assertNotNull(Document::find($id)->thumbnail_path);
    }

    public function test_a_file_whose_content_does_not_match_its_extension_is_rejected(): void
    {
        $user = $this->user();
        $fake = UploadedFile::fake()->createWithContent('invoice.pdf', '<html><script>alert(1)</script></html>');

        $this->upload($user, $fake)->assertUnprocessable()->assertJsonValidationErrors('file');
        $this->assertSame(0, Document::count());
    }

    public function test_unsupported_extensions_are_rejected(): void
    {
        $user = $this->user();
        $exe = UploadedFile::fake()->createWithContent('setup.exe', 'MZ binary');

        $this->upload($user, $exe)->assertUnprocessable()->assertJsonValidationErrors('file');
    }

    public function test_files_above_the_plan_limit_are_rejected(): void
    {
        $user = $this->user(PlanTier::Free);
        $user->activeSubscription->update(['max_file_size_bytes' => 1024]);

        $this->upload($user, $this->pdfFile(pages: 30))->assertUnprocessable()->assertJsonValidationErrors('file');
    }

    public function test_uploads_beyond_the_storage_quota_are_rejected(): void
    {
        $user = $this->user();
        $user->activeSubscription->update(['storage_quota_bytes' => 2000]);

        $this->upload($user)->assertCreated();
        $this->upload($user)->assertUnprocessable()->assertJsonValidationErrors('file');
    }

    public function test_a_password_protected_or_broken_pdf_is_still_stored(): void
    {
        $user = $this->user();
        $broken = UploadedFile::fake()->createWithContent('broken.pdf', "%PDF-1.4\nthis is not a valid pdf body");

        $this->upload($user, $broken)->assertCreated()->assertJsonPath('data.status', 'failed');
    }

    public function test_uploading_into_another_users_folder_is_rejected(): void
    {
        $owner = $this->user();
        $folder = $owner->folders()->create(['name' => 'Private']);

        $this->upload($this->user(), null, ['folder_id' => $folder->id])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('folder_id');
    }

    public function test_client_file_names_are_sanitised(): void
    {
        $user = $this->user();

        $this->upload($user, $this->pdfFile("../../etc/pass\x01wd.pdf"))
            ->assertCreated()
            ->assertJsonPath('data.name', 'passwd.pdf');
    }
}
