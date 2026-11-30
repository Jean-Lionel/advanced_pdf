<?php

namespace App\Pdf\Exceptions;

use RuntimeException;

/**
 * An expected processing failure with a stable, user-facing code
 * (translated by the client, e.g. "encrypted", "invalid_pages").
 */
class ProcessingException extends RuntimeException
{
    public function __construct(public readonly string $errorCode, string $message = '')
    {
        parent::__construct($message !== '' ? $message : $errorCode);
    }
}
