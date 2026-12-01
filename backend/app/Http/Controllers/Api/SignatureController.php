<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreSignatureRequest;
use App\Http\Resources\SignatureResource;
use App\Models\Signature;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class SignatureController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        return SignatureResource::collection(
            $request->user()->signatures()->orderByDesc('is_default')->latest()->get()
        );
    }

    public function store(StoreSignatureRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $data = $request->validated();
        $makeDefault = (bool) ($data['is_default'] ?? false) || ! $user->signatures()->exists();
        $path = $request->file('image')->store('signatures/'.$user->id, (string) config('pdf.disk'));

        try {
            $signature = DB::transaction(function () use ($user, $data, $makeDefault, $path) {
                if ($makeDefault) {
                    $user->signatures()->update(['is_default' => false]);
                }

                $signature = new Signature([
                    'name' => $data['name'],
                    'type' => $data['type'],
                    'font' => $data['font'] ?? null,
                    'storage_path' => $path,
                    'is_default' => $makeDefault,
                ]);
                $signature->user()->associate($user);
                $signature->save();

                return $signature;
            });
        } catch (\Throwable $exception) {
            Storage::disk((string) config('pdf.disk'))->delete($path);
            throw $exception;
        }

        return (new SignatureResource($signature))->response()->setStatusCode(201);
    }

    public function image(Request $request, string $signature): Response
    {
        $record = $request->user()->signatures()->findOrFail($signature);
        $disk = Storage::disk((string) config('pdf.disk'));
        abort_unless($disk->exists($record->storage_path), 404);

        return response($disk->get($record->storage_path), 200, [
            'Content-Type' => $disk->mimeType($record->storage_path) ?? 'application/octet-stream',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function makeDefault(Request $request, string $signature): SignatureResource
    {
        /** @var User $user */
        $user = $request->user();
        $record = $user->signatures()->findOrFail($signature);

        DB::transaction(function () use ($user, $record) {
            $user->signatures()->update(['is_default' => false]);
            $record->refresh()->forceFill(['is_default' => true])->save();
        });

        return new SignatureResource($record->refresh());
    }

    public function destroy(Request $request, string $signature): Response
    {
        /** @var User $user */
        $user = $request->user();
        $record = $user->signatures()->findOrFail($signature);
        $wasDefault = $record->is_default;
        $path = $record->storage_path;

        DB::transaction(function () use ($record, $user, $wasDefault) {
            $record->delete();

            if ($wasDefault) {
                $nextDefault = $user->signatures()->oldest()->first();
                if ($nextDefault !== null) {
                    $nextDefault->forceFill(['is_default' => true])->save();
                }
            }
        });

        $disk = Storage::disk((string) config('pdf.disk'));
        if (! $disk->delete($path) && $disk->exists($path)) {
            throw new \RuntimeException('Unable to remove the deleted signature image.');
        }

        return response()->noContent();
    }
}
