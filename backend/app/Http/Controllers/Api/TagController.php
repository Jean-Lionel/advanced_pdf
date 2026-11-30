<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\DocumentTagResource;
use App\Models\DocumentTag;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

class TagController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        return DocumentTagResource::collection(
            $request->user()->tags()->withCount('documents')->orderBy('name')->get()
        );
    }

    public function destroy(DocumentTag $tag): Response
    {
        Gate::authorize('delete', $tag);
        $tag->delete();

        return response()->noContent();
    }
}
