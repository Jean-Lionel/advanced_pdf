<?php

namespace Tests\Feature;

use App\Models\Document;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DocumentManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    public function test_users_never_see_or_touch_other_users_documents(): void
    {
        $owner = $this->user();
        $document = $this->uploadedDocument($owner);
        $intruder = $this->user();

        $this->actingAs($intruder);
        $this->getJson("/api/documents/{$document->id}")->assertNotFound();
        $this->get("/api/documents/{$document->id}/file")->assertNotFound();
        $this->get("/api/documents/{$document->id}/download")->assertNotFound();
        $this->get("/api/documents/{$document->id}/thumbnail")->assertNotFound();
        $this->patchJson("/api/documents/{$document->id}", ['name' => 'pwned'])->assertNotFound();
        $this->deleteJson("/api/documents/{$document->id}")->assertNotFound();
        $this->postJson("/api/documents/{$document->id}/link")->assertNotFound();
        $this->getJson('/api/documents')->assertOk()->assertJsonCount(0, 'data');

        $this->assertSame('report.pdf', $document->fresh()->name);
        $this->assertNull($document->fresh()->deleted_at);
    }

    public function test_the_owner_can_view_and_download_the_file(): void
    {
        $user = $this->user();
        $document = $this->uploadedDocument($user, 'Bilan.pdf');

        $this->actingAs($user)->get("/api/documents/{$document->id}/file")
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')
            ->assertHeader('X-Content-Type-Options', 'nosniff');

        $this->get("/api/documents/{$document->id}/download")
            ->assertOk()
            ->assertDownload('Bilan.pdf');
    }

    public function test_a_document_can_be_renamed_moved_tagged_and_favorited(): void
    {
        $user = $this->user();
        $document = $this->uploadedDocument($user);
        $folder = $user->folders()->create(['name' => 'Contrats']);
        $this->actingAs($user);

        $this->patchJson("/api/documents/{$document->id}", ['name' => 'Contrat signé.pdf', 'folder_id' => $folder->id])
            ->assertOk()
            ->assertJsonPath('data.name', 'Contrat signé.pdf')
            ->assertJsonPath('data.folder_id', $folder->id);

        $this->patchJson("/api/documents/{$document->id}", ['name' => '../evil'])->assertUnprocessable();

        $this->putJson("/api/documents/{$document->id}/tags", ['tags' => ['Client', 'Urgent']])
            ->assertOk()
            ->assertJsonCount(2, 'data.tags');
        $this->putJson("/api/documents/{$document->id}/tags", ['tags' => ['client']])
            ->assertJsonCount(1, 'data.tags')
            ->assertJsonPath('data.tags.0.name', 'Client');
        $this->assertSame(2, $user->tags()->count(), 'Existing tags are reused case-insensitively.');

        $this->postJson("/api/documents/{$document->id}/favorite")->assertJsonPath('is_favorite', true);
        $this->getJson("/api/documents/{$document->id}")->assertJsonPath('data.is_favorite', true);
        $this->postJson("/api/documents/{$document->id}/favorite")->assertJsonPath('is_favorite', false);
    }

    public function test_trash_restore_and_permanent_deletion(): void
    {
        $user = $this->user();
        $document = $this->uploadedDocument($user);
        $this->actingAs($user);

        $this->deleteJson("/api/documents/{$document->id}/force")->assertStatus(409);

        $this->deleteJson("/api/documents/{$document->id}")->assertNoContent();
        $this->getJson('/api/documents')->assertJsonCount(0, 'data');
        $this->getJson('/api/documents?trashed=1')->assertJsonCount(1, 'data');

        $this->postJson("/api/documents/{$document->id}/restore")->assertOk()->assertJsonPath('data.deleted_at', null);
        $this->getJson('/api/documents')->assertJsonCount(1, 'data');

        $this->deleteJson("/api/documents/{$document->id}");
        $this->deleteJson("/api/documents/{$document->id}/force")->assertNoContent();

        $this->assertNull(Document::withTrashed()->find($document->id));
        Storage::disk('local')->assertMissing($document->storage_path);
        Storage::disk('local')->assertMissing($document->thumbnail_path);
    }

    public function test_emptying_the_trash_deletes_only_trashed_documents_of_the_user(): void
    {
        $user = $this->user();
        $kept = $this->uploadedDocument($user, 'kept.pdf');
        $trashed = $this->uploadedDocument($user, 'old.pdf');
        $trashed->delete();
        $other = $this->uploadedDocument($this->user(), 'other.pdf');
        $other->delete();

        $this->actingAs($user)->deleteJson('/api/documents/trash')->assertOk()->assertJsonPath('deleted', 1);

        $this->assertNotNull(Document::find($kept->id));
        $this->assertNull(Document::withTrashed()->find($trashed->id));
        $this->assertNotNull(Document::withTrashed()->find($other->id));
    }

    public function test_listing_filters_search_and_sorting(): void
    {
        $user = $this->user();
        $invoice = $this->uploadedDocument($user, 'Facture mars.pdf', 1);
        $this->uploadedDocument($user, 'Rapport annuel.pdf', 5);
        $this->actingAs($user)->putJson("/api/documents/{$invoice->id}/tags", ['tags' => ['Comptabilité']]);
        $this->postJson("/api/documents/{$invoice->id}/favorite");

        $this->getJson('/api/documents?q=facture')->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'Facture mars.pdf');
        $this->getJson('/api/documents?q=comptab')->assertJsonCount(1, 'data');
        $this->getJson('/api/documents?q=100%25')->assertJsonCount(0, 'data');
        $this->getJson('/api/documents?favorites=1')->assertJsonCount(1, 'data');
        $this->getJson('/api/documents?kind=image')->assertJsonCount(0, 'data');
        $this->getJson('/api/documents?folder=root')->assertJsonCount(2, 'data');
        $this->getJson('/api/documents?sort=name&direction=asc')->assertJsonPath('data.0.name', 'Facture mars.pdf');
        $this->getJson('/api/documents?sort=password')->assertUnprocessable();
    }

    public function test_signed_links_download_without_a_session_and_expire(): void
    {
        $user = $this->user();
        $document = $this->uploadedDocument($user, 'Partage.pdf');

        $url = $this->actingAs($user)->postJson("/api/documents/{$document->id}/link")->assertOk()->json('url');
        $this->assertStringStartsWith('/api/', $url);

        $this->app['auth']->forgetGuards();
        $this->flushSession();

        $this->get($url)->assertOk()->assertDownload('Partage.pdf');
        $this->get($url.'x')->assertForbidden();

        $this->travel(16)->minutes();
        $this->get($url)->assertForbidden();
    }

    public function test_folders_can_be_managed_without_losing_documents(): void
    {
        $user = $this->user();
        $this->actingAs($user);

        $parent = $this->postJson('/api/folders', ['name' => 'Clients'])->assertCreated()->json('data.id');
        $this->postJson('/api/folders', ['name' => 'clients'])->assertUnprocessable()->assertJsonValidationErrors('name');
        $child = $this->postJson('/api/folders', ['name' => 'ACME', 'parent_id' => $parent])->assertCreated()->json('data.id');

        $this->patchJson("/api/folders/{$parent}", ['parent_id' => $child])->assertUnprocessable()->assertJsonValidationErrors('parent_id');

        $document = $this->uploadedDocument($user);
        $this->patchJson("/api/documents/{$document->id}", ['folder_id' => $child])->assertOk();

        $this->deleteJson("/api/folders/{$parent}")->assertNoContent();

        $this->assertSame(0, $user->folders()->count());
        $this->assertNull($document->fresh()->folder_id, 'Documents of a deleted folder go back to the root.');
    }

    public function test_dashboard_reports_the_users_stats(): void
    {
        $user = $this->user();
        $this->uploadedDocument($user, 'a.pdf', 2);
        $this->uploadedDocument($user, 'b.pdf', 3);
        $this->uploadedDocument($this->user(), 'not-mine.pdf', 9);

        $this->actingAs($user)->getJson('/api/dashboard')
            ->assertOk()
            ->assertJsonPath('stats.documents_total', 2)
            ->assertJsonPath('stats.pages_total', 5)
            ->assertJsonPath('stats.by_kind.pdf', 2)
            ->assertJsonCount(2, 'recent_documents')
            ->assertJsonPath('stats.storage_quota_bytes', $user->storageQuotaBytes());
    }

    public function test_tool_catalogue_reports_honest_statuses(): void
    {
        $user = $this->user();

        $response = $this->actingAs($user)->getJson('/api/tools')->assertOk();

        $this->assertCount(count(config('tools.tools')), $response->json('tools'));
        // Only implemented tools are offered; everything else is shown as coming soon.
        foreach ($response->json('tools') as $tool) {
            $implemented = config("tools.tools.{$tool['slug']}.implemented");
            $this->assertContains($tool['status'], $implemented ? ['available', 'unavailable'] : ['coming_soon'], $tool['slug']);
        }

        $this->postJson('/api/tools/merge-pdf/favorite')->assertJsonPath('is_favorite', true);
        $this->getJson('/api/tools')->assertJsonPath('favorites', ['merge-pdf']);
        $this->postJson('/api/tools/not-a-tool/favorite')->assertNotFound();
    }
}
