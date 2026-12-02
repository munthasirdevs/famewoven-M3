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

        $this->ensureEntityExistsInWorkspace($validated['entity_type'], $validated['entity_id']);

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
            'Content-Disposition' => $this->contentDispositionHeader((string) $res['file']->original_name),
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function contentDispositionHeader(string $originalName): string
    {
        $base = basename(str_replace(["\r", "\n", "\0"], '', $originalName));
        $ascii = preg_replace('/[^A-Za-z0-9._\- ]+/', '_', $base) ?? '';
        $ascii = trim(str_replace(['"', '\\', ';'], '_', $ascii));
        if ($ascii === '' || $ascii === '.' || $ascii === '..') {
            $ascii = 'download';
        }
        $ascii = substr($ascii, 0, 180);

        $utf8Name = preg_replace('/[\x00-\x1F\x7F\/\\\\]+/', '_', $base) ?? $ascii;
        $utf8Name = trim($utf8Name) !== '' ? substr($utf8Name, 0, 180) : $ascii;

        return 'attachment; filename="'.$ascii.'"; filename*=UTF-8\'\''.rawurlencode($utf8Name);
    }

    private function ensureEntityExistsInWorkspace(string $entityType, string $entityId): void
    {
        $wsId = Workspace::defaultId();

        $exists = match ($entityType) {
            'document' => DB::table('documents')->where('workspace_id', $wsId)->where('id', $entityId)->whereNull('deleted_at')->exists(),
            'sheet' => DB::table('sheet_workbooks')->where('workspace_id', $wsId)->where('id', $entityId)->whereNull('deleted_at')->exists(),
            'work_task' => DB::table('work_tasks')->join('work_projects', 'work_projects.id', '=', 'work_tasks.project_id')->where('work_projects.workspace_id', $wsId)->where('work_tasks.id', $entityId)->exists(),
            'form_response' => DB::table('form_responses')->join('forms', 'forms.id', '=', 'form_responses.form_id')->where('forms.workspace_id', $wsId)->where('form_responses.id', $entityId)->exists(),
            'finance_expense' => DB::table('finance_expenses')->where('workspace_id', $wsId)->where('id', $entityId)->exists(),
            'invoice' => DB::table('invoices')->where('workspace_id', $wsId)->where('id', $entityId)->exists(),
            default => false,
        };

        abort_unless($exists, 404);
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
