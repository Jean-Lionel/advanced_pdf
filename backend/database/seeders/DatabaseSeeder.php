<?php

namespace Database\Seeders;

use App\Actions\Documents\StoreUploadedDocument;
use App\Enums\PlanTier;
use App\Enums\UserRole;
use App\Models\Document;
use App\Models\Subscription;
use App\Models\User;
use App\Support\SimplePdfWriter;
use Illuminate\Database\Seeder;
use Illuminate\Http\UploadedFile;

/**
 * Demo workspace for local development.
 *
 *   Demo account:  demo@advanced-pdf.test  /  Demo1234
 *   Admin account: admin@advanced-pdf.test /  Admin1234
 *
 * Documents are real PDF/PNG files, stored and inspected through the normal upload pipeline.
 */
class DatabaseSeeder extends Seeder
{
    public function run(StoreUploadedDocument $store): void
    {
        // Inspect files immediately instead of waiting for a queue worker.
        config(['queue.default' => 'sync']);

        $demo = $this->user('Jean Demo', 'demo@advanced-pdf.test', 'Demo1234', PlanTier::Premium);
        $this->user('Admin', 'admin@advanced-pdf.test', 'Admin1234', PlanTier::Enterprise, UserRole::Admin);

        if ($demo->documents()->withTrashed()->exists()) {
            return; // already seeded
        }

        $folders = collect(['Contrats', 'Factures', 'Ressources humaines'])
            ->mapWithKeys(fn (string $name) => [$name => $demo->folders()->create(['name' => $name])]);

        $samples = [
            ['Contrat de prestation - Advanced IT.pdf', 'Contrats', ['Contrat', 'Client'], 6],
            ['Accord de confidentialité (NDA).pdf', 'Contrats', ['Juridique'], 3],
            ['Facture 2026-0142.pdf', 'Factures', ['Comptabilité'], 1],
            ['Facture 2026-0143.pdf', 'Factures', ['Comptabilité'], 2],
            ['Rapport annuel 2026.pdf', null, ['Rapport'], 12],
            ['Fiche de poste - Développeur.pdf', 'Ressources humaines', ['RH'], 2],
            ['Procès-verbal réunion du 14 novembre.pdf', null, [], 4],
        ];

        $tmp = storage_path('app/seed-tmp');
        @mkdir($tmp, 0700, true);

        foreach ($samples as $i => [$name, $folder, $tags, $pages]) {
            $path = "{$tmp}/sample-{$i}.pdf";
            $writer = new SimplePdfWriter;
            for ($p = 1; $p <= $pages; $p++) {
                $writer->addPage(pathinfo($name, PATHINFO_FILENAME), [
                    "Page {$p} / {$pages}",
                    '',
                    'Document de démonstration généré pour Advanced PDF.',
                    'Everything you need to work with PDFs.',
                ]);
            }
            $writer->save($path);

            $document = $store->handle($demo, new UploadedFile($path, $name, 'application/pdf', null, true), $folder ? $folders[$folder] : null);
            $this->tag($demo, $document, $tags);
            $this->age($document, days: count($samples) - $i);
            @unlink($path);
        }

        // A sample image.
        $png = "{$tmp}/scan.png";
        $image = imagecreatetruecolor(1240, 1754);
        imagefill($image, 0, 0, imagecolorallocate($image, 248, 250, 252));
        imagefilledrectangle($image, 100, 120, 1140, 220, imagecolorallocate($image, 36, 83, 240));
        imagestring($image, 5, 120, 160, 'Advanced PDF - scan de demonstration', imagecolorallocate($image, 255, 255, 255));
        imagepng($image, $png);
        imagedestroy($image);
        $scan = $store->handle($demo, new UploadedFile($png, 'Scan carte d’identité.png', 'image/png', null, true));
        $this->tag($demo, $scan, ['Scan']);
        @unlink($png);
        @rmdir($tmp);

        // Favourites and one trashed document.
        $demo->documents()->where('name', 'like', 'Contrat%')->get()
            ->each(fn (Document $d) => $demo->favorites()->create(['favoritable_type' => 'document', 'favoritable_id' => $d->id]));
        foreach (['merge-pdf', 'compress-pdf', 'sign-pdf'] as $tool) {
            $demo->favorites()->create(['favoritable_type' => 'tool', 'favoritable_id' => $tool]);
        }
        $demo->documents()->where('name', 'Facture 2026-0143.pdf')->first()?->delete();
    }

    private function user(string $name, string $email, string $password, PlanTier $plan, UserRole $role = UserRole::User): User
    {
        $user = User::firstOrCreate(['email' => $email], [
            'name' => $name,
            'password' => $password,
            'locale' => 'fr',
        ]);
        $user->forceFill(['role' => $role, 'email_verified_at' => $user->email_verified_at ?? now()])->save();
        $user->profile()->firstOrCreate([], ['company' => 'Advanced IT', 'timezone' => 'Africa/Bujumbura']);
        if (! $user->subscriptions()->exists()) {
            $user->subscriptions()->create(Subscription::attributesFor($plan));
        }

        return $user;
    }

    /** @param  list<string>  $names */
    private function tag(User $user, Document $document, array $names): void
    {
        $ids = collect($names)->map(fn (string $n) => $user->tags()->firstOrCreate(['name' => $n], ['color' => ['blue', 'violet', 'green', 'amber', 'teal'][crc32($n) % 5]])->id);
        $document->tags()->sync($ids);
    }

    private function age(Document $document, int $days): void
    {
        $date = now()->subDays($days)->subMinutes(random_int(0, 600));
        Document::withoutTimestamps(fn () => $document->forceFill(['created_at' => $date, 'updated_at' => $date])->save());
    }
}
