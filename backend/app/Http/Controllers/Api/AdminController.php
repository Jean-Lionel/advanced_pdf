<?php

namespace App\Http\Controllers\Api;

use App\Enums\PlanTier;
use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Resources\UserResource;
use App\Models\PdfProcessingTask;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AdminController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);
        $users = User::query()->whereNull('guest_expires_at')
            ->with(['profile', 'activeSubscription'])
            ->when(($filters['q'] ?? '') !== '', fn ($query) => $query
                ->where(fn ($query) => $query->where('name', 'like', '%'.$filters['q'].'%')
                    ->orWhere('email', 'like', '%'.$filters['q'].'%')))
            ->latest()
            ->paginate((int) ($filters['per_page'] ?? 25));

        return response()->json([
            'stats' => [
                'users' => User::whereNull('guest_expires_at')->count(),
                'documents' => DB::table('documents')->whereNull('deleted_at')->count(),
                'tasks' => PdfProcessingTask::count(),
                'failed_tasks' => PdfProcessingTask::where('status', 'failed')->count(),
            ],
            'users' => [
                'data' => $users->getCollection()
                    ->map(fn (User $user) => (new UserResource($user))->resolve($request))
                    ->values(),
                'meta' => [
                    'current_page' => $users->currentPage(),
                    'last_page' => $users->lastPage(),
                    'per_page' => $users->perPage(),
                    'total' => $users->total(),
                ],
            ],
        ]);
    }

    public function updateUser(Request $request, int $user): JsonResponse
    {
        $target = User::whereNull('guest_expires_at')->findOrFail($user);
        $data = $request->validate([
            'role' => ['sometimes', Rule::enum(UserRole::class)],
            'plan' => ['sometimes', Rule::enum(PlanTier::class)->except([PlanTier::Guest])],
        ]);
        DB::transaction(function () use ($target, $data) {
            if (isset($data['role'])) {
                if ($data['role'] === UserRole::User->value && $target->isAdmin()
                    && User::where('role', UserRole::Admin->value)->lockForUpdate()->get(['id'])->count() === 1) {
                    throw ValidationException::withMessages(['role' => __('admin.last_administrator')]);
                }
                $target->forceFill(['role' => $data['role']])->save();
            }
            if (isset($data['plan'])) {
                $plan = PlanTier::from($data['plan']);
                $subscription = $target->activeSubscription;
                if ($subscription) {
                    $subscription->forceFill(Subscription::attributesFor($plan))->save();
                } else {
                    $target->subscriptions()->create(Subscription::attributesFor($plan));
                }
            }
        });

        return response()->json(['data' => new UserResource($target->fresh(['profile', 'activeSubscription']))]);
    }
}
