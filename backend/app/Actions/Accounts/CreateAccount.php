<?php

namespace App\Actions\Accounts;

use App\Enums\PlanTier;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Creates a user with its profile and subscription. */
class CreateAccount
{
    /** @param  array{name: string, email: string, password: string, locale?: string}  $attributes */
    public function handle(array $attributes, PlanTier $plan = PlanTier::Free, bool $emailVerified = false): User
    {
        return DB::transaction(function () use ($attributes, $plan, $emailVerified) {
            $user = new User($attributes);
            $user->forceFill([
                'email_verified_at' => $emailVerified ? now() : null,
                'guest_expires_at' => $plan === PlanTier::Guest ? User::nextGuestExpiry() : null,
            ])->save();
            $user->profile()->create([]);
            $user->subscriptions()->create(Subscription::attributesFor($plan));

            return $user;
        });
    }

    /** A temporary visitor: nobody knows its password, so only its session can use it. */
    public function guest(): User
    {
        return $this->handle([
            'name' => 'Guest',
            'email' => 'guest-'.Str::lower((string) Str::ulid()).'@guest.invalid',
            'password' => Str::random(40),
            'locale' => app()->getLocale(),
        ], PlanTier::Guest);
    }
}
