<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\WorkspacePrivacyProposal;
use App\Models\WorkspaceSettingRevision;
use App\Services\GeneralSettingsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

class GeneralSettingsController extends Controller
{
    public function __construct(
        private readonly GeneralSettingsService $settings
    ) {}

    public function index(): Response
    {
        Gate::authorize('manage-general-settings');

        return response()
            ->view('admin.settings.index', $this->viewData())
            ->withHeaders(['Cache-Control' => 'private, no-store']);
    }

    public function update(Request $request): JsonResponse|RedirectResponse|Response
    {
        Gate::authorize('manage-general-settings');

        $submittedValues = $request->input('settings', []);
        if (! is_array($submittedValues)) {
            $submittedValues = [];
        }

        $expectedVersions = $request->input('expected_versions', []);
        if (! is_array($expectedVersions)) {
            $expectedVersions = [];
        }

        $statusReplacementMap = $request->input('status_replacement_map', []);
        if (! is_array($statusReplacementMap)) {
            $statusReplacementMap = [];
        }

        $reason = (string) $request->input('reason', '');
        $confirmHighImpact = $request->boolean('confirm_high_impact');

        $result = $this->settings->applyUpdate(
            $request->user(),
            $submittedValues,
            $expectedVersions,
            $statusReplacementMap,
            $reason,
            $confirmHighImpact
        );

        if ($result['status'] === 'conflict') {
            if ($request->expectsJson()) {
                return response()->json($result, 409, ['Cache-Control' => 'private, no-store']);
            }

            return response()
                ->view('admin.settings.index', array_merge($this->viewData(), [
                    'conflicts' => $result['conflicts'],
                    'preservedEdits' => $result['preserved_edits'],
                    'pendingInputs' => $submittedValues,
                    'pendingExpectedVersions' => $expectedVersions,
                    'pendingStatusReplacementMap' => $statusReplacementMap,
                    'pendingReason' => $reason,
                ]), 409)
                ->withHeaders(['Cache-Control' => 'private, no-store']);
        }

        if ($result['status'] === 'preview_required') {
            if ($request->expectsJson()) {
                return response()->json($result, 200, ['Cache-Control' => 'private, no-store']);
            }

            return response()
                ->view('admin.settings.index', array_merge($this->viewData(), [
                    'highImpactPreview' => $result['high_impact_preview'],
                    'remappedTasksCount' => $result['remapped_tasks'],
                    'pendingInputs' => $submittedValues,
                    'pendingExpectedVersions' => $expectedVersions,
                    'pendingStatusReplacementMap' => $statusReplacementMap,
                    'pendingReason' => $reason,
                ]), 200)
                ->withHeaders(['Cache-Control' => 'private, no-store']);
        }

        if ($request->expectsJson()) {
            return response()->json($result, 200, ['Cache-Control' => 'private, no-store']);
        }

        $message = $result['status'] === 'no_changes'
            ? 'No settings changed.'
            : 'Saved General Settings ('.count($result['updated_keys']).' key(s) updated'
                .($result['remapped_tasks'] > 0 ? ", {$result['remapped_tasks']} active task(s) remapped" : '').').';

        return redirect()
            ->route('admin.settings.index')
            ->with('success', $message);
    }

    public function previewFormatting(Request $request): JsonResponse
    {
        Gate::authorize('manage-general-settings');

        $overrides = $request->only([
            'workspace_timezone',
            'date_format',
            'number_thousands_separator',
            'number_decimal_separator',
        ]);

        return response()->json(
            $this->settings->formattingPreview(array_filter($overrides, static fn ($v) => is_string($v) && $v !== '')),
            200,
            ['Cache-Control' => 'private, no-store']
        );
    }

    public function rollback(Request $request, string $revisionId): JsonResponse|RedirectResponse
    {
        Gate::authorize('manage-general-settings');

        $revision = $this->settings->rollbackRevision(
            $request->user(),
            $revisionId,
            (string) $request->input('reason', '')
        );

        if ($request->expectsJson()) {
            return response()->json(['status' => 'rolled_back', 'revision' => $revision], 200);
        }

        return redirect()
            ->route('admin.settings.index')
            ->with('success', "Rolled back {$revision->setting_key} to revision v{$revision->version}.");
    }

    public function proposePrivacyRetention(Request $request): JsonResponse|RedirectResponse
    {
        Gate::authorize('manage-general-settings');

        $validated = $request->validate([
            'data_category' => ['required', 'string', 'max:64'],
            'proposed_days' => ['required', 'integer', 'min:1', 'max:3650'],
            'reason' => ['required', 'string', 'max:255'],
        ]);

        $outcome = $this->settings->proposeRetentionChange(
            $request->user(),
            $validated['data_category'],
            (int) $validated['proposed_days'],
            $validated['reason']
        );

        if ($request->expectsJson()) {
            return response()->json($outcome, 200);
        }

        $message = $outcome['queued_for_god']
            ? "Shortened retention proposal queued for God Settings approval ({$outcome['affected_records_preview']} record(s) previewed; {$outcome['holds_preserved']} active hold(s) preserved)."
            : 'Privacy retention window extended.';

        return redirect()
            ->route('admin.settings.index', ['#privacy-register'])
            ->with('success', $message);
    }

    public function disconnectConnection(Request $request, int $connection): JsonResponse|RedirectResponse
    {
        Gate::authorize('manage-general-settings');

        $disconnected = $this->settings->disconnectConnection($request->user(), $connection);

        if ($request->expectsJson()) {
            return response()->json(['status' => 'disconnected', 'connection' => $disconnected], 200);
        }

        $notice = $disconnected->pending_sync_count > 0
            ? "{$disconnected->name} disconnected. {$disconnected->pending_sync_count} pending sync item(s) paused safely."
            : "{$disconnected->name} disconnected and credentials revoked.";

        return redirect()
            ->route('admin.settings.index', ['#connected-services'])
            ->with('success', $notice);
    }

    private function viewData(): array
    {
        $wsId = $this->settings->workspaceId();

        return [
            'sections' => GeneralSettingsService::SECTIONS,
            'catalog' => GeneralSettingsService::CATALOG,
            'snapshot' => $this->settings->snapshot($wsId),
            'formattingPreview' => $this->settings->formattingPreview(),
            'privacyRegister' => $this->settings->privacyRegister($wsId),
            'privacyProposals' => WorkspacePrivacyProposal::query()
                ->where('workspace_id', $wsId)
                ->latest('id')
                ->limit(15)
                ->get(),
            'connections' => $this->settings->connections($wsId),
            'revisions' => WorkspaceSettingRevision::query()
                ->with('actor')
                ->where('workspace_id', $wsId)
                ->latest('id')
                ->limit(30)
                ->get(),
            'routineNotificationNow' => $this->settings->shouldDeliverNotificationNow('routine'),
            'criticalNotificationNow' => $this->settings->shouldDeliverNotificationNow('critical'),
            'conflicts' => [],
            'preservedEdits' => [],
            'highImpactPreview' => [],
            'remappedTasksCount' => 0,
            'pendingInputs' => [],
            'pendingExpectedVersions' => [],
            'pendingStatusReplacementMap' => [],
            'pendingReason' => '',
        ];
    }
}
