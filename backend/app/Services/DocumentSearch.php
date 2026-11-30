<?php

namespace App\Services;

use App\Models\Document;
use App\Models\Favorite;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/**
 * Builds the document listing query from validated filters. Always scoped to one user.
 */
class DocumentSearch
{
    public const SORTS = ['name', 'size_bytes', 'created_at', 'updated_at', 'last_opened_at'];

    /** @param  array<string, mixed>  $filters */
    public function query(User $user, array $filters): Builder
    {
        $query = Document::query()
            ->where('user_id', $user->id)
            ->withFavoriteFlag($user)
            ->with('tags');

        if (! empty($filters['trashed'])) {
            $query->onlyTrashed();
        }

        if (($term = trim((string) ($filters['q'] ?? ''))) !== '') {
            $like = '%'.addcslashes($term, '%_\\').'%';
            $query->where(fn (Builder $q) => $q
                ->where('name', 'like', $like)
                ->orWhere('original_filename', 'like', $like)
                ->orWhereHas('tags', fn (Builder $t) => $t->where('name', 'like', $like)));
        }

        if (! empty($filters['kind'])) {
            $query->where('kind', $filters['kind']);
        }

        if (array_key_exists('folder', $filters) && $filters['folder'] !== null) {
            $filters['folder'] === 'root'
                ? $query->whereNull('folder_id')
                : $query->where('folder_id', $filters['folder']);
        }

        if (! empty($filters['tag'])) {
            $query->whereHas('tags', fn (Builder $t) => $t->where('document_tags.id', $filters['tag']));
        }

        if (! empty($filters['favorites'])) {
            $query->whereIn('id', Favorite::query()
                ->select('favoritable_id')
                ->where('user_id', $user->id)
                ->where('favoritable_type', Favorite::TYPE_DOCUMENT));
        }

        if (! empty($filters['from'])) {
            $query->where('updated_at', '>=', Carbon::parse($filters['from'])->startOfDay());
        }

        if (! empty($filters['to'])) {
            $query->where('updated_at', '<=', Carbon::parse($filters['to'])->endOfDay());
        }

        if (! empty($filters['recent'])) {
            $query->orderByRaw('COALESCE(last_opened_at, updated_at) DESC');
        } else {
            $sort = in_array($filters['sort'] ?? null, self::SORTS, true) ? $filters['sort'] : 'updated_at';
            $direction = ($filters['direction'] ?? 'desc') === 'asc' ? 'asc' : 'desc';
            $query->orderBy($sort, $direction);
        }

        return $query->orderBy('id', 'desc');
    }
}
