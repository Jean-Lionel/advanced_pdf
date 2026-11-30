<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProcessingLog extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['level', 'message', 'context'];

    protected function casts(): array
    {
        return ['context' => 'array'];
    }

    public function task(): BelongsTo
    {
        return $this->belongsTo(PdfProcessingTask::class, 'task_id');
    }
}
