<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class DocumentFolder extends Model
{
    use HasUlids;

    protected $fillable = ['name', 'parent_id'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    public function documents(): HasMany
    {
        return $this->hasMany(Document::class, 'folder_id');
    }

    /** True if $folderId is this folder or one of its descendants (prevents cycles when moving). */
    public function isSelfOrDescendant(string $folderId): bool
    {
        $current = DocumentFolder::find($folderId);
        while ($current !== null) {
            if ($current->id === $this->id) {
                return true;
            }
            $current = $current->parent_id ? DocumentFolder::find($current->parent_id) : null;
        }

        return false;
    }
}
