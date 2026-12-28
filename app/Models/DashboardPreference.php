<?php

namespace App\Models;

use App\Support\DashboardDateRange;
use App\Support\DashboardWidgets;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Log;

class DashboardPreference extends Model
{
    protected $primaryKey = 'user_id';

    public $incrementing = false;

    public $timestamps = false;

    protected $fillable = ['user_id'];

    protected function casts(): array
    {
        return ['card_order' => 'array'];
    }

    public static function installedFor(User $user): bool
    {
        return $user->getConnection()->getSchemaBuilder()->hasTable('dashboard_preferences');
    }

    public static function forUser(User $user): Builder
    {
        return static::on($user->getConnectionName())->whereKey($user->getKey());
    }

    public function dateParameters(): array
    {
        return [
            'dashboard_date_range' => $this->date_preset,
            'dashboard_from' => $this->date_from,
            'dashboard_to' => $this->date_to,
        ];
    }

    public function saveFilter(?DashboardDateRange $range): void
    {
        $parameters = $range?->selectionParameters() ?? [];
        $this->date_preset = $parameters['dashboard_date_range'] ?? null;
        $this->date_from = $parameters['dashboard_from'] ?? null;
        $this->date_to = $parameters['dashboard_to'] ?? null;

        $this->save();
    }

    public function move(string $key, string $direction, array $permitted): void
    {
        $order = DashboardWidgets::ordered($this->card_order, $permitted);
        $index = array_search($key, $order, true);
        $next = $index + ($direction === 'up' ? -1 : 1);
        if (isset($order[$next])) {
            [$order[$index], $order[$next]] = [$order[$next], $order[$index]];
            $this->card_order = $order;
            $this->save();
        }
    }

    public static function pruneFor(User $user): void
    {
        try {
            $user->getConnection()->transaction(function () use ($user): void {
                if (! self::installedFor($user)) {
                    return;
                }

                $preference = self::forUser($user)->first();
                if ($preference === null || $preference->card_order === null) {
                    return;
                }

                $permitted = DashboardWidgets::permitted(DashboardWidgets::mode($user->staffRole(), $user));
                $preference->card_order = DashboardWidgets::allowedOrder($preference->card_order, $permitted) ?: null;
                $preference->save();
            });
        } catch (QueryException $error) {
            self::reportUnavailable($error);
        }
    }

    public static function reportUnavailable(QueryException $error): void
    {
        Log::warning('Dashboard data source unavailable.', [
            'source' => 'dashboard-preferences',
            'failure_type' => $error::class,
        ]);
    }
}
