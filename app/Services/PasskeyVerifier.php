<?php

namespace App\Services;

use App\Models\SecurityMethod;
use App\Models\User;
use Cose\Algorithms;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Laravel\Passkeys\Exceptions\InvalidPasskeyException;
use Laravel\Passkeys\Passkeys;
use Laravel\Passkeys\Support\WebAuthn;
use RuntimeException;
use Throwable;
use Webauthn\AuthenticatorAssertionResponse;
use Webauthn\AuthenticatorAttestationResponse;
use Webauthn\AuthenticatorSelectionCriteria;
use Webauthn\CredentialRecord;
use Webauthn\Exception\WebauthnException;
use Webauthn\PublicKeyCredential;
use Webauthn\PublicKeyCredentialCreationOptions;
use Webauthn\PublicKeyCredentialDescriptor;
use Webauthn\PublicKeyCredentialOptions;
use Webauthn\PublicKeyCredentialParameters;
use Webauthn\PublicKeyCredentialRequestOptions;
use Webauthn\PublicKeyCredentialRpEntity;
use Webauthn\PublicKeyCredentialUserEntity;

class PasskeyVerifier
{
    public function registrationOptions(User $user): string
    {
        return $this->encodeOptions(PublicKeyCredentialCreationOptions::create(
            rp: PublicKeyCredentialRpEntity::create(Passkeys::relyingPartyName(), Passkeys::relyingPartyId()),
            user: PublicKeyCredentialUserEntity::create($user->email, $this->userHandle($user), $user->name),
            challenge: random_bytes(32),
            pubKeyCredParams: [
                PublicKeyCredentialParameters::create(PublicKeyCredentialDescriptor::CREDENTIAL_TYPE_PUBLIC_KEY, Algorithms::COSE_ALGORITHM_ES256),
                PublicKeyCredentialParameters::create(PublicKeyCredentialDescriptor::CREDENTIAL_TYPE_PUBLIC_KEY, Algorithms::COSE_ALGORITHM_RS256),
            ],
            authenticatorSelection: AuthenticatorSelectionCriteria::create(
                userVerification: AuthenticatorSelectionCriteria::USER_VERIFICATION_REQUIREMENT_REQUIRED,
                residentKey: AuthenticatorSelectionCriteria::RESIDENT_KEY_REQUIREMENT_REQUIRED,
            ),
            attestation: PublicKeyCredentialCreationOptions::ATTESTATION_CONVEYANCE_PREFERENCE_NONE,
            excludeCredentials: $this->passkeys($user)->whereNotNull('verified_at')->get()->map($this->descriptor(...))->all(),
            timeout: Passkeys::timeout(),
        ));
    }

    public function register(User $user, string $credentialJson, string $optionsJson): SecurityMethod
    {
        $options = $this->decode($optionsJson, PublicKeyCredentialCreationOptions::class);
        $credential = $this->decode($credentialJson, PublicKeyCredential::class);
        $rpId = Passkeys::relyingPartyId();

        if (! $credential->response instanceof AuthenticatorAttestationResponse
            || $options->rp->id !== $rpId
            || ! hash_equals($this->userHandle($user), $options->user->id)
            || $options->authenticatorSelection?->userVerification !== AuthenticatorSelectionCriteria::USER_VERIFICATION_REQUIREMENT_REQUIRED) {
            throw $this->invalidProof();
        }

        try {
            $record = WebAuthn::attestationValidator()->check(
                authenticatorAttestationResponse: $credential->response,
                publicKeyCredentialCreationOptions: $options,
                host: $rpId,
            );
        } catch (WebauthnException) {
            throw $this->invalidProof();
        }

        if (! hash_equals($credential->rawId, $record->publicKeyCredentialId)) {
            throw $this->invalidProof();
        }

        $method = $user->securityMethods()->make([
            'credential_id' => $record->publicKeyCredentialId,
            'public_key' => $record->credentialPublicKey,
            'sign_count' => $record->counter,
        ]);
        $method->type = SecurityMethod::TYPE_PASSKEY;
        $method->credential_record = $this->encodeRecord($record);

        try {
            $method->save();
        } catch (UniqueConstraintViolationException) {
            throw $this->invalidProof();
        }

        return $method;
    }

