<?php

namespace App\Pdf\Operations;

final class OperationResult
{
    /**
     * @param  list<OutputFile>  $files  Files to save as documents (may be empty)
     * @param  array<string, mixed>  $data  Extra outcome shown to the user (sizes, counts…)
     * @param  string|null  $folderName  When set, outputs go into a new sub-folder with this name
     * @param  bool  $replacePrimary  When true, the single output replaces the primary input's content
     *                                (its previous file is kept as a version) instead of creating a document
     */
    public function __construct(
        public readonly array $files,
        public readonly array $data = [],
        public readonly ?string $folderName = null,
        public readonly bool $replacePrimary = false,
    ) {}
}
