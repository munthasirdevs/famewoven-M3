<?php

namespace App\Services;

use App\Enums\Portal;
use Firebase\JWT\JWK;
use Firebase\JWT\JWT;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use UnexpectedValueException;

final class GoogleIdentity
{
    private const ISSUER = 'https://accounts.google.com';

    private const CERTS = 'https://www.googleapis.com/oauth2/v3/certs';

    private const TOKEN = 'https://oauth2.googleapis.com/token';

    public static function enabled(): bool
    {
        return (request()->attributes->get('page_policy')['google_sign_in'] ?? false) === true
            && self::configured();
    }

    public static function configured(): bool
    {
        $url = config('services.google.redirect');
        $origin = rtrim(config('app.url'), '/');

        return config('services.google.enabled') === true
            && filled(config('services.google.client_id'))
            && filled(config('services.google.client_secret'))
            && $url === $origin.'/auth/google/callback'
            && (str_starts_with($origin, 'https://') || (app()->environment('local', 'testing')
                && preg_match('~^http://(?:localhost|127\.0\.0\.1)(?::[0-9]+)?$~D', $origin)));
    }

    public function begin(Request $request, Portal $portal, bool $link): string
    {
        abort_unless(self::enabled(), 404);
        $state = Str::random(64);
        $nonce = Str::random(64);
        $verifier = Str::random(64);
        $pending = $request->session()->get('google.pending', []);
        $pending[hash('sha256', $state)] = [
            'binding' => SecurityChange::binding($request, $portal),
            'purpose' => $link ? 'link' : 'login',
            'expires' => now()->addMinutes(5)->timestamp,
            'nonce' => $nonce,
            'verifier' => Crypt::encryptString($verifier),
        ];
        $request->session()->put('google.pending', array_slice($pending, -5, null, true));

        return $this->authorizationUrl($state, $nonce, $verifier);
    }

    private function authorizationUrl(string $state, string $nonce, #[\SensitiveParameter] string $verifier): string
    {
        return self::ISSUER.'/o/oauth2/v2/auth?'.http_build_query([
            'client_id' => config('services.google.client_id'),
            'redirect_uri' => config('services.google.redirect'),
            'response_type' => 'code',
            'scope' => 'openid email',
            'state' => $state,
            'nonce' => $nonce,
            'code_challenge' => JWT::urlsafeB64Encode(hash('sha256', $verifier, true)),
            'code_challenge_method' => 'S256',
            'prompt' => 'select_account',
            'hl' => 'en',
        ], '', '&', PHP_QUERY_RFC3986);
    }

    private function googleRequest(): PendingRequest
    {
        $bundle = config('services.google.ca_bundle');

        return Http::acceptJson()->withoutRedirecting()->connectTimeout(3)
            ->withOptions(['verify' => is_string($bundle) && trim($bundle) !== '' ? $bundle : true]);
    }

    public function exchange(#[\SensitiveParameter] string $code, #[\SensitiveParameter] string $verifier, string $nonce): string
    {
        $token = $this->googleRequest()->asForm()->timeout(8)
            ->post(self::TOKEN, [
                'grant_type' => 'authorization_code',
                'code' => $code,
                'client_id' => config('services.google.client_id'),
                'client_secret' => config('services.google.client_secret'),
                'redirect_uri' => config('services.google.redirect'),
                'code_verifier' => $verifier,
            ])->throw()->json('id_token');

        if (! is_string($token) || strlen($token) > 16384) {
            throw new UnexpectedValueException('Missing Google identity token.');
        }

        $header = json_decode(JWT::urlsafeB64Decode(explode('.', $token, 2)[0]), true, 8, JSON_THROW_ON_ERROR);
        if (($header['alg'] ?? null) !== 'RS256' || ! is_string($header['kid'] ?? null) || $header['kid'] === '') {
            throw new UnexpectedValueException('Invalid Google signing key.');
        }

        $keys = $this->keys($header['kid']);
        $claims = JWT::decode($token, $keys);
        $client = config('services.google.client_id');
        if (! in_array($claims->iss ?? null, [self::ISSUER, 'accounts.google.com'], true)
            || ($claims->aud ?? null) !== $client
            || (isset($claims->azp) && $claims->azp !== $client)
            || ! is_int($claims->exp ?? null) || $claims->exp <= now()->timestamp
            || ! is_int($claims->iat ?? null) || $claims->iat > now()->timestamp
            || ! is_string($claims->nonce ?? null) || ! hash_equals($nonce, $claims->nonce)
            || ($claims->email_verified ?? null) !== true || ! is_string($claims->email ?? null)
            || ! filter_var($claims->email, FILTER_VALIDATE_EMAIL)
            || ! is_string($claims->sub ?? null) || trim($claims->sub) === '' || strlen($claims->sub) > 255) {
            throw new UnexpectedValueException('Invalid Google identity.');
        }

        // Google supports two issuer spellings. Never use an email address as the identity.
        return hash('sha256', self::ISSUER."\0".$claims->sub);
    }

    private function keys(string $kid): array
    {
        $set = Cache::get('google.oidc.jwks');
        if (! is_array($set) || (! in_array($kid, array_column($set['keys'], 'kid'), true)
            && Cache::add('google.oidc.refresh', true, 30))) {
            $response = $this->googleRequest()->timeout(5)->get(self::CERTS)->throw();
            $set = ['keys' => array_values(array_filter($response->json('keys'), static fn ($key) => ($key['kty'] ?? null) === 'RSA' && ($key['alg'] ?? null) === 'RS256' && ($key['use'] ?? null) === 'sig'
            ))];
            $keys = JWK::parseKeySet($set);
            preg_match('/max-age=(\d+)/i', $response->header('Cache-Control'), $age);
            Cache::put('google.oidc.jwks', $set, min((int) ($age[1] ?? 300), 86400));

            return $keys;
        }

        return JWK::parseKeySet($set);
    }
}
