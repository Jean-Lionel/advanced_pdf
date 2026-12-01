<?php

namespace App\Http\Controllers\Api;

use App\Actions\Processing\StartProcessingTask;
use App\Enums\DocumentKind;
use App\Enums\ProcessingStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\ProcessingTaskResource;
use App\Models\Document;
use App\Models\Workflow;
use App\Pdf\ToolRegistry;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class WorkflowController extends Controller
{
    private const TOOLS = ['optimize-pdf', 'repair-pdf', 'grayscale-pdf'];

    public function index(Request $request): JsonResponse
    {
        return response()->json(['data' => $request->user()->workflows()->with('steps')->latest()->get()]);
    }

    public function store(Request $request, ToolRegistry $tools): JsonResponse
    {
        $data = $this->validated($request);
        $this->assertToolsAvailable($data['steps'], $tools);
        $workflow = DB::transaction(function () use ($request, $data) {
            $workflow = $request->user()->workflows()->create([
                'name' => $data['name'],
                'description' => $data['description'] ?? null,
                'is_active' => $data['is_active'] ?? true,
            ]);
            $this->replaceSteps($workflow, $data['steps']);

            return $workflow;
        });

        return response()->json(['data' => $workflow->load('steps')], 201);
    }

    public function update(Request $request, string $workflow, ToolRegistry $tools): JsonResponse
    {
        $model = $request->user()->workflows()->findOrFail($workflow);
        $data = $this->validated($request);
        $this->assertToolsAvailable($data['steps'], $tools);
        DB::transaction(function () use ($model, $data) {
            $model->update([
                'name' => $data['name'],
                'description' => $data['description'] ?? null,
                'is_active' => $data['is_active'] ?? true,
            ]);
            $this->replaceSteps($model, $data['steps']);
        });

        return response()->json(['data' => $model->fresh()->load('steps')]);
    }

    public function destroy(Request $request, string $workflow): JsonResponse
    {
        $request->user()->workflows()->findOrFail($workflow)->delete();

        return response()->json([], 204);
    }

    public function runStep(Request $request, string $workflow, int $position, StartProcessingTask $start): JsonResponse
    {
        $model = $request->user()->workflows()->with('steps')->findOrFail($workflow);
        abort_unless($model->is_active, 409, __('processing.errors.workflow_inactive'));
        $step = $model->steps->firstWhere('position', $position);
        abort_unless($step !== null && in_array($step->tool, self::TOOLS, true), 404);
        $data = $request->validate([
            'document_id' => ['required', 'string', Rule::exists('documents', 'id')
                ->where(fn ($query) => $query->where('user_id', $request->user()->id)->whereNull('deleted_at'))],
        ]);
        $document = Document::where('user_id', $request->user()->id)->findOrFail($data['document_id']);
        $this->assertRunnableDocument($document, $step->tool, 'document_id');

        $task = $start->handle($request->user(), $step->tool, $step->options ?? [], [$document->id], $model->id);

        return (new ProcessingTaskResource($task))->response()->setStatusCode(202);
    }

    public function batch(Request $request, StartProcessingTask $start, ToolRegistry $tools): JsonResponse
    {
        $data = $request->validate([
            'tool' => ['required', Rule::in([...self::TOOLS, 'extract-images'])],
            'document_ids' => ['required', 'array', 'min:1', 'max:20'],
            'document_ids.*' => ['required', 'string', 'distinct', Rule::exists('documents', 'id')
                ->where(fn ($query) => $query->where('user_id', $request->user()->id)->whereNull('deleted_at'))],
        ]);
        if ($tools->status($data['tool'])->value !== 'available') {
            throw ValidationException::withMessages(['tool' => __('processing.errors.tool_unavailable')]);
        }
        $documents = Document::where('user_id', $request->user()->id)->whereIn('id', $data['document_ids'])->get()->keyBy('id');
        if ($documents->count() !== count($data['document_ids'])) {
            throw ValidationException::withMessages(['document_ids' => __('processing.errors.document_missing')]);
        }
        foreach ($documents as $document) {
            $this->assertRunnableDocument($document, $data['tool'], 'document_ids');
        }

        $limit = $request->user()->activeSubscription?->daily_task_limit ?? $request->user()->plan()->limits()['daily_task_limit'];
        if ($limit !== null && $request->user()->processingTasks()->where('created_at', '>=', today())->count() + count($data['document_ids']) > $limit) {
            throw ValidationException::withMessages(['tool' => __('processing.errors.daily_limit')])->status(429);
        }

        $tasks = [];
        foreach ($data['document_ids'] as $documentId) {
            $tasks[] = $start->handle($request->user(), $data['tool'], [], [$documentId]);
        }

        return ProcessingTaskResource::collection(collect($tasks))->response()->setStatusCode(202);
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:2000'],
            'is_active' => ['sometimes', 'boolean'],
            'steps' => ['required', 'array', 'min:1', 'max:10'],
            'steps.*.tool' => ['required', Rule::in(self::TOOLS)],
            'steps.*.options' => ['sometimes', 'array'],
        ]);
    }

    private function assertToolsAvailable(array $steps, ToolRegistry $tools): void
    {
        foreach ($steps as $step) {
            if ($tools->status($step['tool'])->value !== 'available') {
                throw ValidationException::withMessages(['steps' => __('processing.errors.tool_unavailable')]);
            }
        }
    }

    private function replaceSteps(Workflow $workflow, array $steps): void
    {
        $workflow->steps()->delete();
        foreach (array_values($steps) as $index => $step) {
            $workflow->steps()->create([
                'position' => $index + 1,
                'tool' => $step['tool'],
                'options' => $step['options'] ?? [],
            ]);
        }
    }

    private function assertRunnableDocument(Document $document, string $tool, string $field): void
    {
        if ($document->kind !== DocumentKind::Pdf) {
            throw ValidationException::withMessages([$field => __('processing.errors.not_pdf')]);
        }
        if (data_get($document->metadata, 'pdf.encrypted')) {
            throw ValidationException::withMessages([$field => __('processing.errors.encrypted')]);
        }
        if ($tool !== 'repair-pdf' && $document->status === ProcessingStatus::Failed) {
            throw ValidationException::withMessages([$field => __('processing.errors.unreadable')]);
        }
    }
}
