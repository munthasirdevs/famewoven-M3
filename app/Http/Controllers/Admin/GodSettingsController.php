<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\GodAuditEvent;
use App\Models\GodBackupSnapshot;
use App\Models\GodChangeRequest;
use App\Models\GodRestoreDryRun;
use App\Models\User;
use App\Models\WorkspacePrivacyProposal;
use App\Services\GodSettingsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\StreamedResponse;

class GodSettingsController extends Controller
{
    public function __construct(
        private readonly GodSettingsService $god
    ) {}

    public function reauthForm(Request $request): Response
    {
        Gate::authorize('manage-god-settings');

        return response()
            ->view('admin.god-settings.reauth')
            ->withHeaders(['Cache-Control' => 'private, no-store']);
    }

    public function reauthVerify(Request $request): JsonResponse|RedirectResponse
    {
        Gate::authorize('manage-god-settings');

        $validated = $request->validate([
            'password' => ['required', 'string'],
        ]);

        if (! $this->god->verifyPasswordReauth($request, $request->user(), $validated['password'])) {
            if ($request->expectsJson()) {
                return response()->json(['message' => 'Invalid password confirmation.'], 422);
            }

            return back()->withErrors(['password' => 'Invalid owner password.']);
        }

        if ($request->expectsJson()) {
            return response()->json(['status' => 'reauthenticated', 'ttl_seconds' => GodSettingsService::REAUTH_TTL_SECONDS]);
        }

        return redirect()->route('admin.god-settings.index')->with('success', 'Owner identity freshly verified (5-minute God Settings window active).');
    }

    public function index(Request $request): JsonResponse|RedirectResponse|Response
    {
        if ($gateResponse = $this->ensureOwnerAndReauth($request)) {
            return $gateResponse;
        }

        return response()
            ->view('admin.god-settings.index', $this->viewData())
            ->withHeaders(['Cache-Control' => 'private, no-store']);
    }

    public function propose(Request $request): JsonResponse|RedirectResponse
    {
        if ($gateResponse = $this->ensureOwnerAndReauth($request)) {
            return $gateResponse;
        }

        $validated = $request->validate([
            'category' => ['required', 'string', 'max:48'],
            'change_type' => ['required', 'string', 'max:64'],
            'reason' => ['required', 'string', 'max:255'],
            'payload' => ['nullable', 'array'],
            'new_secret' => ['nullable', 'string', 'max:512'],
            'sole_owner_confirmed' => ['nullable', 'boolean'],
        ]);

        $payload = $validated['payload'] ?? [];
        unset($payload['new_secret']);

        $proposal = $this->god->submitProposal(
            $request->user(),
            $validated['category'],
            $validated['change_type'],
            $payload,
            $validated['reason'],
            $validated['new_secret'] ?? null,
            (bool) ($validated['sole_owner_confirmed'] ?? false)
        );

        if ($request->expectsJson()) {
            return response()->json(['proposal' => $proposal], 201, ['Cache-Control' => 'private, no-store']);
        }

        $msg = match ($proposal->status) {
            'applied' => 'Sole-owner God Settings change verified and applied cleanly.',
            'pending_approval' => "Proposal {$proposal->proposal_id} queued for second designated owner approval.",
            default => "Proposal {$proposal->proposal_id} status: {$proposal->status}.",
        };

        return redirect()->route('admin.god-settings.index')->with('success', $msg);
    }

    public function approve(Request $request, string $proposalId): JsonResponse|RedirectResponse
    {
        if ($gateResponse = $this->ensureOwnerAndReauth($request)) {
            return $gateResponse;
        }

        $applyNow = $request->boolean('apply_now', true);
        $proposal = $this->god->approveProposal($request->user(), $proposalId, $applyNow);

        if ($request->expectsJson()) {
            $status = $proposal->status === 'failed_recoverable' ? 409 : 200;

            return response()->json(['proposal' => $proposal], $status, ['Cache-Control' => 'private, no-store']);
        }

        return redirect()->route('admin.god-settings.index')->with(
            $proposal->status === 'failed_recoverable' ? 'error' : 'success',
            $proposal->status === 'failed_recoverable'
                ? "Execution failed safely into recoverable state: {$proposal->failure_reason}"
                : "Proposal approved ({$proposal->status})."
        );
    }

    public function apply(Request $request, string $proposalId): JsonResponse|RedirectResponse
    {
        if ($gateResponse = $this->ensureOwnerAndReauth($request)) {
            return $gateResponse;
        }

        $proposal = $this->god->applyProposal($request->user(), $proposalId);

        if ($request->expectsJson()) {
            $status = in_array($proposal->status, ['failed_recoverable', 'invalidated_tamper'], true) ? 409 : 200;

            return response()->json(['proposal' => $proposal], $status, ['Cache-Control' => 'private, no-store']);
        }

        return redirect()->route('admin.god-settings.index')->with(
            $proposal->status === 'applied' ? 'success' : 'error',
            $proposal->status === 'applied'
                ? 'God Settings proposal applied and sealed in audit chain.'
                : "Execution blocked safely ({$proposal->status}): {$proposal->failure_reason}"
        );
    }

