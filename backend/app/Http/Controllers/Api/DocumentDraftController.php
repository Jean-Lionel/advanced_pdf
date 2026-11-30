<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Document;
use App\Models\DocumentDraft;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/**
 * Editor autosave: unsaved overlay objects, so work survives a reload or another device.
 */
class DocumentDraftController extends Controller
{
    private const MAX_BYTES = 12 * 1024 * 1024;

    public function show(Request $request, Document $document): JsonResponse
    {
        Gate::authorize('view', $document);
        $draft = $this->query($request, $document)->first();

        return response()->json(['data' => $draft ? [
            'state' => json_decode($draft->data, true),
            'updated_at' => $draft->updated_at?->toIso8601String(),
        ] : null]);
    }

    public function update(Request $request, Document $document): JsonResponse
    {
        Gate::authorize('update', $document);
        $request->validate(['state' => ['required', 'array']]);

        $json = json_encode($request->input('state'), JSON_UNESCAPED_UNICODE);
        abort_if(strlen((string) $json) > self::MAX_BYTES, 413, __('documents.draft_too_large'));

        $draft = DocumentDraft::updateOrCreate(
            ['user_id' => $request->user()->id, 'document_id' => $document->id],
            ['data' => $json],
        );

        return response()->json(['data' => ['updated_at' => $draft->updated_at?->toIso8601String()]]);
    }

    public function destroy(Request $request, Document $document): Response
    {
        Gate::authorize('update', $document);
        $this->query($request, $document)->delete();

        return response()->noContent();
    }

    private function query(Request $request, Document $document)
    {
        return DocumentDraft::where('user_id', $request->user()->id)->where('document_id', $document->id);
    }
}
