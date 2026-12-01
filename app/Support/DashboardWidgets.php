<?php

namespace App\Support;

use App\Models\User;

class DashboardWidgets
{
    public static function mode(?string $staffRole): ?string
    {
        return match ($staffRole) {
            User::ROLE_SUPER_ADMIN, User::ROLE_ADMIN => 'administrator',
            User::ROLE_EDITOR => 'editor',
            User::ROLE_VIEWER => 'viewer',
            default => null,
        };
    }

    public static function permitted(?string $mode): array
    {
        return match ($mode) {
            'administrator' => ['access-requests', 'strategy-review', 'creator-review', 'active-staff', 'traffic-today'],
            'editor' => ['strategy-review', 'creator-review'],
            'viewer' => ['strategy-total', 'creator-total', 'subscriber-active', 'traffic-today'],
            default => [],
        };
    }

    public static function allowedOrder(mixed $order, array $permitted): array
    {
        if (! is_array($order)) {
            return [];
        }

        return array_values(array_unique(array_filter(
            $order,
            static fn ($key): bool => is_string($key) && in_array($key, $permitted, true),
        )));
    }

    public static function ordered(mixed $order, array $permitted): array
    {
        $order = self::allowedOrder($order, $permitted);

        return [...$order, ...array_values(array_diff($permitted, $order))];
    }
}
