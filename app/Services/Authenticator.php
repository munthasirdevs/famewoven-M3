<?php

namespace App\Services;

use App\Models\User;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use OTPHP\TOTP;
use Symfony\Component\Clock\NativeClock;

final class Authenticator
{
    public function setup(User $user): array
    {
        $otp = TOTP::generate(new NativeClock, 20);
        $otp->setLabel($user->email);
        $otp->setIssuer('Famewoven');
        $writer = new Writer(new ImageRenderer(new RendererStyle(240), new SvgImageBackEnd));

        return [
            'secret' => $otp->getSecret(),
            'qr' => 'data:image/svg+xml;base64,'.base64_encode($writer->writeString($otp->getProvisioningUri())),
        ];
    }

    public function step(#[\SensitiveParameter] string $secret, #[\SensitiveParameter] string $code): ?int
    {
        if (! preg_match('/^[0-9]{6}$/D', $code)) {
            return null;
        }

        $otp = TOTP::createFromSecret($secret, new NativeClock);
        $period = $otp->getPeriod();
        $current = intdiv(now()->timestamp, $period);
        foreach ([$current, $current - 1, $current + 1] as $step) {
            if (hash_equals($otp->at($step * $period), $code)) {
                return $step;
            }
        }

        return null;
    }

    public function consume(User $user, #[\SensitiveParameter] string $code): bool
    {
        $secret = $user->authenticator_secret;
        if (! $secret || ($step = $this->step($secret, $code)) === null) {
            return false;
        }

        return User::whereKey($user->getKey())->where('auth_epoch', $user->auth_epoch)
            ->where('authenticator_last_step', '<', $step)
            ->update(['authenticator_last_step' => $step]) === 1;
    }
}
