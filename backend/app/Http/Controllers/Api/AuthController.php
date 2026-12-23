<?php

namespace App\Http\Controllers\Api;

use App\Actions\Accounts\ClaimGuest;
use App\Actions\Accounts\CreateAccount;
use App\Actions\Accounts\PurgeGuest;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Requests\Auth\RegisterRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Services\ActivityLogger;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function __construct(
        private readonly ActivityLogger $activity,
        private readonly CreateAccount $accounts,
        private readonly ClaimGuest $claim,
    ) {}

    /** Starts a temporary session so a visitor can use the tools without an account. */
    public function guest(Request $request): JsonResponse
    {
        $user = $request->user();
        if ($user === null) {
            $user = $this->accounts->guest();
            Auth::guard('web')->login($user);
            $request->session()->regenerate();
        }

        return (new UserResource($user->load('profile', 'activeSubscription')))->response()->setStatusCode(200);
    }

    public function register(RegisterRequest $request): JsonResponse
    {
        $guest = $request->user();
        $user = $this->accounts->handle([
            ...$request->safe()->only(['name', 'email', 'password']),
            'locale' => $request->input('locale', app()->getLocale()),
        ]);

        event(new Registered($user));

        Auth::guard('web')->login($user);
        $request->session()->regenerate();
        $this->claim->handle($guest, $user);

        $this->activity->log($user, 'auth.registered');

        return (new UserResource($user->load('profile', 'activeSubscription')))->response()->setStatusCode(201);
    }

    public function login(LoginRequest $request): UserResource
    {
        $guest = $request->user();
        $request->authenticate();
        $request->session()->regenerate();

        /** @var User $user */
        $user = Auth::guard('web')->user();
        $this->claim->handle($guest, $user);

        // The password proves ownership: link the Google/GitHub identity that was waiting for it.
        $pending = $request->session()->pull(SocialAuthController::PENDING);
        if ($pending !== null && $pending['email'] === Str::lower($user->email)) {
            SocialAuthController::link($user, $pending['provider'], $pending['id']);
        }

        $this->activity->log($user, 'auth.login');

        return new UserResource($user->load('profile', 'activeSubscription'));
    }

    /** Signs out. For a visitor this also deletes their files right away. */
    public function logout(Request $request, PurgeGuest $purge): Response
    {
        $user = $request->user();

        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        $user->isGuest() ? $purge->handle($user) : $this->activity->log($user, 'auth.logout');

        return response()->noContent();
    }

    public function user(Request $request): UserResource
    {
        return new UserResource($request->user()->load('profile', 'activeSubscription'));
    }

    /**
     * Always answers with the same message, whether the account exists or not,
     * so the endpoint cannot be used to discover registered emails.
     */
    public function forgotPassword(Request $request): JsonResponse
    {
        $request->validate(['email' => ['required', 'email', 'max:255']]);

        Password::sendResetLink($request->only('email'));

        return response()->json(['message' => __('passwords.sent_generic')]);
    }

    public function resetPassword(Request $request): JsonResponse
    {
        $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'email', 'max:255'],
            'password' => ['required', 'string', 'confirmed', PasswordRule::defaults()],
        ]);

        $status = Password::reset(
            $request->only('email', 'password', 'password_confirmation', 'token'),
            function (User $user) use ($request) {
                $user->forceFill([
                    'password' => $request->string('password'),
                    'remember_token' => Str::random(60),
                ])->save();

                event(new PasswordReset($user));
                $this->activity->log($user, 'auth.password_reset');
            }
        );

        if ($status !== Password::PASSWORD_RESET) {
            throw ValidationException::withMessages(['email' => __($status)]);
        }

        return response()->json(['message' => __($status)]);
    }
}
