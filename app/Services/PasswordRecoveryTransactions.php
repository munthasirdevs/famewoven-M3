<?php

namespace App\Services;

use Closure;
use Illuminate\Support\Str;
use RuntimeException;

class PasswordRecoveryTransactions
{
    public function __construct(private readonly AuthThrottleStore $store) {}

    public function locked(string $email, Closure $operation): mixed
    {
        $secret = config('app.key');
        if (! is_string($secret) || $secret === '') {
            throw new RuntimeException('Password recovery cannot verify the request.');
        }

        $key = hash_hmac('sha256', 'password-recovery-token:'.Str::lower(trim($email)), $secret);

        return $this->store->mutate([$key], static fn (): mixed => $operation());
    }
}
