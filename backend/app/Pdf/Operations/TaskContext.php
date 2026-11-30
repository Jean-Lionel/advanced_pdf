<?php

namespace App\Pdf\Operations;

use App\Models\Document;
use App\Models\PdfProcessingTask;
use App\Pdf\Exceptions\ProcessingException;
use Illuminate\Support\Facades\Lang;

/**
 * What an operation can see and do: its task, validated options, input documents and a private work directory.
 */
final class TaskContext
{
    /** @param  array<string, Document>  $documents  Input documents keyed by id */
    public function __construct(
        public readonly PdfProcessingTask $task,
        public readonly array $documents,
        public readonly string $workDir,
    ) {}

    /** @return array<string, mixed> */
    public function options(): array
    {
        return $this->task->options ?? [];
    }

    public function option(string $key, mixed $default = null): mixed
    {
        return data_get($this->options(), $key, $default);
    }

    public function document(string $id): Document
    {
        return $this->documents[$id] ?? throw new ProcessingException('document_missing');
    }

    /** The first input document (single-input tools). */
    public function primary(): Document
    {
        $id = $this->task->input_document_ids[0] ?? null;

        return $id ? $this->document($id) : throw new ProcessingException('document_missing');
    }

    public function path(string $file): string
    {
        return $this->workDir.'/'.$file;
    }

    /** Updates progress (0-100) and stops early if the user cancelled the task. */
    public function progress(int $percent): void
    {
        $this->ensureNotCancelled();
        $this->task->forceFill(['progress' => max(0, min(99, $percent))])->save();
    }

    public function ensureNotCancelled(): void
    {
        if ($this->task->newQuery()->whereKey($this->task->id)->value('status') === 'cancelled') {
            throw new ProcessingException('cancelled');
        }
    }

    public function log(string $message, array $context = [], string $level = 'info'): void
    {
        $this->task->logs()->create(['level' => $level, 'message' => $message, 'context' => $context ?: null]);
    }

    /** Output name in the task owner's language, e.g. "Contrat (pages 1-3).pdf". */
    public function name(string $key, array $replace = [], string $extension = 'pdf'): string
    {
        $base = Lang::get("processing.names.{$key}", $replace, $this->task->locale ?: 'fr');
        $base = trim(str_replace(['/', '\\'], '-', $base));

        $base = mb_substr($base, 0, 190);

        return $extension === '' ? $base : $base.'.'.$extension;
    }

    /** File name without extension, for building output names. */
    public static function baseName(Document $document): string
    {
        return preg_replace('/\.[A-Za-z0-9]{1,5}$/', '', $document->name) ?: $document->name;
    }
}
