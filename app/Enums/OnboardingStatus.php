<?php

namespace App\Enums;

enum OnboardingStatus: string
{
    case PendingVerification = 'pending_verification';
    case PendingApproval = 'pending_approval';
    case Accepted = 'accepted';
    case Denied = 'denied';
    case Revoked = 'revoked';
}
