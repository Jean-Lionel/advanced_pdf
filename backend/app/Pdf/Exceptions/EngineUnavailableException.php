<?php

namespace App\Pdf\Exceptions;

class EngineUnavailableException extends EngineException
{
    public function __construct(public readonly string $engine)
    {
        parent::__construct("Processing engine [{$engine}] is not installed on this server.");
    }
}
