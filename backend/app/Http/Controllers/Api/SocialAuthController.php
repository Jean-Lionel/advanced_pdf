<?php

namespace App\Http\Controllers\Api;

use App\Actions\Accounts\ClaimGuest;
use App\Actions\Accounts\CreateAccount;
use App\Http\Controllers\Controller;
use App\Models\SocialAccount;
use App\Models\User;
use App\Services\ActivityLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Laravel\Socialite\Contracts\User as ProviderUser;
use Laravel\Socialite\Facades\Socialite;
use Symfony\Component\HttpFoundation\RedirectResponse as SymfonyRedirect;
use Throwable;

/**
 * Sign-in with Google or GitHub. These are full-page navigations (web routes with a session);
 * errors go back to the SPA login page as ?error=code.
 */
class SocialAuthController extends Controller
{
    /** Session key: identity waiting for the owner of an existing account to sign in with a password. */
    public const PENDING = 'social.pending';

    public function __construct(
        private readonly ActivityLogger $activity,
        private readonly CreateAccount $accounts,
        private readonly ClaimGuest $claim,
    ) {}

    /** @return list<string> Providers with credentials on this server. */
    public static function enabled(): array
    {
        return array_values(array_filter(
            ['google', 'github'],
            fn (string $provider) => filled(config("services.{$provider}.client_id")) && filled(config("services.{$provider}.client_secret")),
        ));
    }

    public function providers(): JsonResponse
    {
        return response()->json(['data' => self::enabled()]);
    }

    public function redirect(Request $request, string $provider): SymfonyRedirect
    {
        abort_unless(in_array($provider, self::enabled(), true), 404);

        $target = $request->query('redirect');
        $request->session()->put('social.redirect', is_string($target) && preg_match('#^/(?![/\\\\])[^\s\\\\]*$#', $target) ? $target : '/dashboard');
        $request->session()->put('social.locale', $request->query('locale') === 'en' ? 'en' : 'fr');

        return Socialite::driver($provider)->redirect();
    }

    public function callback(Request $request, string $provider): RedirectResponse
    {
        abort_unless(in_array($provider, self::enabled(), true), 404);

        if ($request->has('error')) {
            return $this->fail('social_cancelled');
        }

        try {
            $identity = Socialite::driver($provider)->user();
        } catch (Throwable $exception) {
            report($exception);

            return $this->fail('social_failed');
        }

        $user = SocialAccount::where('provider', $provider)->where('provider_id', (string) $identity->getId())->first()?->user;

        if ($user === null) {
            $email = $this->verifiedEmail($provider, $identity);
            if ($email === null) {
                return $this->fail('social_email');
            }

            $user = User::where('email', $email)->first();
            if ($user !== null && $user->email_verified_at === null) {
                // Anyone can register with an address they do not own. Linking here would let that
                // person share the account, so its password is required first.
                $request->session()->put(self::PENDING, ['provider' => $provider, 'id' => (string) $identity->getId(), 'email' => $email]);

                return $this->fail('social_link');
            }

            $user ??= $this->accounts->handle([
                'name' => Str::limit($identity->getName() ?: $identity->getNickname() ?: Str::before($email, '@'), 120, ''),
                'email' => $email,
                'password' => Str::random(40),
                'locale' => $request->session()->get('social.locale', 'fr'),
            ], emailVerified: true);

            self::link($user, $provider, (string) $identity->getId());
        }

        $target = $request->session()->pull('social.redirect', '/dashboard');
        $guest = $request->user();
        Auth::guard('web')->login($user, remember: true);
        $request->session()->regenerate();
        $this->claim->handle($guest, $user);
        $this->activity->log($user, 'auth.login', null, ['provider' => $provider]);

        return redirect()->away(config('app.frontend_url').$target);
    }

    public static function link(User $user, string $provider, string $providerId): void
    {
        $user->socialAccounts()->updateOrCreate(['provider' => $provider], ['provider_id' => $providerId]);
    }

    /** Socialite only returns GitHub's primary address when it is verified; Google says so explicitly. */
    private function verifiedEmail(string $provider, ProviderUser $identity): ?string
    {
        $email = $identity->getEmail();
        if (blank($email) || ($provider === 'google' && ! ($identity->getRaw()['email_verified'] ?? false))) {
            return null;
        }

        return Str::lower($email);
    }

    private function fail(string $code): RedirectResponse
    {
        return redirect()->away(config('app.frontend_url').'/login?'.http_build_query(['error' => $code]));
    }
}
