<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\DocumentFolderResource;
use App\Models\DocumentFolder;
use App\Models\User;
use App\Services\ActivityLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class FolderController extends Controller
{
    public function __construct(private readonly ActivityLogger $activity) {}

    /** All folders of the user, flat (the client builds the tree from parent_id). */
    public function index(Request $request): AnonymousResourceCollection
    {
        $folders = $request->user()->folders()->withCount('documents')->orderBy('name')->get();

        return DocumentFolderResource::collection($folders);
    }

    public function store(Request $request): JsonResponse
    {
        $user = $request->user();
        $data = $this->validated($request, $user);
        $this->ensureUniqueName($user, $data['name'], $data['parent_id'] ?? null);

        $folder = new DocumentFolder($data);
        $folder->user()->associate($user);
        $folder->save();

        $this->activity->log($user, 'folder.created', $folder, ['name' => $folder->name]);

        return (new DocumentFolderResource($folder->loadCount('documents')))->response()->setStatusCode(201);
    }

    public function update(Request $request, DocumentFolder $folder): DocumentFolderResource
    {
        Gate::authorize('update', $folder);

        $user = $request->user();
        $data = $this->validated($request, $user, partial: true);
        $parentId = array_key_exists('parent_id', $data) ? $data['parent_id'] : $folder->parent_id;

        if ($parentId !== null && $folder->isSelfOrDescendant($parentId)) {
            throw ValidationException::withMessages(['parent_id' => __('documents.folder_cycle')]);
        }

        $this->ensureUniqueName($user, $data['name'] ?? $folder->name, $parentId, ignore: $folder);
        $folder->fill($data)->save();

        return new DocumentFolderResource($folder->loadCount('documents'));
    }

    /**
     * Deletes the folder and its sub-folders. Documents inside go back to the root
     * (foreign key `nullOnDelete`); they are never deleted with the folder.
     */
    public function destroy(Request $request, DocumentFolder $folder): Response
    {
        Gate::authorize('delete', $folder);

        $folder->delete();
        $this->activity->log($request->user(), 'folder.deleted', null, ['name' => $folder->name]);

        return response()->noContent();
    }

    private function validated(Request $request, User $user, bool $partial = false): array
    {
        $required = $partial ? 'sometimes' : 'required';

        return $request->validate([
            'name' => [$required, 'string', 'max:120', 'not_regex:/[\\\\\/\x00-\x1F]/'],
            'parent_id' => ['sometimes', 'nullable', 'string', Rule::exists('document_folders', 'id')->where('user_id', $user->id)],
        ]);
    }

    /** NULL parents are not covered by the database unique index, so check explicitly. */
    private function ensureUniqueName(User $user, string $name, ?string $parentId, ?DocumentFolder $ignore = null): void
    {
        $exists = $user->folders()
            ->when($parentId, fn ($q) => $q->where('parent_id', $parentId), fn ($q) => $q->whereNull('parent_id'))
            ->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])
            ->when($ignore, fn ($q) => $q->whereKeyNot($ignore->id))
            ->exists();

        if ($exists) {
            throw ValidationException::withMessages(['name' => __('documents.folder_exists')]);
        }
    }
}
