<?php

return [
    'staff_hours' => max(1, min(168, (int) env('STAFF_INVITATION_HOURS', 168))),
    'external_hours' => max(1, min(48, (int) env('EXTERNAL_SIGNUP_HOURS', 24))),
];
