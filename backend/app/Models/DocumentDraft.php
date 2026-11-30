<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Autosaved editor state (JSON of the overlay objects per page). */
class DocumentDraft extends Model
{
    protected $fillable = ['user_id', 'document_id', 'data'];

    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class);
    }
}
