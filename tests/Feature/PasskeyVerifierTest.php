<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\PasskeyVerifier;
use CBOR\ByteStringObject;
use CBOR\MapObject;
use CBOR\NegativeIntegerObject;
use CBOR\TextStringObject;
use CBOR\UnsignedIntegerObject;
use Cose\Algorithms;
use Cose\Key\Ec2Key;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Passkeys\Exceptions\InvalidPasskeyException;
use OpenSSLAsymmetricKey;
use ParagonIE\ConstantTime\Base64UrlSafe;
use Tests\TestCase;
use Webauthn\AuthenticatorData;

class PasskeyVerifierTest extends TestCase
{
    use RefreshDatabase;

    private const RP_ID = 'workspace.example.test';

    private const ORIGIN = 'https://workspace.example.test';

    public function test_registration_stays_provisional_until_a_fresh_user_verified_assertion(): void
    {
        config([
            'passkeys.relying_party_id' => self::RP_ID,
            'passkeys.allowed_origins' => [self::ORIGIN],
            'passkeys.user_handle_secret' => 'fixture-only passkey handle secret',
            'passkeys.timeout' => 60_000,
        ]);

        $user = User::factory()->create();
        $verifier = app(PasskeyVerifier::class);
        $key = $this->newKey();
        $credentialId = random_bytes(32);

        $creationOptions = $verifier->registrationOptions($user);
        $creation = json_decode($creationOptions, true, flags: JSON_THROW_ON_ERROR);
        $registration = $this->registration($key, $credentialId, $creation['challenge']);

        $method = $verifier->register($user, $registration, $creationOptions)->refresh();

        $this->assertSame($credentialId, $method->credential_id);
        $this->assertSame(0, $method->sign_count);
        $this->assertNull($method->verified_at);

        $withoutUserVerification = $verifier->assertionOptions($user, $method);
        $options = json_decode($withoutUserVerification, true, flags: JSON_THROW_ON_ERROR);

        try {
            $verifier->verify($user, $this->assertion(
                $key, $credentialId, $creation['user']['id'], $options['challenge'], userVerified: false
            ), $withoutUserVerification);
            $this->fail('An assertion without user verification completed enrollment.');
        } catch (InvalidPasskeyException) {
            $this->assertNull($method->refresh()->verified_at);
        }

        $freshAssertionOptions = $verifier->assertionOptions($user, $method);
        $fresh = json_decode($freshAssertionOptions, true, flags: JSON_THROW_ON_ERROR);
        $this->assertNotSame($options['challenge'], $fresh['challenge']);

        $verified = $verifier->verify($user, $this->assertion(
            $key, $credentialId, $creation['user']['id'], $fresh['challenge'], userVerified: true
        ), $freshAssertionOptions)->refresh();

        $this->assertTrue($verified->is($method));
        $this->assertNotNull($verified->verified_at);
        $this->assertSame(1, $verified->sign_count);
        $this->assertDatabaseCount('security_methods', 1);
    }

    public function test_security_settings_register_and_confirm_a_passkey_before_issuing_codes(): void
    {
        config([
            'security.passkey_enrollment' => true,
            'passkeys.relying_party_id' => self::RP_ID,
            'passkeys.allowed_origins' => [self::ORIGIN],
            'passkeys.user_handle_secret' => 'fixture-only passkey handle secret',
        ]);
        \Illuminate\Support\Facades\Notification::fake();
        $user = User::factory()->create(['role' => 'client', 'status' => 'active']);
        $this->actingAsInPortal($user, \App\Enums\Portal::Client);
        $key = $this->newKey();
        $id = random_bytes(32);
        $setup = $this->post('/client/security/methods', ['operation' => 'passkey', 'password' => 'password'])
            ->assertOk()->assertSee('Create and verify passkey');
        $options = json_decode($setup->viewData('options'), true, flags: JSON_THROW_ON_ERROR);
        $this->withCredentials()->withCookie(config('session.cookie'), session()->getId());
        $proof = $this->postJson('/client/security/methods/passkey', [
            'credential' => $this->registration($key, $id, $options['challenge']),
        ])->assertOk()->json('options');
        $this->assertNull($user->securityMethods()->sole()->verified_at);
        $this->assertDatabaseCount('multi_factor_recovery_codes', 0);
        $this->post('/client/security/methods/passkey/confirm', [
            'credential' => $this->assertion($key, $id, $options['user']['id'], $proof['challenge'], true),
        ])->assertOk()->assertSee('Save your recovery codes');
        $this->assertNotNull($user->securityMethods()->sole()->verified_at);
        $this->assertDatabaseCount('multi_factor_recovery_codes', 10);
    }

