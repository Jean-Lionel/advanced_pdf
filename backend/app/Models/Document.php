<?php

namespace App\Models;

use App\Enums\DocumentKind;
use App\Enums\ProcessingStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Storage;

class Document extends Model
{
    use HasFactory, HasUlids, SoftDeletes;

    protected $fillable = [
        'folder_id', 'source_task_id', 'name', 'original_filename', 'stored_filename',
        'storage_disk', 'storage_path', 'mime_type', 'extension', 'kind', 'size_bytes',
        'page_count', 'checksum_sha256', 'status', 'thumbnail_path', 'metadata', 'last_opened_at',
    ];

    protected function casts(): array
    {
        return [
            'kind' => DocumentKind::class,
            'status' => ProcessingStatus::class,
            'metadata' => 'array',
            'size_bytes' => 'integer',
            'page_count' => 'integer',
            'last_opened_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function folder(): BelongsTo
    {
        return $this->belongsTo(DocumentFolder::class, 'folder_id');
    }

    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(DocumentTag::class, 'document_tag_relations');
    }

    public function versions(): HasMany
    {
        return $this->hasMany(DocumentVersion::class);
    }

    public function favorites(): HasMany
    {
        return $this->hasMany(Favorite::class, 'favoritable_id')
            ->where('favoritable_type', Favorite::TYPE_DOCUMENT);
    }

    /** Adds an `is_favorite` boolean for the given user. */
    public function scopeWithFavoriteFlag(Builder $query, User $user): Builder
    {
        return $query->withExists(['favorites as is_favorite' => fn (Builder $q) => $q->where('user_id', $user->id)]);
    }

    public function disk(): \Illuminate\Contracts\Filesystem\Filesystem
    {
        return Storage::disk($this->storage_disk);
    }

    public function absolutePath(): string
    {
        return $this->disk()->path($this->storage_path);
    }

    /** File name for downloads: the display name with the original extension. */
    public function downloadName(): string
    {
        $name = $this->name;

        return str_ends_with(strtolower($name), '.'.$this->extension) ? $name : "{$name}.{$this->extension}";
    }
}
