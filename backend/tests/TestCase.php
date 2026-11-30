<?php

namespace Tests;

use App\Enums\PlanTier;
use App\Models\Document;
use App\Models\Subscription;
use App\Models\User;
use App\Support\SimplePdfWriter;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Http\UploadedFile;
use Illuminate\Testing\TestResponse;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Requests look like they come from the SPA, so Sanctum starts a session (stateful API).
        $this->withHeaders(['Origin' => 'http://localhost:5173', 'Referer' => 'http://localhost:5173/', 'Accept' => 'application/json']);
    }

    protected function user(PlanTier $plan = PlanTier::Free, array $attributes = []): User
    {
        $user = User::factory()->create($attributes);
        $user->profile()->create([]);
        $user->subscriptions()->create(Subscription::attributesFor($plan));

        return $user;
    }

    /** A real, valid PDF upload. */
    protected function pdfFile(string $name = 'report.pdf', int $pages = 3): UploadedFile
    {
        $writer = new SimplePdfWriter;
        for ($i = 1; $i <= $pages; $i++) {
            $writer->addPage("Page {$i}", ['Advanced PDF test document']);
        }
        $path = tempnam(sys_get_temp_dir(), 'apdf').'.pdf';
        $writer->save($path);

        return new UploadedFile($path, $name, 'application/pdf', null, true);
    }

    protected function upload(User $user, ?UploadedFile $file = null, array $extra = []): TestResponse
    {
        return $this->actingAs($user)->post('/api/documents/upload', ['file' => $file ?? $this->pdfFile(), ...$extra]);
    }

    protected function uploadedDocument(User $user, string $name = 'report.pdf', int $pages = 3): Document
    {
        $id = $this->upload($user, $this->pdfFile($name, $pages))->assertCreated()->json('data.id');

        return Document::findOrFail($id);
    }
}
