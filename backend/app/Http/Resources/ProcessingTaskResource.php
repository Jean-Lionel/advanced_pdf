<?php

namespace App\Http\Resources;

use App\Models\Document;
use App\Models\PdfProcessingTask;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin PdfProcessingTask */
class ProcessingTaskResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $inputs = $this->documents($this->input_document_ids ?? [], $request, withFlags: false);
        $outputs = $this->documents($this->output_document_ids ?? [], $request, withFlags: true);
        $options = $this->options ?? [];
        unset($options['password_ciphertext'], $options['overlay_path']);

        return [
            'id' => $this->id,
            'tool' => $this->tool,
            'status' => $this->status->value,
            'progress' => $this->progress,
            'options' => $options ?: (object) [],
            'result' => $this->result ?? (object) [],
            'error_code' => $this->error_code,
            'error_message' => $this->error_message,
            'inputs' => $inputs->map(fn (Document $d) => [
                'id' => $d->id,
                'name' => $d->name,
                'kind' => $d->kind->value,
                'page_count' => $d->page_count,
                'deleted' => $d->trashed(),
            ])->values(),
            'outputs' => DocumentResource::collection($outputs->reject(fn (Document $d) => $d->trashed())->values()),
            'download_url' => $outputs->reject(fn (Document $d) => $d->trashed())->isNotEmpty()
                ? route('processing.download', $this->id, false)
                : null,
            'created_at' => $this->created_at?->toIso8601String(),
            'started_at' => $this->started_at?->toIso8601String(),
            'finished_at' => $this->finished_at?->toIso8601String(),
        ];
    }

    /** Documents in the order of $ids (missing/purged ones are skipped). */
    private function documents(array $ids, Request $request, bool $withFlags)
    {
        if ($ids === []) {
            return collect();
        }

        $query = Document::withTrashed()->where('user_id', $this->user_id)->whereIn('id', $ids);
        if ($withFlags) {
            $query->withFavoriteFlag($request->user())->with('tags');
        }
        $found = $query->get()->keyBy('id');

        return collect($ids)->map(fn (string $id) => $found->get($id))->filter();
    }
}
