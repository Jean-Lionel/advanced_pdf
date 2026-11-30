<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DocumentVersion extends Model
{
    protected $fillable = ['version', 'storage_path', 'size_bytes', 'checksum_sha256', 'created_by_task_id', 'note'];

    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class);
    }
}
