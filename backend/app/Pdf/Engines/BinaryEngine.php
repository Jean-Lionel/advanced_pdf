<?php

namespace App\Pdf\Engines;

use App\Pdf\Exceptions\EngineException;
use App\Pdf\Exceptions\EngineUnavailableException;
use Illuminate\Contracts\Process\ProcessResult;
use Illuminate\Support\Facades\Process;
use Symfony\Component\Process\ExecutableFinder;

/**
 * Base class for engines that wrap an external command-line program.
 *
 * Commands are always run with an argument array (never through a shell string),
 * with a timeout, so user-controlled values cannot inject shell syntax.
 */
abstract class BinaryEngine
{
    /** Engine identifier used by config/tools.php (e.g. "qpdf"). */
    abstract public function name(): string;

    /** Key in config('pdf.binaries') holding the main executable. */
    abstract protected function binaryKey(): string;

    /** @return list<string> Arguments that print the version. */
    protected function versionArguments(): array
    {
        return ['--version'];
    }

    public function binary(): string
    {
        return (string) config('pdf.binaries.'.$this->binaryKey());
    }

    public function isAvailable(): bool
    {
        $binary = $this->binary();

        if ($binary === '') {
            return false;
        }

        if (str_contains($binary, DIRECTORY_SEPARATOR)) {
            return is_file($binary) && is_executable($binary);
        }

        return (new ExecutableFinder)->find($binary) !== null;
    }

    public function version(): ?string
    {
        if (! $this->isAvailable()) {
            return null;
        }

        $result = Process::timeout(10)->run([$this->binary(), ...$this->versionArguments()]);
        $output = trim($result->output()."\n".$result->errorOutput());

        return $output === '' ? null : strtok($output, "\n");
    }

    /**
     * @param  list<string>  $arguments
     *
     * @throws EngineException when the command exits with a non-zero status
     */
    protected function run(array $arguments, ?string $workingDirectory = null, ?int $timeout = null, ?string $binary = null, ?array $environment = null): ProcessResult
    {
        if (! $this->isAvailable()) {
            throw new EngineUnavailableException($this->name());
        }

        $process = Process::timeout($timeout ?? (int) config('pdf.process_timeout'));

        if ($workingDirectory !== null) {
            $process = $process->path($workingDirectory);
        }
        if ($environment !== null) {
            $process = $process->env($environment);
        }

        $result = $process->run([$binary ?? $this->binary(), ...$arguments]);

        if ($result->failed()) {
            throw EngineException::fromResult($this->name(), $result);
        }

        return $result;
    }
}
