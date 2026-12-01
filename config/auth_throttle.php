<?php

$bounded = static fn (string $name, int $default, int $minimum, int $maximum): int =>
    max($minimum, min($maximum, (int) env($name, $default)));

return [
    'password_failure_window' => $bounded('AUTH_PASSWORD_FAILURE_WINDOW', 900, 900, 1800),
    'password_short_delay' => $bounded('AUTH_PASSWORD_SHORT_DELAY', 1, 1, 5),
    'password_origin_limit' => $bounded('AUTH_PASSWORD_ORIGIN_LIMIT', 30, 10, 30),
    'password_account_limit' => $bounded('AUTH_PASSWORD_ACCOUNT_LIMIT', 20, 10, 20),
    'recovery_spacing' => $bounded('AUTH_RECOVERY_SPACING', 60, 60, 300),
    'recovery_account_limit' => $bounded('AUTH_RECOVERY_ACCOUNT_LIMIT', 3, 1, 3),
    'recovery_source_limit' => $bounded('AUTH_RECOVERY_SOURCE_LIMIT', 10, 3, 10),
];
