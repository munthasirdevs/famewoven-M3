<?php

namespace App\Enums;

enum AccountStatus: string
{
    case Invited = 'invited';
    case AwaitingVerification = 'awaiting_verification';
    case Active = 'active';
    case Suspended = 'suspended';
    case Closed = 'closed';

    public function label(): string
    {
        return match ($this) {
            self::Invited => 'Invited',
            self::AwaitingVerification => 'Awaiting verification',
            self::Active => 'Active',
            self::Suspended => 'Suspended',
            self::Closed => 'Closed',
        };
    }

    /** @return list<self> */
    public function staffOptions(): array
    {
        return match ($this) {
            self::Active, self::Suspended => [self::Active, self::Suspended],
            default => [$this],
        };
    }
}
