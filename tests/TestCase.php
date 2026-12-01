<?php

namespace Tests;

use App\Models\User;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function actingAsWithMfa(User $user): static
    {
        return $this->withSession([
            'mfa' => [
                'verified' => [
                    'user_id' => $user->getKey(),
                    'password_fingerprint' => hash('sha256', $user->getAuthPassword()),
                ],
            ],
        ])->actingAs($user);
    }
}
