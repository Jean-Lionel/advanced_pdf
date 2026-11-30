<?php

namespace App\Console\Commands;

use App\Pdf\EngineRegistry;
use App\Pdf\ToolRegistry;
use Illuminate\Console\Command;

/**
 * Reports which processing engines are installed and how many tools they unlock.
 */
class PdfDoctor extends Command
{
    protected $signature = 'pdf:doctor';

    protected $description = 'Check which PDF processing engines are installed on this server';

    public function handle(EngineRegistry $engines, ToolRegistry $tools): int
    {
        $engines->flush();

        $rows = [];
        foreach ($engines->names() as $name) {
            $engine = $engines->get($name);
            $rows[] = [
                $name,
                $engine->binary(),
                $engine->isAvailable() ? '<info>installed</info>' : '<error>missing</error>',
                $engine->version() ?? '—',
            ];
        }
        $this->table(['Engine', 'Binary', 'Status', 'Version'], $rows);

        $counts = collect($tools->all())->countBy('status');
        $this->line(sprintf(
            'Tools: %d available, %d coming soon, %d unavailable (missing engine), %d disabled.',
            $counts['available'] ?? 0, $counts['coming_soon'] ?? 0, $counts['unavailable'] ?? 0, $counts['disabled'] ?? 0,
        ));

        return self::SUCCESS;
    }
}