    public function assertionOptions(User $user, ?SecurityMethod $enrollment = null): string
    {
        $methods = $this->passkeys($user);
        if ($enrollment === null) {
            $methods->whereNotNull('verified_at');
        } else {
            $methods->whereKey($enrollment->getKey())->whereNull('verified_at');
        }

        $descriptors = $methods->get()->map($this->descriptor(...))->all();

        if ($descriptors === []) {
            throw $this->invalidProof();
        }

        return $this->encodeOptions(PublicKeyCredentialRequestOptions::create(
            challenge: random_bytes(32),
            rpId: Passkeys::relyingPartyId(),
            allowCredentials: $descriptors,
            userVerification: PublicKeyCredentialRequestOptions::USER_VERIFICATION_REQUIREMENT_REQUIRED,
            timeout: Passkeys::timeout(),
        ));
    }

    public function verify(User $user, string $credentialJson, string $optionsJson): SecurityMethod
    {
        $options = $this->decode($optionsJson, PublicKeyCredentialRequestOptions::class);
        $credential = $this->decode($credentialJson, PublicKeyCredential::class);
        $rpId = Passkeys::relyingPartyId();

        if (! $credential->response instanceof AuthenticatorAssertionResponse
            || $options->rpId !== $rpId
            || $options->userVerification !== PublicKeyCredentialRequestOptions::USER_VERIFICATION_REQUIREMENT_REQUIRED
            || ! collect($options->allowCredentials)->contains(
                fn (PublicKeyCredentialDescriptor $descriptor): bool => hash_equals($descriptor->id, $credential->rawId)
            )) {
            throw $this->invalidProof();
        }

        return DB::transaction(function () use ($user, $credential, $options, $rpId): SecurityMethod {
            $method = $this->passkeys($user)
                ->where('credential_digest', SecurityMethod::digestForCredentialId($credential->rawId))
                ->lockForUpdate()
                ->first();

            if ($method === null) {
                throw $this->invalidProof();
            }

            $record = WebAuthn::fromJson(
                json_encode($method->credential_record, JSON_THROW_ON_ERROR),
                CredentialRecord::class
            );

            if (! $record instanceof CredentialRecord || ! hash_equals($record->publicKeyCredentialId, $credential->rawId)) {
                throw $this->invalidProof();
            }

            try {
                $record = WebAuthn::assertionValidator()->check(
                    credentialRecord: $record,
                    authenticatorAssertionResponse: $credential->response,
                    publicKeyCredentialRequestOptions: $options,
                    host: $rpId,
                    userHandle: $record->userHandle,
                );
            } catch (WebauthnException) {
                throw $this->invalidProof();
            }

            $method->credential_record = $this->encodeRecord($record);
            $method->sign_count = $record->counter;
            $method->verified_at ??= now();
            $method->save();

            return $method;
        });
    }

    private function passkeys(User $user): HasMany
    {
        return $user->securityMethods()
            ->where('type', SecurityMethod::TYPE_PASSKEY)
            ->whereNull('revoked_at')
            ->whereNotNull('credential_record');
    }

    private function descriptor(SecurityMethod $method): PublicKeyCredentialDescriptor
    {
        return PublicKeyCredentialDescriptor::create(
            PublicKeyCredentialDescriptor::CREDENTIAL_TYPE_PUBLIC_KEY,
            $method->credential_id,
        );
    }

    private function userHandle(User $user): string
    {
        $secret = Config::string('passkeys.user_handle_secret');

        if ($secret === '') {
            throw new RuntimeException('A stable passkey user handle secret is required.');
        }

        return hash_hmac('sha256', $user->getTable().'|'.$user->getKey(), $secret);
    }

    private function encodeOptions(PublicKeyCredentialOptions $options): string
    {
        return json_encode(WebAuthn::toBrowserArray($options), JSON_THROW_ON_ERROR);
    }

    /**
     * @return array<string, mixed>
     */
    private function encodeRecord(CredentialRecord $record): array
    {
        return json_decode(WebAuthn::toJson($record), true, flags: JSON_THROW_ON_ERROR);
    }

    /**
     * @template T of object
     *
     * @param  class-string<T>  $class
     * @return T
     */
    private function decode(string $json, string $class): object
    {
        try {
            $value = WebAuthn::fromJson($json, $class);
        } catch (Throwable) {
            throw $this->invalidProof();
        }

        if (! $value instanceof $class) {
            throw $this->invalidProof();
        }

        return $value;
    }

    private function invalidProof(): InvalidPasskeyException
    {
        return InvalidPasskeyException::make('The passkey could not be verified. Please try again.');
    }
}
