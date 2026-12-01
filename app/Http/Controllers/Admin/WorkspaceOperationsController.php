<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Workspace;
use App\Services\OperationalMonitorService;
use App\Services\WorkspaceFileService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class WorkspaceOperationsController extends Controller
{
    public function __construct(
        private readonly WorkspaceFileService $files,
        private readonly OperationalMonitorService $monitor,
    ) {}

    public function runbook(Request $request): View
    {
        $wsId = Workspace::defaultId();

        return view('admin.governance.runbook', [
            'alerts' => DB::table('operational_alerts')->where('workspace_id', $wsId)->orderByDesc('created_at')->paginate(20),
            'backups' => DB::table('backup_verification_logs')->where('workspace_id', $wsId)->orderByDesc('verified_at')->limit(15)->get(),
            'files' => DB::table('workspace_files')->where('workspace_id', $wsId)->whereNull('deleted_at')->orderByDesc('created_at')->limit(20)->get(),
            'storageUsed' => (int) DB::table('workspace_files')->where('workspace_id', $wsId)->whereNull('deleted_at')->sum('byte_size'),
        ]);
    }

    public function uploadFile(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'entity_type' => ['required', 'string', 'in:document,sheet,work_task,form_response,finance_expense,invoice'],
            'entity_id' => ['required', 'string', 'max:64'],
            'file' => ['required', 'file', 'max:10240'],
        ]);

        $uploaded = $request->file('file');
        $bytes = file_get_contents($uploaded->getRealPath()) ?: '';
        $record = $this->files->uploadPrivateFile(
            $request->user(),
            $validated['entity_type'],
            $validated['entity_id'],
            $uploaded->getClientOriginalName(),
            $uploaded->getMimeType() ?: 'application/octet-stream',
            $bytes,
            (bool) $request->boolean('scanner_available', true)
        );

        return back()->with('status', "File stored safely in private quarantine with status: {$record->scan_status}.");
    }

    public function downloadFile(Request $request, string $file): Response
    {
        $res = $this->files->downloadAuthorizedFile($request->user(), $file);

        return response($res['bytes'], 200, [
            'Content-Type' => $res['file']->detected_mime,
            'Content-Disposition' => 'attachment; filename="'.addslashes($res['file']->original_name).'"',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function verifyBackup(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'backup_label' => ['required', 'string', 'max:120'],
            'scope_summary' => ['required', 'string', 'max:255'],
            'storage_location' => ['required', 'string', 'max:255'],
            'restore_tested' => ['nullable', 'boolean'],
            'rto_seconds' => ['nullable', 'integer', 'min:1'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $this->monitor->recordBackupVerification(
            $request->user(),
            $validated['backup_label'],
            $validated['scope_summary'],
            $validated['storage_location'],
            (bool) ($validated['restore_tested'] ?? false),
            $validated['rto_seconds'] ?? null,
            $validated['notes'] ?? null
        );

        return back()->with('status', 'Backup verification and checksum recorded.');
    }
}