    public function createSnapshot(Request $request): JsonResponse|RedirectResponse
    {
        if ($gateResponse = $this->ensureOwnerAndReauth($request)) {
            return $gateResponse;
        }

        $snapshot = $this->god->createBackupSnapshot($request->user(), (string) $request->input('label', ''));

        if ($request->expectsJson()) {
            return response()->json(['snapshot' => $snapshot], 201, ['Cache-Control' => 'private, no-store']);
        }

        return redirect()->route('admin.god-settings.index', ['#backups-recovery'])
            ->with('success', "Backup snapshot {$snapshot->snapshot_id} captured with SHA-256 verification digest.");
    }

    public function restoreDryRun(Request $request, string $snapshotId): JsonResponse|RedirectResponse
    {
        if ($gateResponse = $this->ensureOwnerAndReauth($request)) {
            return $gateResponse;
        }

        $run = $this->god->runRestoreDryRun($request->user(), $snapshotId);

        if ($request->expectsJson()) {
            return response()->json(['dry_run' => $run], $run->passed ? 200 : 422, ['Cache-Control' => 'private, no-store']);
        }

        return redirect()->route('admin.god-settings.index', ['#backups-recovery'])
            ->with($run->passed ? 'success' : 'error', $run->report_summary);
    }

    public function exportAudit(Request $request): JsonResponse|RedirectResponse|StreamedResponse
    {
        if ($gateResponse = $this->ensureOwnerAndReauth($request)) {
            return $gateResponse;
        }

        $integrity = $this->god->verifyAuditChain();
        $events = GodAuditEvent::query()->orderBy('sequence_no')->get();

        if ($request->expectsJson()) {
            return response()->json([
                'integrity' => $integrity,
                'events' => $events,
            ], 200, ['Cache-Control' => 'private, no-store']);
        }

        return response()->streamDownload(static function () use ($events, $integrity): void {
            $out = fopen('php://output', 'wb');
            fputcsv($out, ['#chain_valid', $integrity['valid'] ? 'true' : 'false', 'broken_at', (string) ($integrity['broken_at_sequence'] ?? '')]);
            fputcsv($out, ['sequence_no', 'event_uuid', 'event_type', 'category', 'actor_user_id', 'approver_user_id', 'proposal_id', 'summary', 'prev_hash', 'entry_hash', 'created_at']);
            foreach ($events as $e) {
                fputcsv($out, [
                    $e->sequence_no,
                    $e->event_uuid,
                    $e->event_type,
                    $e->category,
                    $e->actor_user_id,
                    $e->approver_user_id,
                    $e->proposal_id,
                    $e->summary,
                    $e->prev_hash,
                    $e->entry_hash,
                    $e->created_at,
                ]);
            }
            fclose($out);
        }, 'god-audit-chain.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    private function ensureOwnerAndReauth(Request $request): JsonResponse|RedirectResponse|null
    {
        Gate::authorize('manage-god-settings');

        if (! $this->god->hasFreshReauth($request, $request->user())) {
            if ($request->expectsJson()) {
                return response()->json([
                    'requires_reauth' => true,
                    'message' => 'Fresh password re-authentication (within 5 minutes) required.',
                    'reauth_url' => route('admin.god-settings.reauth'),
                ], 423, ['Cache-Control' => 'private, no-store']);
            }

            return redirect()->route('admin.god-settings.reauth');
        }

        return null;
    }

    private function viewData(): array
    {
        $ownersCount = User::designatedOwnersCount();

        return [
            'categories' => GodSettingsService::CATEGORIES,
            'policies' => $this->god->policyValues(),
            'secrets' => $this->god->secrets(),
            'proposals' => GodChangeRequest::query()->with(['proposer', 'approver'])->latest('id')->limit(25)->get(),
            'privacyProposals' => WorkspacePrivacyProposal::query()->where('status', 'pending_god_approval')->latest('id')->get(),
            'snapshots' => GodBackupSnapshot::query()->latest('id')->limit(15)->get(),
            'dryRuns' => GodRestoreDryRun::query()->with('snapshot')->latest('id')->limit(15)->get(),
            'auditEvents' => GodAuditEvent::query()->with(['actor', 'approver'])->orderByDesc('sequence_no')->limit(40)->get(),
            'auditIntegrity' => $this->god->verifyAuditChain(),
            'ownersCount' => $ownersCount,
            'owners' => User::query()->where('is_designated_owner', true)->orderBy('id')->get(),
            'superAdminCandidates' => User::query()
                ->where('status', 'active')
                ->whereHas('memberships', fn ($query) => $query
                    ->inDefaultWorkspace()
                    ->where('role', User::ROLE_SUPER_ADMIN))
                ->where('is_designated_owner', false)
                ->orderBy('name')
                ->get(),
        ];
    }
}
