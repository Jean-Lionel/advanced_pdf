<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A favourite document (favoritable_type = "document") or tool ("tool", id = tool slug). */
class Favorite extends Model
{
    public const TYPE_DOCUMENT = 'document';

    public const TYPE_TOOL = 'tool';

    protected $fillable = ['favoritable_type', 'favoritable_id'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
