<?php

namespace App\Notifications;

use App\Enums\Portal;
use Illuminate\Auth\Notifications\ResetPassword;

class PortalPasswordReset extends ResetPassword
{
    private readonly ?Portal $portal;

    public function __construct(#[\SensitiveParameter] string $token, ?string $portal)
    {
        parent::__construct($token);

        $this->portal = $portal === null ? null : Portal::tryFrom($portal);
    }

    protected function resetUrl($notifiable): string
    {
        $parameters = [
            'token' => $this->token,
            'email' => $notifiable->getEmailForPasswordReset(),
        ];
        if ($this->portal !== null) {
            $parameters['portal'] = $this->portal->value;
        }

        $origin = rtrim((string) config('app.url'), '/');
        if ((app()->isProduction() || config('app.force_https', false)) && str_starts_with(strtolower($origin), 'http://')) {
            $origin = 'https://'.substr($origin, 7);
        }

        return $origin.route('password.reset', $parameters, false);
    }
}
