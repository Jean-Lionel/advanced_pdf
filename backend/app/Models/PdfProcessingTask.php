<?php

namespace App\Models;

use App\Enums\ProcessingStatus;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PdfProcessingTask extends Model
{
    use HasUlids;

    protected $fillable = [
        'tool', 'status', 'progress', 'options', 'input_document_ids', 'output_document_ids',
        'error_code', 'error_message', 'started_at', 'finished_at', 'workflow_id', 'result', 'locale',
    ];

    protected function casts(): array
    {
        return [
            'status' => ProcessingStatus::class,
            'options' => 'array',
            'input_document_ids' => 'array',
            'output_document_ids' => 'array',
            'result' => 'array',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function logs(): HasMany
    {
        return $this->hasMany(ProcessingLog::class, 'task_id');
    }
}
