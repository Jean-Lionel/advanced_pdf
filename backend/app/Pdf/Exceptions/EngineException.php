<?php

namespace App\Pdf\Exceptions;

use Illuminate\Contracts\Process\ProcessResult;
use RuntimeException;

/**
 * An external engine failed. The message is technical and must be logged, never shown to users.
 */
class EngineException extends RuntimeException
{
    public static function fromResult(string $engine, ProcessResult $result): self
    {
        $stderr = mb_substr(trim($result->errorOutput()), 0, 2000);

        return new self(sprintf('[%s] exited with code %s: %s', $engine, $result->exitCode(), $stderr));
    }
}
