<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use UnexpectedValueException;

class SecurityMethod extends Model
{
    public const TYPE_PASSKEY = 'passkey';

    protected $fillable = ['user_id', 'credential_id', 'public_key', 'sign_count'];

    protected $hidden = ['credential_digest', 'credential_id', 'public_key', 'sign_count', 'credential_record'];

    protected function casts(): array
    {
        return [
            'sign_count' => 'integer',
            'credential_record' => 'array',
            'verified_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }

    public static function digestForCredentialId(string $credentialId): string
    {
        return hash('sha256', $credentialId);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Persist binary WebAuthn credential IDs in a portable text column.
     */
    protected function credentialId(): Attribute
    {
        return Attribute::make(
            get: fn (string $stored) => self::decode($stored),
            set: fn (string $value) => [
                'credential_id' => base64_encode($value),
                'credential_digest' => self::digestForCredentialId($value),
            ],
        );
    }

    /**
     * Persist the verifier's binary public key using the same portable encoding.
     */
    protected function publicKey(): Attribute
    {
        return Attribute::make(
            get: fn (string $stored) => self::decode($stored),
            set: fn (string $value) => base64_encode($value),
        );
    }

    private static function decode(string $stored): string
    {
        $decoded = base64_decode($stored, true);

        if ($decoded === false) {
            throw new UnexpectedValueException('Invalid security method encoding.');
        }

        return $decoded;
    }
}
