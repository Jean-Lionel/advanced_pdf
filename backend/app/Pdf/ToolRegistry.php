<?php

namespace App\Pdf;

use App\Enums\ToolStatus;

/**
 * The tool catalogue (config/tools.php) combined with what this server can actually run.
 */
class ToolRegistry
{
    public function __construct(private readonly EngineRegistry $engines) {}

    public function exists(string $slug): bool
    {
        return array_key_exists($slug, config('tools.tools'));
    }

    /** @return list<string> */
    public function categories(): array
    {
        return config('tools.categories');
    }

    public function status(string $slug): ToolStatus
    {
        $tool = config("tools.tools.{$slug}");

        if (in_array($slug, config('tools.disabled', []), true)) {
            return ToolStatus::Disabled;
        }

        if (! $tool['implemented']) {
            return ToolStatus::ComingSoon;
        }

        foreach ($tool['engines'] as $engine) {
            if (! $this->engines->isAvailable($engine)) {
                return ToolStatus::Unavailable;
            }
        }

        return ToolStatus::Available;
    }

    public function accountOnly(string $slug): bool
    {
        return in_array($slug, config('pdf.guest.account_only_tools'), true);
    }

    /**
     * @return list<array{slug: string, category: string, phase: int, engines: list<string>, status: string, account_only: bool}>
     */
    public function all(): array
    {
        $out = [];
        foreach (config('tools.tools') as $slug => $tool) {
            $out[] = [
                'slug' => $slug,
                'category' => $tool['category'],
                'phase' => $tool['phase'],
                'engines' => $tool['engines'],
                'status' => $this->status($slug)->value,
                'account_only' => $this->accountOnly($slug),
            ];
        }

        return $out;
    }
}
