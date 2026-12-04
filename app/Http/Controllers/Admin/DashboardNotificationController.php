<?php

namespace App\Http\Controllers\Admin;

use App\Enums\AccountStatus;
use App\Http\Controllers\Controller;
use App\Models\OnboardingRequest;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpFoundation\Response;

class DashboardNotificationController extends Controller
{
    private const RECEIPT_TABLE = 'onboarding_request_reads';

    public function index(Request $request): View
    {
        $pendingCount = $unreadCount = null;
        $workNoticesCount = 0;
        $financeAlerts = null;

        try {
            if ($this->setupMissing()) {
                $notificationState = 'setup';
            } else {
                $reviewer = $request->user();
                $counts = $this->pendingQueue($reviewer)
                    ->leftJoin(self::RECEIPT_TABLE.' as receipts', function (JoinClause $join) use ($reviewer): void {
                        $join->on('receipts.onboarding_request_id', '=', 'onboarding_requests.id')
                            ->on('receipts.review_generation', '=', 'onboarding_requests.review_generation')
                            ->where('receipts.user_id', $reviewer->getKey());
                    })
                    ->toBase()
                    ->selectRaw('COUNT(*) AS pending_count, COUNT(receipts.onboarding_request_id) AS read_count')
                    ->first();

                $notificationState = 'ready';
                $pendingCount = (int) $counts->pending_count;
                $unreadCount = $pendingCount - (int) $counts->read_count;

                if ($reviewer instanceof User && Gate::forUser($reviewer)->allows('view-work') && Schema::hasTable('work_task_notices')) {
                    $workNoticesCount = (int) DB::table('work_task_notices')
                        ->where('workspace_id', Workspace::defaultId())
                        ->where('recipient_user_id', $reviewer->getKey())
                        ->count();
                }

                // Finance alerts queried ONLY when user currently holds finance permission
                if ($reviewer instanceof User && Gate::forUser($reviewer)->allows('view-staff-invoices') && Schema::hasTable('invoices')) {
                    $today = now()->toDateString();
                    $wsId = Workspace::defaultId();
                    $financeAlerts = [
                        'overdue_count' => (int) DB::table('invoices')
                            ->where('workspace_id', $wsId)
                            ->whereIn('status', ['issued', 'partially_paid'])
                            ->whereNull('written_off_at')
                            ->where('due_date', '<', $today)
                            ->count(),
                        'failed_pdf_count' => Schema::hasColumn('invoices', 'pdf_status')
                            ? (int) DB::table('invoices')->where('workspace_id', $wsId)->where('pdf_status', 'failed')->count()
                            : 0,
                    ];
                }
            }
        } catch (QueryException $error) {
            $this->reportUnavailable($error);
            $notificationState = 'unavailable';
        }

        return view('admin.notifications.index', compact(
            'notificationState',
            'pendingCount',
            'unreadCount',
            'workNoticesCount',
            'financeAlerts'
        ));
    }

    public function read(Request $request): Response
    {
        $redirect = redirect()->route('admin.notifications.index');
        try {
            if ($this->setupMissing()) {
                return $request->expectsJson() ? response()->noContent(503) : $redirect;
            }

            $reviewer = $request->user();
            $eligibleRequests = $this->pendingQueue($reviewer)
                ->toBase()
                ->selectRaw('?, onboarding_requests.id, onboarding_requests.review_generation, ?', [$reviewer->getKey(), now()]);
            $marked = DB::table(self::RECEIPT_TABLE)->insertOrIgnoreUsing(
                ['user_id', 'onboarding_request_id', 'review_generation', 'read_at'],
                $eligibleRequests,
            );
        } catch (QueryException $error) {
            $this->reportUnavailable($error);

            if ($request->expectsJson()) {
                return response()->noContent(503);
            }

            return $redirect->with('error', 'Notifications are temporarily unavailable. Try again shortly.');
        }

        if ($request->expectsJson()) {
            return response()->noContent();
        }

        return $redirect->with('success', $marked > 0
            ? 'Access request notifications marked as read.'
            : 'Your access request notifications are up to date.');
    }

    private function pendingQueue(User $reviewer): Builder
    {
        $workspaceId = Workspace::defaultId();
        $authorizedReviewer = User::query()->whereKey($reviewer->getKey())
            ->where('status', AccountStatus::Active->value)
            ->where('auth_epoch', $reviewer->auth_epoch)
            ->whereHas('memberships', fn (Builder $membership) => $membership
                ->where('workspace_id', $workspaceId)
                ->whereIn('role', [User::ROLE_SUPER_ADMIN, User::ROLE_ADMIN]))
            ->selectRaw('1');

        return OnboardingRequest::query()->awaitingReview($workspaceId)->whereExists($authorizedReviewer);
    }

    private function setupMissing(): bool
    {
        return Schema::hasTable('onboarding_requests')
            && (! Schema::hasTable(self::RECEIPT_TABLE) || ! Schema::hasColumn('onboarding_requests', 'review_generation'));
    }

    private function reportUnavailable(QueryException $error): void
    {
        Log::warning('Dashboard data source unavailable.', [
            'source' => 'onboarding-notifications',
            'failure_type' => $error::class,
        ]);
    }
}
