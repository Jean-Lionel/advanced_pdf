<?php

namespace App\Actions\Accounts;

use App\Actions\Documents\PurgeDocument;
use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;

/** Permanently deletes a temporary visitor and every file it left. */
class PurgeGuest
{
    public function __construct(private readonly PurgeDocument $purgeDocument) {}

    public function handle(User $guest): void
    {
        if (! $guest->isGuest()) {
            throw new InvalidArgumentException('Only guest users can be purged.');
        }

        $disk = Storage::disk((string) config('pdf.disk'));

        $guest->documents()->withTrashed()->get()->each(fn ($document) => $this->purgeDocument->handle($document));
        $disk->delete($guest->signatures()->pluck('storage_path')->all());
        $disk->deleteDirectory('overlays/'.$guest->id);
        $disk->deleteDirectory('client-uploads/'.$guest->id);

        // The audit trail contains file names, which must not outlive the files.
        ActivityLog::where('user_id', $guest->id)->delete();
        DB::table('sessions')->where('user_id', $guest->id)->delete();
        $guest->delete();
    }
}
