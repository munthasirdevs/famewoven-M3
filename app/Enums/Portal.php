<?php

namespace App\Enums;

use App\Models\User;
use Illuminate\Http\Request;

enum Portal: string
{
    case Admin = 'admin';
    case Influencer = 'influencer';
    case Partner = 'partner';
    case Client = 'client';

    public static function forRequest(Request $request): self
    {
        return self::from($request->route('portal', self::Admin->value));
    }

    /** @return list<string> */
    public function roles(): array
    {
        return match ($this) {
            self::Admin => array_keys(User::roles()),
            self::Influencer => ['influencer'],
            self::Partner => ['business_partner'],
            self::Client => ['client'],
        };
    }

    public function routeName(string $action): string
    {
        return $this === self::Admin ? "admin.{$action}" : "portal.{$this->value}.{$action}";
    }

    public function homeRoute(): string
    {
        return $this->routeName($this === self::Admin ? 'dashboard' : 'home');
    }

    /** @return array<string, string> */
    public function viewData(): array
    {
        $label = match ($this) {
            self::Admin => 'Admin',
            self::Influencer => 'Influencer',
            self::Partner => 'Business Partner',
            self::Client => 'Client',
        };

        return [
            'slug' => $this->value,
            'label' => $label,
            'title' => "{$label} Login",
            'login' => $this->routeName('login'),
            'submit' => $this->routeName('login.submit'),
            'home' => $this->homeRoute(),
            'logout' => $this->routeName('logout'),
            'description' => match ($this) {
                self::Admin => 'Sign in to manage the Famewoven workspace.',
                self::Influencer => 'Sign in to your Famewoven creator workspace.',
                self::Partner => 'Sign in to your Famewoven partner workspace.',
                self::Client => 'Sign in to your Famewoven client workspace.',
            },
        ];
    }
}
