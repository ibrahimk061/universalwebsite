<?php

namespace App\Domain\Orders\Services;

use App\Domain\Orders\Models\IdempotencyKey;
use App\Support\Api\ApiProblem;
use Closure;
use Illuminate\Database\UniqueConstraintViolationException;
use Throwable;

/**
 * Runs a request at most once per Idempotency-Key (CLAUDE.md §10).
 *
 * - Same key + same payload: replays the stored response.
 * - Same key + different payload: 409 idempotency_conflict.
 * - Same key while the first request is still running: 409 idempotency_in_progress.
 * - A request that fails releases the key, so the client can retry.
 *
 * Stored responses are encrypted (they may hold an order access token)
 * and expire after TTL_HOURS.
 */
final class IdempotencyGuard
{
    public const TTL_HOURS = 24;

    /**
     * @param  Closure(): array{0: int, 1: array<string, mixed>, 2?: int|null}  $run  returns [status, body, resource id]
     * @return array{0: int, 1: array<string, mixed>, 2: bool} [status, body, replayed]
     */
    public function run(string $scope, string $key, string $requestHash, Closure $run): array
    {
        if ($key === '' || strlen($key) > 255) {
            throw new ApiProblem(400, 'idempotency_key_required', 'Send an Idempotency-Key header (up to 255 characters).');
        }

        $keyHash = hash('sha256', $scope.'|'.$key);
        IdempotencyKey::query()->whereKey($keyHash)->where('expires_at', '<', now())->delete();

        try {
            IdempotencyKey::query()->create([
                'key_hash' => $keyHash,
                'scope' => $scope,
                'request_hash' => $requestHash,
                'expires_at' => now()->addHours(self::TTL_HOURS),
            ]);
        } catch (UniqueConstraintViolationException) {
            return $this->replay($keyHash, $requestHash);
        }

        try {
            $result = $run();
        } catch (Throwable $e) {
            IdempotencyKey::query()->whereKey($keyHash)->delete();

            throw $e;
        }

        $row = IdempotencyKey::query()->findOrFail($keyHash);
        $row->forceFill([
            'response_code' => $result[0],
            'response_body' => $result[1],
            'resource_id' => $result[2] ?? null,
        ])->save();

        return [$result[0], $result[1], false];
    }

    /**
     * @return array{0: int, 1: array<string, mixed>, 2: bool}
     */
    private function replay(string $keyHash, string $requestHash): array
    {
        $stored = IdempotencyKey::query()->find($keyHash);
        if ($stored === null) {
            throw new ApiProblem(409, 'idempotency_in_progress', 'This request is already being processed. Please wait a moment.');
        }
        if (! hash_equals($stored->request_hash, $requestHash)) {
            throw new ApiProblem(409, 'idempotency_conflict', 'This Idempotency-Key was already used for a different request.');
        }
        if ($stored->response_code === null || $stored->response_body === null) {
            throw new ApiProblem(409, 'idempotency_in_progress', 'This request is already being processed. Please wait a moment.');
        }

        return [$stored->response_code, $stored->response_body, true];
    }
}
