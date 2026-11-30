<?php

namespace App\Models;

use App\Enums\PlanTier;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Subscription extends Model
{
    protected $fillable = [
        'plan', 'status', 'storage_quota_bytes', 'max_file_size_bytes',
        'daily_task_limit', 'starts_at', 'ends_at',
    ];

    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
        ];
    }

    /** Attributes for a new subscription on the given plan, using the configured limits. */
    public static function attributesFor(PlanTier $plan): array
    {
        return ['plan' => $plan->value, 'status' => 'active', 'starts_at' => now(), ...$plan->limits()];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
