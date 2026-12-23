<?php

namespace App\Http\Resources;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin User */
class UserResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $profile = $this->profile;

        return [
            'id' => $this->id,
            'name' => $this->isGuest() ? '' : $this->name,
            'email' => $this->isGuest() ? null : $this->email,
            'is_guest' => $this->isGuest(),
            'guest_expires_at' => $this->guest_expires_at?->toIso8601String(),
            'role' => $this->role->value,
            'locale' => $this->locale,
            'email_verified_at' => $this->email_verified_at?->toIso8601String(),
            'profile' => [
                'company' => $profile?->company,
                'job_title' => $profile?->job_title,
                'phone' => $profile?->phone,
                'timezone' => $profile?->timezone ?? 'UTC',
            ],
            'plan' => [
                'tier' => $this->plan()->value,
                'storage_quota_bytes' => $this->storageQuotaBytes(),
                'max_file_size_bytes' => $this->maxFileSizeBytes(),
                'storage_used_bytes' => $this->storageUsedBytes(),
            ],
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
