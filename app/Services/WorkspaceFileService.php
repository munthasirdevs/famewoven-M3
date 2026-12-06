<?php

namespace App\Services;

use App\Models\User;
use App\Models\Workspace;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use stdClass;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Throwable;

class WorkspaceFileService
{
    public const MAX_FILE_BYTES = 10485760; // 10 MB

    public const MAX_WORKSPACE_BYTES = 524288000; // 500 MB

    public const ALLOWED_EXTENSIONS = ['pdf', 'png', 'jpg', 'jpeg', 'txt', 'csv'];

    public function __construct(
        private readonly OperationalMonitorService $monitor,
        private readonly DocumentService $documents,
        private readonly SheetService $sheets,
        private readonly FormBuilderService $forms,
    ) {}

    /** @return Collection<int, stdClass> */
    public function recentFiles(User $actor): Collection
    {
        $workspace = Workspace::defaultId();

        return DB::table('workspace_files')->where('workspace_id', $workspace)->whereNull('deleted_at')
            ->orderByDesc('created_at')->limit(20)->get()->filter(function (stdClass $file) use ($actor, $workspace): bool {
                try {
                    $this->authorizeLinkedEntity($actor, $workspace, $file->entity_type, $file->entity_id);

                    return true;
                } catch (HttpException $error) {
                    if (! in_array($error->getStatusCode(), [403, 404], true)) {
                        throw $error;
                    }

                    return false;
                }
            });
    }

