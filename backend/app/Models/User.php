<?php

namespace App\Models;

use App\Enums\PlanTier;
use App\Enums\UserRole;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    protected $fillable = [
        'name',
        'email',
        'password',
        'locale',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected $attributes = [
        'role' => 'user',
        'locale' => 'fr',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'guest_expires_at' => 'datetime',
            'password' => 'hashed',
            'role' => UserRole::class,
        ];
    }

    public function profile(): HasOne
    {
        return $this->hasOne(UserProfile::class);
    }

    public function subscriptions(): HasMany
    {
        return $this->hasMany(Subscription::class);
    }

    public function activeSubscription(): HasOne
    {
        return $this->hasOne(Subscription::class)->where('status', 'active')->latestOfMany();
    }

    public function documents(): HasMany
    {
        return $this->hasMany(Document::class);
    }

    public function folders(): HasMany
    {
        return $this->hasMany(DocumentFolder::class);
    }

    public function tags(): HasMany
    {
        return $this->hasMany(DocumentTag::class);
    }

    public function favorites(): HasMany
    {
        return $this->hasMany(Favorite::class);
    }

    public function processingTasks(): HasMany
    {
        return $this->hasMany(PdfProcessingTask::class);
    }

    public function signatures(): HasMany
    {
        return $this->hasMany(Signature::class);
    }

    public function workflows(): HasMany
    {
        return $this->hasMany(Workflow::class);
    }

    public function socialAccounts(): HasMany
    {
        return $this->hasMany(SocialAccount::class);
    }

    /** A temporary visitor using the tools without an account. */
    public function isGuest(): bool
    {
        return $this->guest_expires_at !== null;
    }

    public static function nextGuestExpiry(): Carbon
    {
        return now()->addMinutes((int) config('pdf.guest.ttl_minutes'));
    }

    public function isAdmin(): bool
    {
        return $this->role === UserRole::Admin;
    }

    public function plan(): PlanTier
    {
        return PlanTier::tryFrom((string) $this->activeSubscription?->plan) ?? PlanTier::Free;
    }

    public function storageQuotaBytes(): int
    {
        return (int) ($this->activeSubscription?->storage_quota_bytes ?? $this->plan()->limits()['storage_quota_bytes']);
    }

    public function maxFileSizeBytes(): int
    {
        $plan = (int) ($this->activeSubscription?->max_file_size_bytes ?? $this->plan()->limits()['max_file_size_bytes']);

        return min($plan, (int) config('pdf.upload_max_bytes'));
    }

    /** Bytes used by documents and their previous versions, including the trash. */
    public function storageUsedBytes(): int
    {
        $documents = (int) $this->documents()->withTrashed()->sum('size_bytes');
        $versions = (int) DocumentVersion::query()
            ->whereIn('document_id', $this->documents()->withTrashed()->select('id'))
            ->sum('size_bytes');

        return $documents + $versions;
    }
}
