<?php

namespace App\Http\Controllers\Api;

use App\Actions\Processing\StartProcessingTask;
use App\Http\Controllers\Controller;
use App\Http\Requests\Pdf\ClientPdfRequest;
use App\Http\Requests\Pdf\CompressRequest;
use App\Http\Requests\Pdf\EditRequest;
use App\Http\Requests\Pdf\MergeRequest;
use App\Http\Requests\Pdf\OptimizeRequest;
use App\Http\Requests\Pdf\OrganizeRequest;
use App\Http\Requests\Pdf\PageSelectionRequest;
use App\Http\Requests\Pdf\PasswordPdfRequest;
use App\Http\Requests\Pdf\PdfToolRequest;
use App\Http\Requests\Pdf\PhaseFiveRequest;
use App\Http\Requests\Pdf\RepairRequest;
use App\Http\Requests\Pdf\SinglePdfRequest;
use App\Http\Requests\Pdf\SplitRequest;
use App\Http\Requests\Pdf\WatermarkRequest;
use App\Http\Resources\ProcessingTaskResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Starts PDF tools. Each endpoint validates its options, then queues a processing task
 * and answers 202 with the task, which the client polls via /api/processing/{id}.
 */
class PdfToolController extends Controller
{
    public function __construct(private readonly StartProcessingTask $start) {}

    public function merge(MergeRequest $request): JsonResponse
    {
        return $this->run($request, 'merge-pdf');
    }

    public function split(SplitRequest $request): JsonResponse
    {
        return $this->run($request, 'split-pdf');
    }

    public function organize(OrganizeRequest $request): JsonResponse
    {
        return $this->run($request, 'organize-pages');
    }

    /** rotate-pages, delete-pages, extract-pages */
    public function pages(PageSelectionRequest $request, string $tool): JsonResponse
    {
        return $this->run($request, $tool);
    }

    public function compress(CompressRequest $request): JsonResponse
    {
        return $this->run($request, 'compress-pdf');
    }

    public function optimize(OptimizeRequest $request): JsonResponse
    {
        return $this->run($request, 'optimize-pdf');
    }

    public function repair(RepairRequest $request): JsonResponse
    {
        return $this->run($request, 'repair-pdf');
    }

    public function singlePdf(SinglePdfRequest $request, string $tool): JsonResponse
    {
        return $this->run($request, $tool);
    }

    public function passwordTool(PasswordPdfRequest $request, string $tool): JsonResponse
    {
        return $this->run($request, $tool);
    }

    public function watermark(WatermarkRequest $request): JsonResponse
    {
        $disk = Storage::disk((string) config('pdf.disk'));
        $path = $request->file('overlay')->storeAs(
            'overlays/'.$request->user()->id,
            Str::ulid().'.pdf',
            ['disk' => config('pdf.disk')],
        );

        try {
            return $this->run($request, 'add-watermark', ['overlay_path' => $path]);
        } catch (Throwable $exception) {
            $disk->delete($path);
            throw $exception;
        }
    }

    /** Phase 5 conversions share ownership/type validation and the queued task pipeline. */
    public function convert(PhaseFiveRequest $request, string $tool): JsonResponse
    {
        return $this->run($request, $tool);
    }

    /** Saves editor work: stores the uploaded overlay privately until the task has used it. */
    public function edit(EditRequest $request): JsonResponse
    {
        $disk = Storage::disk((string) config('pdf.disk'));
        $path = $request->file('overlay')->storeAs('overlays/'.$request->user()->id, Str::ulid().'.pdf', ['disk' => config('pdf.disk')]);

        try {
            return $this->run($request, 'edit-pdf', ['overlay_path' => $path]);
        } catch (Throwable $e) {
            $disk->delete($path);
            throw $e;
        }
    }

    /** Saves a PDF rebuilt in the browser (forms, links): stored privately until the task has used it. */
    public function forms(ClientPdfRequest $request): JsonResponse
    {
        $disk = Storage::disk((string) config('pdf.disk'));
        $path = $request->file('file')->storeAs('client-uploads/'.$request->user()->id, Str::ulid().'.pdf', ['disk' => config('pdf.disk')]);

        try {
            return $this->run($request, 'fill-forms', ['upload_path' => $path]);
        } catch (Throwable $e) {
            $disk->delete($path);
            throw $e;
        }
    }

    private function run(PdfToolRequest $request, string $tool, array $extraOptions = []): JsonResponse
    {
        $task = $this->start->handle($request->user(), $tool, [...$request->options(), ...$extraOptions], $request->documentIds());

        return (new ProcessingTaskResource($task))->response()->setStatusCode(202);
    }
}
