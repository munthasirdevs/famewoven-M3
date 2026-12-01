<?php

namespace App\Exceptions;

use RuntimeException;

class LoginRestricted extends RuntimeException
{
    public function __construct(public readonly int $retryAfter)
    {
        parent::__construct('The password attempt is temporarily restricted.');
    }
}
