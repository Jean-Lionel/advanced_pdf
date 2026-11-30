<?php

namespace App\Http\Controllers\Api;

use App\Enums\ProcessingStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\ActivityLogResource;
use App\Http\Resources\DocumentResource;
use App\Models\ActivityLog;
use App\Models\Document;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $user = $request->user();
        $documents = $user->documents();

        $recent = Document::query()
            ->where('user_id', $user->id)
            ->withFavoriteFlag($user)
            ->with('tags')
            ->orderByRaw('COALESCE(last_opened_at, updated_at) DESC')
            ->limit(6)
            ->get();

        $activity = ActivityLog::query()
            ->where('user_id', $user->id)
            ->where('action', 'like', 'document.%')
            ->latest('id')
            ->limit(8)
            ->get();

        return response()->json([
            'stats' => [
                'documents_total' => (clone $documents)->count(),
                'pages_total' => (int) (clone $documents)->sum('page_count'),
                'documents_processed' => $user->processingTasks()->where('status', ProcessingStatus::Completed)->count(),
                'uploads_last_7_days' => (clone $documents)->where('created_at', '>=', now()->subDays(7))->count(),
                'storage_used_bytes' => $user->storageUsedBytes(),
                'storage_quota_bytes' => $user->storageQuotaBytes(),
                'by_kind' => (clone $documents)->selectRaw('kind, COUNT(*) as total')->groupBy('kind')->pluck('total', 'kind'),
            ],
            'recent_documents' => DocumentResource::collection($recent),
            'recent_activity' => ActivityLogResource::collection($activity),
        ]);
    }
}
