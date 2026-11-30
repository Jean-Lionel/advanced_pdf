<?php

namespace App\Http\Resources;

use App\Models\Document;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Document */
class DocumentResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $pdf = $this->metadata['pdf'] ?? [];

        return [
            'id' => $this->id,
            'name' => $this->name,
            'original_filename' => $this->original_filename,
            'extension' => $this->extension,
            'kind' => $this->kind->value,
            'mime_type' => $this->mime_type,
            'size_bytes' => $this->size_bytes,
            'page_count' => $this->page_count,
            'status' => $this->status->value,
            'folder_id' => $this->folder_id,
            'is_favorite' => (bool) ($this->is_favorite ?? false),
            'tags' => DocumentTagResource::collection($this->whenLoaded('tags')),
            'pdf' => [
                'encrypted' => (bool) ($pdf['encrypted'] ?? false),
                'version' => $pdf['pdf_version'] ?? null,
                'page_size' => $pdf['page_size'] ?? null,
                'title' => $pdf['title'] ?? null,
                'author' => $pdf['author'] ?? null,
            ],
            'thumbnail_url' => $this->thumbnail_path
                ? route('documents.thumbnail', ['document' => $this->id, 'v' => $this->updated_at?->timestamp], false)
                : null,
            // Versioned so viewers reload the file after an in-place edit.
            'file_url' => route('documents.file', ['document' => $this->id, 'v' => substr($this->checksum_sha256, 0, 12)], false),
            'download_url' => route('documents.download', $this->id, false),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
            'last_opened_at' => $this->last_opened_at?->toIso8601String(),
            'deleted_at' => $this->deleted_at?->toIso8601String(),
        ];
    }
}
