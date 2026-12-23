<?php

namespace Tests\Feature;

use App\Actions\Processing\StartProcessingTask;
use App\Models\ActivityLog;
use App\Models\Document;
use App\Models\SocialAccount;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as ProviderUser;
use Tests\TestCase;

class GuestAndSocialTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake((string) config('pdf.disk'));
        foreach (['google', 'github'] as $provider) {
            config(["services.{$provider}.client_id" => 'id', "services.{$provider}.client_secret" => 'secret']);
        }
    }

    private function guest(): User
    {
        $id = $this->postJson('/api/auth/guest')->assertOk()
            ->assertJsonPath('data.is_guest', true)->assertJsonPath('data.email', null)
            ->assertJsonPath('data.plan.tier', 'guest')->json('data.id');

        return User::findOrFail($id);
    }

    /** Uploads through the visitor's own session. */
    private function guestDocument(): Document
    {
        return Document::findOrFail($this->post('/api/documents/upload', ['file' => $this->pdfFile()])->assertCreated()->json('data.id'));
    }

    private function identity(string $email = 'aline@example.com', bool $verified = true, string $id = 'g-1'): void
    {
        $user = (new ProviderUser)->setRaw(['email_verified' => $verified])->map(['id' => $id, 'name' => 'Aline', 'email' => $email]);
        Socialite::shouldReceive('driver->user')->andReturn($user);
    }

    public function test_the_catalogue_is_public(): void
    {
        $this->getJson('/api/tools')->assertOk()->assertJsonPath('favorites', []);
    }

    public function test_a_visitor_can_process_a_pdf_without_an_account(): void
    {
        $guest = $this->guest();
        $this->postJson('/api/auth/guest')->assertOk()->assertJsonPath('data.id', $guest->id);
        $document = $this->guestDocument();

        $task = $this->postJson('/api/pdf/rotate-pages', ['document_id' => $document->id, 'pages' => '1', 'angle' => 90])->assertAccepted()->json('data.id');
        $this->getJson("/api/processing/{$task}")->assertOk()->assertJsonPath('data.status', 'completed');
        $this->get("/api/processing/{$task}/download")->assertOk();
    }

    public function test_a_visitor_cannot_use_account_features_or_other_peoples_files(): void
    {
        $other = $this->uploadedDocument($this->user());
        $this->app['auth']->forgetGuards();
        $this->guest();

        $this->getJson("/api/documents/{$other->id}")->assertNotFound();
        $this->getJson('/api/dashboard')->assertForbidden();
        $this->getJson('/api/workflows')->assertForbidden();
        $this->patchJson('/api/profile', ['name' => 'X'])->assertForbidden();
        $this->getJson('/api/admin')->assertForbidden();
    }

    public function test_registering_keeps_the_visitors_files(): void
    {
        $guest = $this->guest();
        $document = $this->guestDocument();

        $this->postJson('/api/auth/register', ['name' => 'Aline', 'email' => 'aline@example.com', 'password' => 'Secret123', 'password_confirmation' => 'Secret123'])
            ->assertCreated()->assertJsonPath('data.is_guest', false)->assertJsonPath('data.plan.tier', 'free');

        $this->assertModelMissing($guest);
        $this->assertSame('aline@example.com', $document->fresh()->user->email);
        $this->app['auth']->forgetGuards(); // the test process caches the previous user
        $this->get("/api/documents/{$document->id}/file")->assertOk();
    }

    public function test_logging_in_keeps_the_visitors_files(): void
    {
        $account = $this->user();
        $guest = $this->guest();
        $document = $this->guestDocument();

        $this->postJson('/api/auth/login', ['email' => $account->email, 'password' => 'password'])->assertOk()->assertJsonPath('data.id', $account->id);

        $this->assertModelMissing($guest);
        $this->assertSame($account->id, $document->fresh()->user_id);
    }

    public function test_leaving_deletes_the_visitors_files(): void
    {
        $guest = $this->guest();
        $document = $this->guestDocument();
        $disk = Storage::disk((string) config('pdf.disk'));
        $disk->assertExists($document->storage_path);

        $this->postJson('/api/auth/logout')->assertNoContent();

        $disk->assertMissing($document->storage_path);
        $this->assertModelMissing($guest);
        $this->assertSame(0, ActivityLog::count());
    }

    public function test_only_expired_visitors_are_purged(): void
    {
        $member = $this->user();
        $kept = $this->uploadedDocument($member);
        $this->app['auth']->forgetGuards();
        $guest = $this->guest();
        $document = $this->guestDocument();

        $this->artisan('guests:purge')->assertSuccessful();
        $this->assertModelExists($guest);

        $this->travel(121)->minutes();
        $this->artisan('guests:purge')->assertSuccessful();

        $this->assertModelMissing($guest);
        $disk = Storage::disk((string) config('pdf.disk'));
        $disk->assertMissing($document->storage_path);
        $disk->assertExists($kept->storage_path);
        $this->assertModelExists($member);
    }

    public function test_activity_postpones_expiry(): void
    {
        $guest = $this->guest();
        $this->app['auth']->forgetGuards();
        $this->travel(60)->minutes();
        $this->getJson('/api/auth/user')->assertOk();
        $this->travel(90)->minutes();
        $this->artisan('guests:purge');
        $this->assertModelExists($guest);
    }

    public function test_html_conversion_needs_an_account(): void
    {
        $guest = $this->guest();
        $this->expectExceptionObject(ValidationException::withMessages(['tool' => __('auth.account_required')]));
        config(['tools.tools.html-to-pdf.engines' => []]);
        app(StartProcessingTask::class)->handle($guest, 'html-to-pdf', [], []);
    }

    public function test_visitor_sessions_are_limited_per_forwarded_ip(): void
    {
        config(['pdf.guest.sessions_per_hour' => 1]);
        $this->withHeader('X-Forwarded-For', '203.0.113.1')->postJson('/api/auth/guest')->assertOk();
        $this->withHeader('X-Forwarded-For', '203.0.113.1')->postJson('/api/auth/guest')->assertStatus(429);
        $this->withHeader('X-Forwarded-For', '203.0.113.2')->postJson('/api/auth/guest')->assertOk();
    }

    public function test_only_configured_providers_are_offered(): void
    {
        config(['services.github.client_id' => null]);
        $this->getJson('/api/auth/providers')->assertJsonPath('data', ['google']);
        $this->get('/api/auth/github/redirect')->assertNotFound();
        $location = $this->get('/api/auth/google/redirect')->assertRedirect()->headers->get('Location');
        $this->assertStringStartsWith('https://accounts.google.com/', $location);
        $this->assertStringContainsString(urlencode('/api/auth/google/callback'), $location);
    }

    public function test_a_new_google_user_gets_an_account_and_keeps_their_files(): void
    {
        $this->guest();
        $document = $this->guestDocument();
        $this->identity();

        $this->withSession(['social.redirect' => '/documents'])->get('/api/auth/google/callback?code=x')
            ->assertRedirect(config('app.frontend_url').'/documents');

        $user = User::where('email', 'aline@example.com')->firstOrFail();
        $this->assertAuthenticatedAs($user, 'web');
        $this->assertNotNull($user->email_verified_at);
        $this->assertSame($user->id, $document->fresh()->user_id);
    }

    public function test_a_linked_identity_signs_in_even_if_the_email_changed(): void
    {
        $user = $this->user();
        $user->socialAccounts()->create(['provider' => 'github', 'provider_id' => '42']);
        $this->identity('new@example.com', id: '42');

        $this->get('/api/auth/github/callback?code=x')->assertRedirect(config('app.frontend_url').'/dashboard');
        $this->assertAuthenticatedAs($user, 'web');
    }

    public function test_an_unverified_account_is_linked_only_after_its_password(): void
    {
        $user = $this->user(attributes: ['email' => 'aline@example.com', 'email_verified_at' => null]);
        $this->identity();

        $this->get('/api/auth/google/callback?code=x')->assertRedirect(config('app.frontend_url').'/login?error=social_link');
        $this->assertGuest('web');
        $this->assertSame(0, SocialAccount::count());

        $this->postJson('/api/auth/login', ['email' => $user->email, 'password' => 'password'])->assertOk();
        $this->assertDatabaseHas('social_accounts', ['user_id' => $user->id, 'provider' => 'google', 'provider_id' => 'g-1']);
    }

    public function test_an_unverified_google_email_and_a_refusal_are_rejected(): void
    {
        $this->identity(verified: false);
        $this->get('/api/auth/google/callback?code=x')->assertRedirect(config('app.frontend_url').'/login?error=social_email');
        $this->get('/api/auth/google/callback?error=access_denied')->assertRedirect(config('app.frontend_url').'/login?error=social_cancelled');
        $this->assertSame(0, User::count());
    }

    public function test_the_return_address_must_be_local(): void
    {
        foreach (['//evil.test', 'https://evil.test', '/\\evil.test'] as $target) {
            $this->get('/api/auth/google/redirect?'.http_build_query(['redirect' => $target]))->assertSessionHas('social.redirect', '/dashboard');
        }
        $this->get('/api/auth/google/redirect?redirect=/tools/merge-pdf')->assertSessionHas('social.redirect', '/tools/merge-pdf');
    }
}
