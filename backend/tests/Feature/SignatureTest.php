<?php

namespace Tests\Feature;

use App\Models\Signature;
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

    private function png(int $w = 400, int $h = 120): UploadedFile
    {
        return UploadedFile::fake()->image('signature.png', $w, $h);
    }

    public function test_a_user_can_manage_private_signatures_and_default_selection(): void
    {
        $user = $this->user();
        $this->actingAs($user);

        $first = $this->post('/api/signatures', [
            'name' => 'Handwritten',
            'type' => 'drawn',
            'image' => $this->png(320, 100),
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
            'font' => 'Great Vibes',
            'is_default' => true,
            'image' => $this->png(320, 100),
        ])->assertCreated()->json('data.id');

        $this->assertFalse($user->signatures()->findOrFail($firstId)->is_default);
        $this->getJson('/api/signatures')->assertOk()->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.id', $secondId)
            ->assertJsonPath('data.1.is_default', false);
        $this->get($first->json('data.image_url'))
            ->assertOk()
            ->assertHeader('Content-Type', 'image/png')
            ->assertHeader('Cache-Control', 'no-store, private');

        $this->putJson("/api/signatures/{$firstId}/default")
            ->assertOk()
            ->assertJsonPath('data.is_default', true);
        $this->assertFalse(Signature::find($secondId)->is_default);

        $this->patchJson("/api/signatures/{$secondId}", ['name' => 'Initiales', 'is_default' => true])
            ->assertOk()->assertJsonPath('data.name', 'Initiales');
        $this->assertFalse(Signature::find($firstId)->is_default);

        $secondPath = Signature::find($secondId)->storage_path;
        $this->deleteJson("/api/signatures/{$secondId}")->assertNoContent();
        Storage::disk('local')->assertMissing($secondPath);
        $this->assertTrue($user->signatures()->findOrFail($firstId)->is_default);
    }

    public function test_input_is_validated(): void
    {
        $this->actingAs($this->user());

        $this->post('/api/signatures', ['name' => 'X', 'type' => 'uploaded', 'image' => UploadedFile::fake()->create('s.pdf', 10, 'application/pdf')])
            ->assertUnprocessable()->assertJsonValidationErrors('image');
        $this->post('/api/signatures', ['name' => 'X', 'type' => 'uploaded', 'image' => $this->png(5000, 100)])
            ->assertUnprocessable()->assertJsonValidationErrors('image');
        $this->post('/api/signatures', ['name' => 'X', 'type' => 'certified', 'image' => $this->png()])
            ->assertUnprocessable()->assertJsonValidationErrors('type');
        $this->post('/api/signatures', ['name' => 'Photo', 'type' => 'uploaded', 'image' => UploadedFile::fake()->image('s.jpg', 300, 100)])
            ->assertCreated();
    }

    public function test_the_library_is_limited_and_private(): void
    {
        $owner = $this->user();
        $this->actingAs($owner);
        for ($i = 0; $i < 20; $i++) {
            $this->post('/api/signatures', ['name' => "S{$i}", 'type' => 'drawn', 'image' => $this->png()])->assertCreated();
        }
        $this->post('/api/signatures', ['name' => 'One too many', 'type' => 'drawn', 'image' => $this->png()])
            ->assertUnprocessable()->assertJsonValidationErrors('image');

        $signature = Signature::where('user_id', $owner->id)->first();
        $intruder = $this->user();
        $this->actingAs($intruder)->getJson('/api/signatures')->assertJsonCount(0, 'data');
        $this->get("/api/signatures/{$signature->id}/image")->assertNotFound();
        $this->patchJson("/api/signatures/{$signature->id}", ['name' => 'pwned'])->assertNotFound();
        $this->putJson("/api/signatures/{$signature->id}/default")->assertNotFound();
        $this->deleteJson("/api/signatures/{$signature->id}")->assertNotFound();
    }
}
