<?php

namespace App\Http\Controllers\Api;

use App\Actions\Documents\PurgeDocument;
use App\Actions\Documents\StoreUploadedDocument;
use App\Http\Controllers\Controller;
use App\Http\Requests\Documents\ListDocumentsRequest;
use App\Http\Requests\Documents\SyncTagsRequest;
use App\Http\Requests\Documents\UpdateDocumentRequest;
use App\Http\Requests\Documents\UploadDocumentRequest;
use App\Http\Resources\DocumentResource;
use App\Models\Document;
use App\Models\DocumentTag;
use App\Models\Favorite;
use App\Services\ActivityLogger;
use App\Services\DocumentSearch;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class DocumentController extends Controller
{
    private const LINK_TTL_MINUTES = 15;

    public function __construct(private readonly ActivityLogger $activity) {}

    public function index(ListDocumentsRequest $request, DocumentSearch $search): AnonymousResourceCollection
    {
        $documents = $search
            ->query($request->user(), $request->validated())
            ->paginate((int) $request->input('per_page', 24))
            ->withQueryString();

        return DocumentResource::collection($documents);
    }

    public function store(UploadDocumentRequest $request, StoreUploadedDocument $store): JsonResponse
    {
        $document = $store->handle($request->user(), $request->file('file'), $request->folder());

        return $this->resource($request, $document)->response()->setStatusCode(201);
    }

    public function show(Request $request, Document $document): DocumentResource
    {
        Gate::authorize('view', $document);

        return $this->resource($request, $document);
    }

    public function update(UpdateDocumentRequest $request, Document $document): DocumentResource
    {
        Gate::authorize('update', $document);

        $before = $document->only(['name', 'folder_id']);
        $document->fill($request->validated())->save();

        if ($document->wasChanged('name')) {
            $this->activity->log($request->user(), 'document.renamed', $document, ['from' => $before['name'], 'to' => $document->name]);
        }
        if ($document->wasChanged('folder_id')) {
            $this->activity->log($request->user(), 'document.moved', $document, ['folder_id' => $document->folder_id]);
        }

        return $this->resource($request, $document);
    }

    /** Moves the document to the trash. */
    public function destroy(Request $request, Document $document): Response
    {
        Gate::authorize('delete', $document);

        $document->delete();
        $this->activity->log($request->user(), 'document.trashed', $document, ['name' => $document->name]);

        return response()->noContent();
    }

    public function restore(Request $request, Document $document): DocumentResource
    {
        Gate::authorize('delete', $document);

        $document->restore();
        $this->activity->log($request->user(), 'document.restored', $document, ['name' => $document->name]);

        return $this->resource($request, $document);
    }

    /** Permanently deletes a document that is already in the trash. */
    public function forceDestroy(Request $request, Document $document, PurgeDocument $purge): Response
    {
        Gate::authorize('delete', $document);
        abort_unless($document->trashed(), 409, __('documents.must_be_trashed'));

        $name = $document->name;
        $purge->handle($document);
        $this->activity->log($request->user(), 'document.deleted', null, ['name' => $name]);

        return response()->noContent();
    }

    public function emptyTrash(Request $request, PurgeDocument $purge): JsonResponse
    {
        $count = 0;
        $request->user()->documents()->onlyTrashed()->each(function (Document $document) use ($purge, &$count) {
            $purge->handle($document);
            $count++;
        });

        if ($count > 0) {
            $this->activity->log($request->user(), 'trash.emptied', null, ['count' => $count]);
        }

        return response()->json(['deleted' => $count]);
    }

    /** Inline file stream, used by the PDF viewer. Supports HTTP range requests. */
    public function file(Request $request, Document $document): BinaryFileResponse
    {
        Gate::authorize('view', $document);

        return response()->file($document->absolutePath(), [
            'Content-Type' => $document->mime_type,
            'Content-Disposition' => 'inline; filename="'.Str::ascii($document->downloadName()).'"',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; sandbox",
        ]);
    }

    public function download(Request $request, Document $document): BinaryFileResponse
    {
        Gate::authorize('view', $document);

        return $this->downloadResponse($request, $document);
    }

    /** Creates a short-lived signed link that downloads the file without a session. */
    public function temporaryLink(Request $request, Document $document): JsonResponse
    {
        Gate::authorize('view', $document);

        $expiresAt = now()->addMinutes(self::LINK_TTL_MINUTES);
        $url = URL::temporarySignedRoute('documents.signed-download', $expiresAt, ['document' => $document->id], absolute: false);

        $this->activity->log($request->user(), 'document.link_created', $document);

        return response()->json(['url' => $url, 'expires_at' => $expiresAt->toIso8601String()]);
    }

    /** Target of a signed link. The `signed:relative` middleware has verified the signature and expiry. */
    public function signedDownload(Request $request, string $document): BinaryFileResponse
    {
        $model = Document::findOrFail($document);

        return $this->downloadResponse($request, $model, viaLink: true);
    }

    public function thumbnail(Request $request, Document $document): BinaryFileResponse
    {
        Gate::authorize('view', $document);
        abort_unless($document->thumbnail_path && $document->disk()->exists($document->thumbnail_path), 404);

        return response()->file($document->disk()->path($document->thumbnail_path), [
            'Content-Type' => 'image/png',
            'Cache-Control' => 'private, max-age=86400',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function markOpened(Request $request, Document $document): Response
    {
        Gate::authorize('view', $document);

        $document->timestamps = false;
        $document->forceFill(['last_opened_at' => now()])->save();

        return response()->noContent();
    }

    public function toggleFavorite(Request $request, Document $document): JsonResponse
    {
        Gate::authorize('update', $document);

        $attributes = ['favoritable_type' => Favorite::TYPE_DOCUMENT, 'favoritable_id' => $document->id];
        $existing = $request->user()->favorites()->where($attributes)->first();

        $existing ? $existing->delete() : $request->user()->favorites()->create($attributes);

        return response()->json(['is_favorite' => $existing === null]);
    }

    public function syncTags(SyncTagsRequest $request, Document $document): DocumentResource
    {
        Gate::authorize('update', $document);

        $user = $request->user();
        $ids = collect($request->validated('tags'))
            ->map(fn (string $name) => trim($name))
            ->filter()
            ->map(function (string $name) use ($user) {
                $tag = $user->tags()->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])->first();

                return ($tag ?? $user->tags()->create([
                    'name' => $name,
                    'color' => DocumentTag::COLORS[crc32(mb_strtolower($name)) % count(DocumentTag::COLORS)],
                ]))->id;
            });

        $document->tags()->sync($ids->all());
        $document->touch();

        return $this->resource($request, $document);
    }

    private function downloadResponse(Request $request, Document $document, bool $viaLink = false): BinaryFileResponse
    {
        $this->activity->log($request->user() ?? $document->user, 'document.downloaded', $document, ['via_link' => $viaLink]);

        return response()->download($document->absolutePath(), $document->downloadName(), [
            'Content-Type' => $document->mime_type,
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function resource(Request $request, Document $document): DocumentResource
    {
        $fresh = Document::withTrashed()
            ->withFavoriteFlag($request->user())
            ->with('tags')
            ->findOrFail($document->id);

        return new DocumentResource($fresh);
    }
}
