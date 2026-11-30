<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\DocumentResource;
use App\Jobs\InspectDocument;
use App\Models\Document;
use App\Models\DocumentVersion;
use App\Services\ActivityLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Previous contents of a document (kept when the editor saves "in place").
 */
class DocumentVersionController extends Controller
{
    public function index(Document $document): JsonResponse
    {
        Gate::authorize('view', $document);

        return response()->json(['data' => $document->versions()->orderByDesc('version')->get()->map(fn (DocumentVersion $v) => [
            'id' => $v->id,
            'version' => $v->version,
            'size_bytes' => $v->size_bytes,
            'created_at' => $v->created_at?->toIso8601String(),
            'download_url' => route('documents.versions.download', [$document->id, $v->id], false),
        ])]);
    }

    public function download(Document $document, DocumentVersion $version): BinaryFileResponse
    {
        Gate::authorize('view', $document);
        abort_unless($version->document_id === $document->id, 404);

        $name = preg_replace('/(\.\w+)$/', " (v{$version->version})$1", $document->downloadName());

        return response()->download($document->disk()->path($version->storage_path), $name, ['X-Content-Type-Options' => 'nosniff']);
    }

    /** Makes a previous version current again; the current content becomes a new version. */
    public function restore(Request $request, Document $document, DocumentVersion $version, ActivityLogger $activity): DocumentResource
    {
        Gate::authorize('update', $document);
        abort_unless($version->document_id === $document->id, 404);

        DB::transaction(function () use ($document, $version) {
            $document->versions()->create([
                'version' => ((int) $document->versions()->max('version')) + 1,
                'storage_path' => $document->storage_path,
                'size_bytes' => $document->size_bytes,
                'checksum_sha256' => $document->checksum_sha256,
                'note' => 'before restore',
            ]);
            $document->forceFill([
                'storage_path' => $version->storage_path,
                'stored_filename' => basename($version->storage_path),
                'size_bytes' => $version->size_bytes,
                'checksum_sha256' => $version->checksum_sha256,
            ])->save();
            $version->delete();
        });

        InspectDocument::dispatchSync($document->id);
        $activity->log($request->user(), 'document.version_restored', $document, ['version' => $version->version]);

        $fresh = Document::withFavoriteFlag($request->user())->with('tags')->findOrFail($document->id);

        return new DocumentResource($fresh);
    }
}
