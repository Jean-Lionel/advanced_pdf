<?php

namespace App\Pdf\Operations;

final class OutputFile
{
    /**
     * @param  string  $path  File inside the task's work directory
     * @param  string  $name  Display name of the document to create (with extension)
     */
    public function __construct(public readonly string $path, public readonly string $name) {}
}
