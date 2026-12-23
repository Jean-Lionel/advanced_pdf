<?php

namespace App\Actions\Accounts;

use App\Models\Document;
use App\Models\DocumentDraft;
use App\Models\PdfProcessingTask;
use App\Models\Signature;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Moves a visitor's work to the account they just signed in to, then removes the visitor. */
class ClaimGuest
{
    public function __construct(private readonly PurgeGuest $purge) {}

    public function handle(?User $guest, User $account): void
    {
        if ($guest === null || ! $guest->isGuest() || $account->isGuest() || $guest->is($account)) {
            return;
        }

        DB::transaction(function () use ($guest, $account) {
            $owner = ['user_id' => $account->id];
            Document::withTrashed()->where('user_id', $guest->id)->update($owner);
            DocumentDraft::where('user_id', $guest->id)->update($owner);
            PdfProcessingTask::where('user_id', $guest->id)->update($owner);
            Signature::where('user_id', $guest->id)
                ->update($account->signatures()->exists() ? [...$owner, 'is_default' => false] : $owner);
        });

        $this->purge->handle($guest);
    }
}
