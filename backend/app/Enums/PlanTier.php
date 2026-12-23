<?php

namespace App\Enums;

enum PlanTier: string
{
    /** Visitors without an account. */
    case Guest = 'guest';
    case Free = 'free';
    case Premium = 'premium';
    case Enterprise = 'enterprise';

    /** @return array{storage_quota_bytes: int, max_file_size_bytes: int, daily_task_limit: ?int} */
    public function limits(): array
    {
        return config('pdf.plans.'.$this->value);
    }
}
