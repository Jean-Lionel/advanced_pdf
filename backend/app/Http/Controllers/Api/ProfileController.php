<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\UserResource;
use App\Services\ActivityLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class ProfileController extends Controller
{
    public function __construct(private readonly ActivityLogger $activity) {}

    public function update(Request $request): UserResource
    {
        $user = $request->user();

        $data = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:120'],
            'email' => ['sometimes', 'required', 'string', 'lowercase', 'email', 'max:255', Rule::unique('users')->ignore($user->id)],
            'locale' => ['sometimes', 'in:fr,en'],
            'company' => ['sometimes', 'nullable', 'string', 'max:120'],
            'job_title' => ['sometimes', 'nullable', 'string', 'max:120'],
            'phone' => ['sometimes', 'nullable', 'string', 'max:40'],
            'timezone' => ['sometimes', 'timezone:all'],
        ]);

        $user->fill(array_intersect_key($data, array_flip(['name', 'email', 'locale'])));
        if ($user->isDirty('email')) {
            $user->email_verified_at = null;
        }
        $user->save();

        $user->profile()->updateOrCreate([], array_intersect_key($data, array_flip(['company', 'job_title', 'phone', 'timezone'])));

        $this->activity->log($user, 'profile.updated');

        return new UserResource($user->fresh()->load('profile', 'activeSubscription'));
    }

    public function updatePassword(Request $request): JsonResponse
    {
        $data = $request->validate([
            'current_password' => ['required', 'current_password:web'],
            'password' => ['required', 'string', 'confirmed', Password::defaults(), 'different:current_password'],
        ]);

        $user = $request->user();
        $user->forceFill(['password' => $data['password']])->save();

        // Sign out other browser sessions that still use the old password.
        Auth::guard('web')->logoutOtherDevices($data['password']);
        $request->session()->regenerate();

        $this->activity->log($user, 'profile.password_changed');

        return response()->json(['message' => __('passwords.changed')]);
    }
}
