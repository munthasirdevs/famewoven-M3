<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class DashboardDateRange
{
    public const PRESETS = [
        'today' => 'Today',
        'last_7_days' => 'Last 7 days',
        'this_month' => 'This month',
        'custom' => 'Custom',
    ];

    private function __construct(
        public readonly string $preset,
        public readonly CarbonImmutable $start,
        public readonly CarbonImmutable $endExclusive,
    ) {}

    public static function fromRequest(Request $request): ?self
    {
        return self::fromParameters($request->query());
    }

    public static function fromParameters(array $parameters): ?self
    {
        $validator = Validator::make($parameters, [
            'dashboard_date_range' => ['nullable', 'string', Rule::in(array_keys(self::PRESETS))],
            'dashboard_from' => ['exclude_unless:dashboard_date_range,custom', 'required', 'date_format:Y-m-d'],
            'dashboard_to' => ['exclude_unless:dashboard_date_range,custom', 'required', 'date_format:Y-m-d', 'after_or_equal:dashboard_from'],
        ]);
        if ($validator->fails()) {
            throw (new ValidationException($validator))->redirectTo(route('admin.dashboard'));
        }

        $validated = $validator->validated();
        $preset = $validated['dashboard_date_range'] ?? '';
        if ($preset === '') {
            return null;
        }

        $today = Date::today(config('app.timezone'))->toImmutable();
        [$start, $endExclusive] = match ($preset) {
            'today' => [$today, $today->addDay()->startOfDay()],
            'last_7_days' => [$today->subDays(6)->startOfDay(), $today->addDay()->startOfDay()],
            'this_month' => [$today->startOfMonth(), $today->startOfMonth()->addMonth()->startOfDay()],
            'custom' => [
                CarbonImmutable::parse($validated['dashboard_from'], $today->getTimezone())->startOfDay(),
                CarbonImmutable::parse($validated['dashboard_to'], $today->getTimezone())->addDay()->startOfDay(),
            ],
        };

        return new self($preset, $start, $endExclusive);
    }

    public function lastDay(): CarbonImmutable
    {
        return $this->endExclusive->subDay()->startOfDay();
    }

    public function apply(Builder $query, string $column = 'created_at'): Builder
    {
        $column = $query->qualifyColumn($column);

        return $query->where($column, '>=', $this->start)
            ->where($column, '<', $this->endExclusive);
    }

    public function selectionParameters(): array
    {
        return $this->preset === 'custom'
            ? $this->destinationParameters()
            : ['dashboard_date_range' => $this->preset];
    }

    public function destinationParameters(): array
    {
        return [
            'dashboard_date_range' => 'custom',
            'dashboard_from' => $this->start->toDateString(),
            'dashboard_to' => $this->lastDay()->toDateString(),
        ];
    }
}
