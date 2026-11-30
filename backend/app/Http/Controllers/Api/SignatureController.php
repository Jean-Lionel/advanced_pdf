<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreSignatureRequest;
use App\Http\Resources\SignatureResource;
use App\Models\Signature;
use App\Models\User;
use App\Services\ActivityLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * Library of reusable *visual* signatures (images drawn, typed or uploaded in the browser).
 * These are images placed on pages, not certificate-based digital signatures.
 * Every lookup is scoped to the current user, so other users' signatures answer 404.
 */
class SignatureController extends Controller
{
    private const MAX_PER_USER = 20;

    public function __construct(private readonly ActivityLogger $activity) {}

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

        if ($user->signatures()->count() >= self::MAX_PER_USER) {
            throw ValidationException::withMessages(['image' => __('signatures.limit', ['max' => self::MAX_PER_USER])]);
        }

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

        $this->activity->log($user, 'signature.created', $signature, ['type' => $signature->type]);

        return (new SignatureResource($signature))->response()->setStatusCode(201);
    }

    public function update(Request $request, string $signature): SignatureResource
    {
        /** @var User $user */
        $user = $request->user();
        $record = $user->signatures()->findOrFail($signature);
        $data = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:80'],
            'is_default' => ['sometimes', 'boolean'],
        ]);

        DB::transaction(function () use ($user, $record, $data) {
            if (! empty($data['is_default'])) {
                $user->signatures()->whereKeyNot($record->id)->update(['is_default' => false]);
            }
            $record->fill($data)->save();
        });

        return new SignatureResource($record->refresh());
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

    public function image(Request $request, string $signature): Response
    {
        $record = $request->user()->signatures()->findOrFail($signature);
        $disk = Storage::disk((string) config('pdf.disk'));
        abort_unless($disk->exists($record->storage_path), 404);

        return response($disk->get($record->storage_path), 200, [
            'Content-Type' => $disk->mimeType($record->storage_path) ?: 'application/octet-stream',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function destroy(Request $request, string $signature): Response
    {
        /** @var User $user */
        $user = $request->user();
        $record = $user->signatures()->findOrFail($signature);
        $wasDefault = $record->is_default;
        $path = $record->storage_path;
        $name = $record->name;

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

        $this->activity->log($user, 'signature.deleted', null, ['name' => $name]);

        return response()->noContent();
    }
}
