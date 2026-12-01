<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SignatureResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'type' => $this->type,
            'font' => $this->font,
            'is_default' => $this->is_default,
            'image_url' => route('signatures.image', ['signature' => $this->id], false),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
