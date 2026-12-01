<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SignatureTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    public function test_a_user_can_manage_private_signatures_and_default_selection(): void
    {
        $user = $this->user();
        $this->actingAs($user);

        $first = $this->post('/api/signatures', [
            'name' => 'Handwritten',
            'type' => 'drawn',
            'image' => UploadedFile::fake()->image('signature.png', 320, 100),
        ])->assertCreated()
            ->assertJsonPath('data.name', 'Handwritten')
            ->assertJsonPath('data.type', 'drawn')
            ->assertJsonPath('data.is_default', true);

        $firstId = $first->json('data.id');
        $firstPath = $user->signatures()->findOrFail($firstId)->storage_path;
        Storage::disk('local')->assertExists($firstPath);

        $secondId = $this->post('/api/signatures', [
            'name' => 'Typed',
            'type' => 'typed',
            'font' => 'script',
            'is_default' => true,
            'image' => UploadedFile::fake()->image('typed.png', 320, 100),
        ])->assertCreated()->json('data.id');

        $this->assertFalse($user->signatures()->findOrFail($firstId)->is_default);
        $this->getJson('/api/signatures')->assertOk()->assertJsonCount(2, 'data');
        $this->get("/api/signatures/{$firstId}/image")
            ->assertOk()
            ->assertHeader('Content-Type', 'image/png')
            ->assertHeader('Cache-Control', 'no-store, private');

        $this->putJson("/api/signatures/{$secondId}/default")
            ->assertOk()
            ->assertJsonPath('data.is_default', true);

        $this->deleteJson("/api/signatures/{$secondId}")->assertNoContent();
        $this->assertTrue($user->signatures()->findOrFail($firstId)->is_default);
    }

    public function test_signature_images_are_private_and_input_is_validated(): void
    {
        $owner = $this->user();
        $other = $this->user();
        $signatureId = $this->actingAs($owner)->post('/api/signatures', [
            'name' => 'Initials',
            'type' => 'uploaded',
            'image' => UploadedFile::fake()->image('initials.png'),
        ])->assertCreated()->json('data.id');

        $this->actingAs($other)->get("/api/signatures/{$signatureId}/image")->assertNotFound();
        $this->post('/api/signatures', [
            'name' => 'Invalid',
            'type' => 'other',
            'image' => UploadedFile::fake()->image('signature.png'),
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['type']);
    }
}
