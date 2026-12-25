<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;

class MultiFactorRecoveryCodes
{
    /** @return list<string> */
    public function issue(User $user): array
    {
        return DB::transaction(function () use ($user): array {
            User::whereKey($user->getKey())->lockForUpdate()->firstOrFail();
            $timestamp = now();
            $codes = [];
            $rows = [];
            for ($index = 0; $index < 10; $index++) {
                $raw = bin2hex(random_bytes(10));
                $codes[] = strtoupper(implode('-', str_split($raw, 5)));
                $rows[] = [
                    'user_id' => $user->getKey(),
                    'code_digest' => hash('sha256', $raw),
                    'created_at' => $timestamp,
                ];
            }

            DB::table('multi_factor_recovery_codes')->where('user_id', $user->getKey())->whereNull('used_at')->delete();
            DB::table('multi_factor_recovery_codes')->insert($rows);

            return $codes;
        });
    }

    public function consume(User $user, #[\SensitiveParameter] string $code): bool
    {
        $normalized = strtolower(preg_replace('/[\s-]+/', '', $code));
        if (preg_match('/\A[0-9a-f]{20}\z/', $normalized) !== 1) {
            return false;
        }

        return DB::table('multi_factor_recovery_codes')->where('user_id', $user->getKey())
            ->where('code_digest', hash('sha256', $normalized))->whereNull('used_at')
            ->update(['used_at' => now()]) === 1;
    }
}