    private function registration(OpenSSLAsymmetricKey $key, string $credentialId, string $challenge): string
    {
        $coordinates = openssl_pkey_get_details($key)['ec'];
        $publicKey = MapObject::create()
            ->add(UnsignedIntegerObject::create(1), UnsignedIntegerObject::create(2)) // EC2 key type
            ->add(UnsignedIntegerObject::create(3), NegativeIntegerObject::create(Algorithms::COSE_ALGORITHM_ES256))
            ->add(NegativeIntegerObject::create(-1), UnsignedIntegerObject::create(Ec2Key::CURVE_P256))
            ->add(NegativeIntegerObject::create(-2), ByteStringObject::create(str_pad($coordinates['x'], 32, "\0", STR_PAD_LEFT)))
            ->add(NegativeIntegerObject::create(-3), ByteStringObject::create(str_pad($coordinates['y'], 32, "\0", STR_PAD_LEFT)));
        $flags = AuthenticatorData::FLAG_UP | AuthenticatorData::FLAG_UV | AuthenticatorData::FLAG_AT;
        $authenticatorData = hash('sha256', self::RP_ID, true).chr($flags).pack('N', 0)
            .str_repeat("\0", 16).pack('n', strlen($credentialId)).$credentialId.(string) $publicKey;
        $attestation = MapObject::create()
            ->add(TextStringObject::create('fmt'), TextStringObject::create('none'))
            ->add(TextStringObject::create('attStmt'), MapObject::create())
            ->add(TextStringObject::create('authData'), ByteStringObject::create($authenticatorData));

        return $this->credential($credentialId, [
            'clientDataJSON' => Base64UrlSafe::encodeUnpadded($this->clientData('webauthn.create', $challenge)),
            'attestationObject' => Base64UrlSafe::encodeUnpadded((string) $attestation),
            'transports' => ['internal'],
        ]);
    }

    private function assertion(
        OpenSSLAsymmetricKey $key, string $credentialId, string $userHandle, string $challenge, bool $userVerified
    ): string {
        $clientData = $this->clientData('webauthn.get', $challenge);
        $flags = AuthenticatorData::FLAG_UP | ($userVerified ? AuthenticatorData::FLAG_UV : 0);
        $authenticatorData = hash('sha256', self::RP_ID, true).chr($flags).pack('N', 1);
        $this->assertTrue(openssl_sign($authenticatorData.hash('sha256', $clientData, true), $signature, $key, OPENSSL_ALGO_SHA256));

        return $this->credential($credentialId, [
            'clientDataJSON' => Base64UrlSafe::encodeUnpadded($clientData),
            'authenticatorData' => Base64UrlSafe::encodeUnpadded($authenticatorData),
            'signature' => Base64UrlSafe::encodeUnpadded($signature),
            'userHandle' => $userHandle,
        ]);
    }

    private function clientData(string $type, string $challenge): string
    {
        return json_encode([
            'type' => $type,
            'challenge' => $challenge,
            'origin' => self::ORIGIN,
            'crossOrigin' => false,
        ], JSON_THROW_ON_ERROR);
    }

    private function credential(string $credentialId, array $response): string
    {
        $encodedId = Base64UrlSafe::encodeUnpadded($credentialId);

        return json_encode([
            'id' => $encodedId,
            'rawId' => $encodedId,
            'type' => 'public-key',
            'response' => $response,
        ], JSON_THROW_ON_ERROR);
    }

    private function newKey(): OpenSSLAsymmetricKey
    {
        $parameters = ['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1'];
        $key = openssl_pkey_new($parameters);
        $windowsConfig = 'C:/php82/extras/ssl/openssl.cnf';

        if ($key === false && is_file($windowsConfig)) {
            $key = openssl_pkey_new($parameters + ['config' => $windowsConfig]);
        }

        $this->assertInstanceOf(OpenSSLAsymmetricKey::class, $key);

        return $key;
    }
}
