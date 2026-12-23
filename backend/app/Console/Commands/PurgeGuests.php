<?php

namespace App\Console\Commands;

use App\Actions\Accounts\PurgeGuest;
use App\Models\User;
use Illuminate\Console\Command;

class PurgeGuests extends Command
{
    protected $signature = 'guests:purge';

    protected $description = 'Delete expired visitors (no account) and their files';

    public function handle(PurgeGuest $purge): int
    {
        $count = 0;
        User::where('guest_expires_at', '<=', now())->chunkById(100, function ($guests) use ($purge, &$count) {
            foreach ($guests as $guest) {
                $purge->handle($guest);
                $count++;
            }
        });
        $this->info("Expired guests purged: {$count}.");

        return self::SUCCESS;
    }
}
