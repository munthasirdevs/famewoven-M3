<?php

namespace Tests;

use App\Enums\Portal;
use App\Models\User;
use App\Services\PortalSession;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Http\Request;

abstract class TestCase extends BaseTestCase
{
    protected function useTemporaryLog(): string
    {
        $original = storage_path();
        $temporary = $original.'/framework/testing/logs-'.bin2hex(random_bytes(10));
        \Illuminate\Support\Facades\File::ensureDirectoryExists($temporary.'/logs');
        $this->app->useStoragePath($temporary);
        $this->beforeApplicationDestroyed(function () use ($original, $temporary): void {
            $this->app->useStoragePath($original);
            \Illuminate\Support\Facades\File::deleteDirectory($temporary);
        });

        return storage_path('logs/laravel.log');
    }

    protected function actingAsInPortal(User $user, Portal $portal = Portal::Admin): static
    {
        $this->startSession();
        $request = Request::create('/', 'GET', [], [], [], $this->serverVariables);
        $request->setLaravelSession($this->app['session.store']);
        $this->app->make(PortalSession::class)->start($request, $user, $portal);

        return $this->actingAs($user);
    }

    protected function actingAsWithMfa(User $user): static
    {
        return $this->withSession([
            'mfa' => [
                'verified' => [
                    'user_id' => $user->getKey(),
                    'password_fingerprint' => hash('sha256', $user->getAuthPassword()),
                ],
            ],
        ])->actingAsInPortal($user);
    }
}