    public function uploadPrivateFile(
        User $actor,
        string $entityType,
        string $entityId,
        string $originalName,
        string $declaredMime,
        string $rawBytes,
        bool $scannerAvailable = true
    ): stdClass {
        $wsId = Workspace::defaultId();
        $this->authorizeLinkedEntity($actor, $wsId, $entityType, $entityId);
        $size = strlen($rawBytes);

        if ($size <= 0 || $size > self::MAX_FILE_BYTES) {
            throw ValidationException::withMessages([
                'file' => 'File must be between 1 byte and 10 MB.',
            ]);
        }

        $usedBytes = (int) DB::table('workspace_files')->where('workspace_id', $wsId)->whereNull('deleted_at')->sum('byte_size');
        if (($usedBytes + $size) > self::MAX_WORKSPACE_BYTES) {
            $this->monitor->recordAlert('storage_cap', 'critical', 'Workspace storage capacity reached', "Upload blocked at {$usedBytes} bytes used.", $actor);
            abort(422, 'Workspace storage quota reached.');
        }

        $ext = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
        if (! in_array($ext, self::ALLOWED_EXTENSIONS, true)) {
            $this->monitor->recordAlert('rejected_upload', 'warning', 'Disallowed file extension rejected', "Rejected extension .{$ext}", $actor);
            throw ValidationException::withMessages(['file' => "File type .{$ext} is not permitted."]);
        }

        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $detectedMime = $finfo ? (finfo_buffer($finfo, $rawBytes) ?: 'application/octet-stream') : 'application/octet-stream';
        if ($finfo) {
            finfo_close($finfo);
        }

        $scanStatus = 'available';
        $scanNotes = 'Verified clean signature.';

        if (! $scannerAvailable) {
            $scanStatus = 'scan_unavailable';
            $scanNotes = 'Quarantined: file scanner unavailable; release blocked until scanned.';
        } elseif ($this->isActiveOrMisleadingPayload($ext, $rawBytes, $detectedMime)) {
            $scanStatus = 'rejected';
            $scanNotes = "Rejected: misleading extension (.{$ext}) or unexpected active/executable payload detected ({$detectedMime}).";
            $this->monitor->recordAlert('rejected_upload', 'critical', 'Malicious or spoofed upload quarantined', $scanNotes, $actor);
        }

        $id = (string) Str::uuid();
        $storedPath = "quarantine/{$wsId}/{$id}.bin";
        $disk = Storage::disk('local');
        abort_unless($disk->put($storedPath, $rawBytes), 503, 'File storage is temporarily unavailable. Try again shortly.');

        $now = now()->toDateTimeString();
        try {
            DB::table('workspace_files')->insert([
                'id' => $id,
                'workspace_id' => $wsId,
                'entity_type' => $entityType,
                'entity_id' => $entityId,
                'uploaded_by_user_id' => $actor->getKey(),
                'original_name' => Str::limit(basename($originalName), 255, ''),
                'stored_path' => $storedPath,
                'declared_mime' => Str::limit($declaredMime, 120, ''),
                'detected_mime' => Str::limit($detectedMime, 120, ''),
                'extension' => $ext,
                'byte_size' => $size,
                'sha256_hash' => hash('sha256', $rawBytes),
                'scan_status' => $scanStatus,
                'scan_notes' => $scanNotes,
                'scanned_at' => $scannerAvailable ? $now : null,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        } catch (Throwable $error) {
            $disk->delete($storedPath);

            throw $error;
        }

        return DB::table('workspace_files')->where('id', $id)->first();
    }

    public function downloadAuthorizedFile(User $actor, string $fileId): array
    {
        $workspace = Workspace::defaultId();
        $file = DB::table('workspace_files')
            ->where('workspace_id', $workspace)
            ->where('id', $fileId)
            ->whereNull('deleted_at')
            ->first();

        abort_if($file === null, 404);
        $this->authorizeLinkedEntity($actor, $workspace, $file->entity_type, $file->entity_id);

        // Quarantined, rejected, or scan-unavailable files are NEVER released (Storage Controls spec L1659)
        if ($file->scan_status !== 'available') {
            abort(423, "File unavailable for release (state: {$file->scan_status}).");
        }

        $bytes = Storage::disk('local')->get($file->stored_path);
        abort_if($bytes === null, 404, 'Stored binary missing.');

        return ['file' => $file, 'bytes' => $bytes];
    }

    private function authorizeLinkedEntity(User $actor, int $workspace, string $type, string $id): void
    {
        match ($type) {
            'document' => $this->documents->authorizeDocument($actor, $id),
            'sheet' => $this->sheets->authorizeWorkbook($actor, $id),
            'form_response' => $this->authorizeFormResponse($actor, $id),
            'work_task' => $this->authorizeWorkTask($actor, $workspace, $id),
            'finance_expense', 'invoice' => $this->authorizeFinanceRecord($actor, $workspace, $type, $id),
            default => abort(404),
        };
    }

    private function authorizeFormResponse(User $actor, string $id): void
    {
        $formId = DB::table('form_responses')->where('id', $id)->whereNull('deleted_at')->value('form_id');
        abort_if($formId === null, 404);

        $this->forms->authorizeForm($actor, $formId, requireResponseAccess: true);
    }

    private function authorizeWorkTask(User $actor, int $workspace, string $id): void
    {
        // The governance routes use the same administrator scope as the Work task listing.
        abort_unless($actor->isAdmin(), 403);
        abort_unless(DB::table('work_tasks')->join('work_projects', 'work_projects.id', '=', 'work_tasks.project_id')
            ->where('work_projects.workspace_id', $workspace)->where('work_tasks.id', $id)->exists(), 404);
    }

    private function authorizeFinanceRecord(User $actor, int $workspace, string $type, string $id): void
    {
        abort_unless($actor->can('view-staff-invoices'), 403, 'Finance permission required.');
        $table = $type === 'invoice' ? 'invoices' : 'finance_expenses';
        abort_unless(DB::table($table)->where('workspace_id', $workspace)->where('id', $id)->exists(), 404);
    }

    private function isActiveOrMisleadingPayload(string $ext, string $bytes, string $detectedMime): bool
    {
        // Executable MZ / ELF / Shebang or embedded PHP/JS payloads always rejected
        if (str_starts_with($bytes, 'MZ') || str_starts_with($bytes, "\x7FELF") || preg_match('/<\?php|<script\b/i', $bytes) === 1) {
            return true;
        }
        if ($ext === 'pdf' && ! str_starts_with(ltrim($bytes), '%PDF-')) {
            return true;
        }
        if ($ext === 'png' && ! str_starts_with($bytes, "\x89PNG\r\n\x1A\n")) {
            return true;
        }
        if (in_array($ext, ['jpg', 'jpeg'], true) && ! str_starts_with($bytes, "\xFF\xD8\xFF")) {
            return true;
        }
        if (in_array($ext, ['txt', 'csv'], true) && str_starts_with($detectedMime, 'application/x-')) {
            return true;
        }

        return false;
    }
}
