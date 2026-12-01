<?php

namespace App\Services;

use Closure;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use UnexpectedValueException;

class AuthThrottleStore
{
    private const TABLE = 'auth_throttle_buckets';

    private const RETENTION_SECONDS = 172_800;

    /**
     * Pass the bucket map by reference and the current epoch to the callback.
     * Audit writes on the same connection roll back with the state. Keep external
     * side effects outside the callback because database concurrency can retry it.
     *
     * @param  list<string>  $keys
     */
    public function mutate(array $keys, Closure $mutation): mixed
    {
        $keys = $this->sortedKeys($keys);

        return DB::transaction(function () use ($keys, $mutation): mixed {
            $initialExpiry = now()->timestamp + self::RETENTION_SECONDS;
            $initialRows = array_map(fn (string $key) => [
                'bucket_key' => $key,
                'state' => '{}',
                'expires_at' => $initialExpiry,
            ], $keys);

            // Write before reading so SQLite acquires its write lock before a snapshot.
            DB::table(self::TABLE)->upsert($initialRows, ['bucket_key'], ['bucket_key']);

            $rows = DB::table(self::TABLE)
                ->whereIn('bucket_key', $keys)
                ->orderBy('bucket_key')
                ->lockForUpdate()
                ->get()
                ->keyBy('bucket_key');
            $now = now()->timestamp;
            $states = [];

            foreach ($keys as $key) {
                $row = $rows->get($key) ?? throw new UnexpectedValueException('Authentication throttle bucket could not be loaded.');
                $expiry = filter_var($row->expires_at, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
                if ($expiry === false || ! is_string($row->state) || ! str_starts_with(ltrim($row->state), '{')) {
                    throw new UnexpectedValueException('Invalid stored authentication throttle bucket.');
                }

                $state = json_decode($row->state, true, flags: JSON_THROW_ON_ERROR);
                $this->validateState($state);

                $states[$key] = $expiry > $now ? $state : [];
            }

            $result = $mutation($states, $now);
            $expected = array_fill_keys($keys, true);

            if (count($states) !== count($keys) || array_diff_key($states, $expected) !== []) {
                throw new UnexpectedValueException('Authentication throttle mutation changed the bucket keys.');
            }

            $expiry = $now + self::RETENTION_SECONDS;
            $updates = [];
            foreach ($keys as $key) {
                $this->validateState($states[$key]);
                $updates[] = [
                    'bucket_key' => $key,
                    'state' => json_encode((object) $states[$key], JSON_THROW_ON_ERROR),
                    'expires_at' => $expiry,
                ];
            }

            DB::table(self::TABLE)->upsert($updates, ['bucket_key'], ['state', 'expires_at']);

            return $result;
        }, attempts: 3);
    }

    public function purgeExpired(): int
    {
        return DB::table(self::TABLE)->where('expires_at', '<=', now()->timestamp)->delete();
    }

    /**
     * @param  list<string>  $keys
     * @return list<string>
     */
    private function sortedKeys(array $keys): array
    {
        if ($keys === []) {
            throw new InvalidArgumentException('At least one authentication throttle key is required.');
        }

        foreach ($keys as $key) {
            if (! is_string($key) || preg_match('/\A[0-9a-f]{64}\z/', $key) !== 1) {
                throw new InvalidArgumentException('Invalid authentication throttle key.');
            }
        }

        $keys = array_unique($keys);
        sort($keys, SORT_STRING);

        return $keys;
    }

    private function validateState(mixed $state): void
    {
        if (! is_array($state) || ($state !== [] && array_is_list($state))) {
            throw new UnexpectedValueException('Authentication throttle state must be a keyed array.');
        }
    }
}
