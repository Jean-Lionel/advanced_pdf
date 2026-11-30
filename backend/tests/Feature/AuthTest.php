<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_visitor_can_register_and_gets_a_free_plan(): void
    {
        $this->postJson('/api/auth/register', [
            'name' => 'Aline Niyonzima',
            'email' => 'aline@example.com',
            'password' => 'Secret123',
            'password_confirmation' => 'Secret123',
            'locale' => 'en',
        ])
            ->assertCreated()
            ->assertJsonPath('data.email', 'aline@example.com')
            ->assertJsonPath('data.locale', 'en')
            ->assertJsonPath('data.plan.tier', 'free');

        $user = User::where('email', 'aline@example.com')->firstOrFail();
        $this->assertNotNull($user->profile);
        $this->assertSame('free', $user->activeSubscription->plan);
        $this->assertAuthenticatedAs($user, 'web');
    }

    public function test_registration_validates_input(): void
    {
        $this->user(attributes: ['email' => 'taken@example.com']);

        $this->postJson('/api/auth/register', [
            'name' => '',
            'email' => 'taken@example.com',
            'password' => 'short',
            'password_confirmation' => 'different',
        ])->assertUnprocessable()->assertJsonValidationErrors(['name', 'email', 'password']);
    }

    public function test_a_user_can_log_in_and_out(): void
    {
        $user = $this->user();

        $this->postJson('/api/auth/login', ['email' => $user->email, 'password' => 'password'])
            ->assertOk()
            ->assertJsonPath('data.id', $user->id);
        $this->assertAuthenticatedAs($user, 'web');

        $this->getJson('/api/auth/user')->assertOk()->assertJsonPath('data.email', $user->email);

        $this->postJson('/api/auth/logout')->assertNoContent();
        $this->assertGuest('web');
    }

    public function test_wrong_credentials_are_rejected(): void
    {
        $user = $this->user();

        $this->postJson('/api/auth/login', ['email' => $user->email, 'password' => 'wrong-password'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('email');
        $this->assertGuest('web');
    }

    public function test_login_is_rate_limited(): void
    {
        $user = $this->user();

        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/auth/login', ['email' => $user->email, 'password' => 'nope']);
        }

        $this->postJson('/api/auth/login', ['email' => $user->email, 'password' => 'password'])->assertStatus(429);
    }

    public function test_guests_cannot_reach_the_api(): void
    {
        $this->getJson('/api/auth/user')->assertUnauthorized();
        $this->getJson('/api/documents')->assertUnauthorized();
        $this->getJson('/api/dashboard')->assertUnauthorized();
    }

    public function test_forgot_password_does_not_reveal_whether_an_account_exists(): void
    {
        Notification::fake();
        $user = $this->user();

        $known = $this->postJson('/api/auth/forgot-password', ['email' => $user->email])->assertOk()->json('message');
        $unknown = $this->postJson('/api/auth/forgot-password', ['email' => 'nobody@example.com'])->assertOk()->json('message');

        $this->assertSame($known, $unknown);
        Notification::assertSentTo($user, ResetPassword::class, function (ResetPassword $notification) use ($user) {
            $url = $notification->toMail($user)->actionUrl;

            return str_starts_with($url, config('app.frontend_url').'/reset-password?token=');
        });
    }

    public function test_a_password_can_be_reset_with_a_valid_token(): void
    {
        $user = $this->user();
        $token = Password::createToken($user);

        $this->postJson('/api/auth/reset-password', [
            'token' => $token,
            'email' => $user->email,
            'password' => 'NewSecret123',
            'password_confirmation' => 'NewSecret123',
        ])->assertOk();

        $this->postJson('/api/auth/login', ['email' => $user->email, 'password' => 'NewSecret123'])->assertOk();
    }

    public function test_an_invalid_reset_token_is_rejected(): void
    {
        $user = $this->user();

        $this->postJson('/api/auth/reset-password', [
            'token' => 'invalid',
            'email' => $user->email,
            'password' => 'NewSecret123',
            'password_confirmation' => 'NewSecret123',
        ])->assertUnprocessable();
    }

    public function test_a_user_can_update_profile_and_password(): void
    {
        $user = $this->user();

        $this->actingAs($user)->patchJson('/api/profile', ['name' => 'New Name', 'locale' => 'en', 'company' => 'ACME'])
            ->assertOk()
            ->assertJsonPath('data.name', 'New Name')
            ->assertJsonPath('data.profile.company', 'ACME');

        $this->putJson('/api/profile/password', [
            'current_password' => 'wrong',
            'password' => 'Another123',
            'password_confirmation' => 'Another123',
        ])->assertUnprocessable()->assertJsonValidationErrors('current_password');

        $this->putJson('/api/profile/password', [
            'current_password' => 'password',
            'password' => 'Another123',
            'password_confirmation' => 'Another123',
        ])->assertOk();
    }

    public function test_responses_follow_the_requested_language(): void
    {
        $this->withHeader('X-Locale', 'fr')
            ->postJson('/api/auth/login', ['email' => 'x@example.com', 'password' => 'bad'])
            ->assertJsonPath('errors.email.0', 'Ces identifiants ne correspondent à aucun compte.');
    }
}
