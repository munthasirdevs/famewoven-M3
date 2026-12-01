<?php

namespace App\Http\Controllers\Admin;

use App\Enums\AccountStatus;
use App\Http\Controllers\Controller;
use App\Models\CreatorApplication;
use App\Models\DashboardPreference;
use App\Models\NewsletterSubscription;
use App\Models\OnboardingRequest;
use App\Models\StrategyCall;
use App\Models\User;
use App\Models\VisitorTraffic;
use App\Models\Workspace;
use App\Support\DashboardDateRange;
use App\Support\DashboardWidgets;
use Closure;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class DashboardController extends Controller
{
    public function index(Request $request): View
    {
        $mode = $this->dashboardMode($request);
        [$preference, $dashboardPreferenceState] = $this->preferencesFor($request->user());
        $savedRange = null;
        if ($preference !== null) {
            try {
                $savedRange = DashboardDateRange::fromParameters($preference->dateParameters());
            } catch (ValidationException) {
                // A malformed saved range does not affect the dashboard's current data.
            }
        }

        $range = $request->query->has('dashboard_date_range') ? DashboardDateRange::fromRequest($request) : $savedRange;
        $data = $this->dashboardData($mode, $range, includeRecent: true);
        $cards = array_column($data['cards'], null, 'key');
        $order = DashboardWidgets::ordered($preference?->card_order, array_keys($cards));
        $data['cards'] = array_map(fn (string $key): array => $cards[$key], $order);

        return view('admin.dashboard', $data + [
            'dashboardPreferenceState' => $dashboardPreferenceState,
            'savedDashboardFilter' => $savedRange?->selectionParameters() ?? [],
            'dashboardPreferenceParameters' => $range?->selectionParameters() ?? ['dashboard_date_range' => ''],
        ]);
    }

    public function metrics(Request $request): JsonResponse
    {
        $data = $this->dashboardData($this->dashboardMode($request), DashboardDateRange::fromRequest($request), includeRecent: false);
        $cards = [];
        foreach ($data['cards'] as $card) {
            $cards[$card['key']] = [
                'value' => $card['value'],
                'checkedAt' => $card['checkedAt']?->toIso8601String(),
            ];
        }

        return response()->json([
            'dashboardMode' => $data['dashboardMode'],
            'userId' => (string) $request->user()->getAuthIdentifier(),
            'sessionVersion' => (string) $request->session()->get('portal_session.epoch'),
            'cards' => $cards,
            'trafficRecordedAt' => $data['trafficRecordedAt']?->toIso8601String(),
        ])->header('Cache-Control', 'no-store, private');
    }

    public function preferences(Request $request): RedirectResponse
    {
        $range = DashboardDateRange::fromRequest($request);
        $parameters = $range?->selectionParameters() ?? ['dashboard_date_range' => ''];
        $dashboardUrl = route('admin.dashboard', $parameters);
        try {
            $validated = Validator::make($request->isJson() ? $request->json()->all() : $request->post(), [
                'operation' => ['required', 'string', Rule::in(['move', 'save-filter', 'clear-filter'])],
                'key' => ['exclude_unless:operation,move', 'required', 'string'],
                'direction' => ['exclude_unless:operation,move', 'required', 'string', Rule::in(['up', 'down'])],
            ])->validate();
        } catch (ValidationException $error) {
            throw $error->redirectTo($dashboardUrl);
        }
        $operation = $validated['operation'];
        if ($operation === 'save-filter' && $range === null) {
            throw ValidationException::withMessages([
                'dashboard_date_range' => 'Apply a date range before saving it.',
            ])->redirectTo($dashboardUrl);
        }

        $user = $request->user();
        try {
            $saved = $user->getConnection()->transaction(function () use ($user, $validated, $operation, $range, $dashboardUrl): bool {
                $actor = $user->newModelQuery()->lockForUpdate()->find($user->getKey(), ['id', 'status', 'auth_epoch']);
                abort_unless($actor?->isActive() && $actor->auth_epoch === $user->auth_epoch, 403);

                $mode = DashboardWidgets::mode($actor->staffRole()) ?? abort(403);
                $permitted = DashboardWidgets::permitted($mode);
                if ($operation === 'move' && ! in_array($validated['key'], $permitted, true)) {
                    throw ValidationException::withMessages([
                        'key' => 'Select a widget on your dashboard.',
                    ])->redirectTo($dashboardUrl);
                }
                if (! DashboardPreference::installedFor($actor)) {
                    return false;
                }

                $preference = DashboardPreference::forUser($actor)->firstOrNew(['user_id' => $actor->getKey()]);
                if ($operation === 'move') {
                    $preference->move($validated['key'], $validated['direction'], $permitted);
                } elseif ($operation === 'save-filter' || $preference->exists) {
                    $preference->saveFilter($operation === 'save-filter' ? $range : null);
                }

                return true;
            }, attempts: 3);
        } catch (QueryException $error) {
            DashboardPreference::reportUnavailable($error);

            return redirect()->to($dashboardUrl)->with('error', 'Dashboard preferences are temporarily unavailable. Try again shortly.');
        }

        if (! $saved) {
            return redirect()->to($dashboardUrl)->with('error', 'Dashboard preferences need a workspace update.');
        }

        return redirect()->route('admin.dashboard', $operation === 'clear-filter' ? [] : $parameters)
            ->with('dashboardPreferenceFocus', $validated)
            ->with('success', match ($operation) {
                'move' => 'Dashboard widget order saved.',
                'save-filter' => 'Dashboard date filter saved.',
                'clear-filter' => 'Saved dashboard date filter cleared.',
            });
    }

    private function preferencesFor(User $user): array
    {
        try {
            if (! DashboardPreference::installedFor($user)) {
                return [null, 'setup'];
            }

            return [DashboardPreference::forUser($user)->first(), 'ready'];
        } catch (QueryException $error) {
            DashboardPreference::reportUnavailable($error);

            return [null, 'unavailable'];
        }
    }

    public function search(Request $request): Response|JsonResponse|RedirectResponse
    {
        $dashboardMode = $this->dashboardMode($request);
        $dashboardSearchReturnParameters = [];
        try {
            $dashboardDateRange = DashboardDateRange::fromRequest($request);
            $dashboardSearchReturnParameters = $dashboardDateRange?->destinationParameters()
                ?? ($request->query->has('dashboard_date_range') ? ['dashboard_date_range' => ''] : []);
            $validated = Validator::make([
                'dashboard_query' => $request->isJson() ? $request->json('dashboard_query') : $request->post('dashboard_query'),
            ], [
                'dashboard_query' => ['bail', 'required', 'string', 'min:2', 'max:100'],
            ], attributes: ['dashboard_query' => 'search term'])->validate();
        } catch (ValidationException $error) {
            if ($request->expectsJson()) {
                return response()->json(['message' => $error->getMessage(), 'errors' => $error->errors()], 422);
            }

            return redirect()->route('admin.dashboard', $dashboardSearchReturnParameters)
                ->withErrors($error->errors());
        }

        [$strategyCalls, $creators] = $this->submissionQueries($dashboardDateRange);
        $parameters = $dashboardDateRange?->destinationParameters() ?? [];
        if ($dashboardMode === 'editor') {
            $strategyCalls->where('status', 'pending');
            $creators->where('status', 'pending');
            $parameters['list_status'] = 'pending';
        }

        $literal = strtr($validated['dashboard_query'], ['!' => '!!', '%' => '!%', '_' => '!_']);
        $pattern = '%'.$literal.'%';
        $dashboardSearchResults = [
            $this->searchGroup('Strategy inquiries', $strategyCalls, 'admin.strategy-calls.show', ['company_name', 'name'], $pattern, $parameters),
            $this->searchGroup('Creator applications', $creators, 'admin.creators.show', ['name', 'handle'], $pattern, $parameters),
        ];

        if ($request->expectsJson()) {
            return response()->json(['groups' => $dashboardSearchResults]);
        }

        return response()->view('admin.dashboard-search', compact(
            'dashboardMode', 'dashboardDateRange', 'dashboardSearchReturnParameters', 'dashboardSearchResults',
        ))->header('Referrer-Policy', 'strict-origin');
    }

    private function searchGroup(string $label, Builder $query, string $route, array $columns, string $pattern, array $parameters): array
    {
        [$title, $context] = $columns;
        $data = $this->readSource($query->getModel()->getTable().'-search', function () use ($query, $title, $context, $pattern): array {
            $records = $query->where(function (Builder $matches) use ($title, $context, $pattern): void {
                $matches->whereRaw("{$title} LIKE ? ESCAPE '!'", [$pattern])
                    ->orWhereRaw("{$context} LIKE ? ESCAPE '!'", [$pattern]);
            })->latest()->orderByDesc('id')->limit(5)->get(['id', $title, $context]);

            return ['records' => $records];
        });

        return [
            'label' => $label,
            'records' => ($data['records'] ?? collect())->map(fn ($record): array => [
                'title' => Str::limit($record->{$title}, 100),
                'context' => Str::limit($record->{$context}, 100),
                'href' => route($route, [$record, ...$parameters]),
            ])->all(),
            'available' => isset($data['records']),
        ];
    }

    private function dashboardMode(Request $request): string
    {
        return DashboardWidgets::mode($request->user()?->staffRole()) ?? abort(403);
    }

    private function submissionQueries(?DashboardDateRange $range): array
    {
        $strategyCalls = StrategyCall::query();
        $creators = CreatorApplication::query();
        $range?->apply($strategyCalls);
        $range?->apply($creators);

        return [$strategyCalls, $creators];
    }

    private function dashboardData(string $dashboardMode, ?DashboardDateRange $dashboardDateRange, bool $includeRecent): array
    {
        $dates = $dashboardDateRange?->destinationParameters() ?? [];
        [$strategyCalls, $creators] = $this->submissionQueries($dashboardDateRange);
        $pendingCalls = (clone $strategyCalls)->where('status', 'pending');
        $pendingCreators = (clone $creators)->where('status', 'pending');
        $pending = ['status' => 'pending', ...$dates];

        $viewer = $dashboardMode === 'viewer';
        $editor = $dashboardMode === 'editor';
        $strategyData = $this->readSource('strategy-calls', fn () => [
            'value' => ($viewer ? $strategyCalls : $pendingCalls)->count(),
            'recent' => $includeRecent
                ? ($editor ? $pendingCalls : $strategyCalls)->latest()->orderByDesc('id')->limit(5)
                    ->get(['id', 'name', 'company_name', 'status', 'created_at'])
                : null,
        ]);
        $creatorData = $this->readSource('creator-applications', fn () => [
            'value' => ($viewer ? $creators : $pendingCreators)->count(),
            'recent' => $includeRecent
                ? ($editor ? $pendingCreators : $creators)->latest()->orderByDesc('id')->limit(5)
                    ->get(['id', 'name', 'handle', 'status', 'created_at'])
                : null,
        ]);

        $cards = $viewer
            ? [
                $this->card(
                    'strategy-total',
                    'Strategy calls',
                    $dashboardDateRange ? 'Strategy calls submitted during the selected dates, including closed calls.' : 'All saved strategy calls, including closed calls.',
                    $strategyData,
                    'admin.strategy-calls.index',
                    $dates,
                ),
                $this->card(
                    'creator-total',
                    'Creator applications',
                    $dashboardDateRange ? 'Creator applications submitted during the selected dates, including rejected applications.' : 'All saved creator applications, including rejected applications.',
                    $creatorData,
                    'admin.creators.index',
                    $dates,
                ),
                $this->card(
                    'subscriber-active',
                    'Active subscribers',
                    $dashboardDateRange ? 'Email addresses saved during the selected dates and currently marked Subscribed.' : 'Saved email addresses marked Subscribed, across all saved dates.',
                    $this->readSource('newsletter-subscribers', function () use ($dashboardDateRange): array {
                        $subscribers = NewsletterSubscription::subscribed();
                        $dashboardDateRange?->apply($subscribers);

                        return ['value' => $subscribers->count()];
                    }),
                    'admin.subscribers.index',
                    ['status' => NewsletterSubscription::STATUS_SUBSCRIBED, ...$dates],
                ),
            ]
            : [
                $this->card(
                    'strategy-review',
                    'Strategy calls awaiting review',
                    $dashboardDateRange ? 'Strategy calls submitted during the selected dates and currently marked Pending.' : 'Strategy calls marked Pending, across all saved dates.',
                    $strategyData,
                    'admin.strategy-calls.index',
                    $pending,
                ),
                $this->card(
                    'creator-review',
                    'Creator applications awaiting review',
                    $dashboardDateRange ? 'Creator applications submitted during the selected dates and currently marked Pending.' : 'Creator applications marked Pending, across all saved dates.',
                    $creatorData,
                    'admin.creators.index',
                    $pending,
                ),
            ];

        if ($dashboardMode === 'administrator') {
            array_unshift($cards, $this->card(
                'access-requests',
                'Access requests awaiting review',
                $dashboardDateRange ? 'Access requests verified during the selected dates and still awaiting approval in the default workspace.' : 'Verified access requests awaiting approval in the default workspace, across all saved dates.',
                $this->readSource('access-requests', function () use ($dashboardDateRange): array {
                    $waiting = OnboardingRequest::query()->awaitingReview(Workspace::defaultId());
                    $dashboardDateRange?->apply($waiting, 'verified_at');

                    return ['value' => $waiting->count()];
                }),
                'admin.onboarding.index',
                $dates,
            ));

            $cards[] = $this->card(
                'active-staff',
                'Active staff',
                'People with an active account and at least one staff role in the default workspace. Each person counts once. This is a current snapshot regardless of the selected dates.',
                $this->readSource('staff', fn () => [
                    'value' => User::staff()->where('status', AccountStatus::Active->value)->count(),
                ]),
                'admin.users.index',
                ['status' => AccountStatus::Active->value, ...$dates],
            );
        }

        $trafficRecordedAt = null;
        if (! $editor) {
            $timezone = $dashboardDateRange?->start->timezoneName ?? today()->timezoneName;
            $trafficData = $this->readSource('traffic', function () use ($dashboardDateRange, $timezone): array {
                $query = VisitorTraffic::query()->humans();
                $traffic = ($dashboardDateRange?->apply($query) ?? $query->period('today'))->toBase()
                    ->selectRaw('COUNT(*) AS request_count, MAX(created_at) AS recorded_at')->first();

                return [
                    'value' => (int) $traffic->request_count,
                    'recordedAt' => $traffic->recorded_at === null ? null : Date::parse($traffic->recorded_at, $timezone),
                ];
            });

            $when = $dashboardDateRange ? 'during the selected dates' : 'today';
            $cards[] = $this->card(
                'traffic-today',
                'Recorded non-bot requests',
                "Requests recorded {$when} in the application time zone ({$timezone}). Each request counts separately. Requests classified as bots are excluded.",
                $trafficData,
                'admin.traffic.visitors',
                ['bot_filter' => 'humans', ...($dashboardDateRange ? $dates : ['period' => 'today'])],
            );
            $trafficRecordedAt = $trafficData['recordedAt'] ?? null;
        }

        $recentStrategyCalls = $strategyData['recent'] ?? collect();
        $recentCreators = $creatorData['recent'] ?? collect();

        return compact(
            'dashboardMode',
            'dashboardDateRange',
            'cards',
            'recentStrategyCalls',
            'recentCreators',
            'trafficRecordedAt',
        );
    }

    private function readSource(string $source, Closure $query): array
    {
        try {
            return $query() + ['checkedAt' => Date::now()];
        } catch (QueryException $error) {
            Log::warning('Dashboard data source unavailable.', ['source' => $source, 'failure_type' => $error::class]);

            return ['value' => null, 'checkedAt' => null];
        }
    }

    private function card(string $key, string $label, string $definition, array $data, string $route, array $parameters = []): array
    {
        return compact('key', 'label', 'definition', 'route', 'parameters') + [
            'value' => $data['value'],
            'checkedAt' => $data['checkedAt'],
        ];
    }
}
