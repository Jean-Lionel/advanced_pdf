<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Favorite;
use App\Pdf\ToolRegistry;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ToolController extends Controller
{
    public function __construct(private readonly ToolRegistry $tools) {}

    /** The tool catalogue with each tool's real status on this server, and the user's favourite tools. */
    public function index(Request $request): JsonResponse
    {
        $favorites = $request->user()->favorites()
            ->where('favoritable_type', Favorite::TYPE_TOOL)
            ->pluck('favoritable_id');

        return response()->json([
            'categories' => $this->tools->categories(),
            'tools' => $this->tools->all(),
            'favorites' => $favorites,
        ]);
    }

    public function toggleFavorite(Request $request, string $slug): JsonResponse
    {
        abort_unless($this->tools->exists($slug), 404);

        $attributes = ['favoritable_type' => Favorite::TYPE_TOOL, 'favoritable_id' => $slug];
        $existing = $request->user()->favorites()->where($attributes)->first();
        $existing ? $existing->delete() : $request->user()->favorites()->create($attributes);

        return response()->json(['is_favorite' => $existing === null]);
    }
}
