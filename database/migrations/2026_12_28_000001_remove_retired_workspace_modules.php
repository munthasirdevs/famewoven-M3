<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('workspace_files')) {
            $disk = Storage::disk('local');
            DB::table('workspace_files')
                ->whereIn('entity_type', ['document', 'form_response', 'sheet'])
                ->eachById(function ($file) use ($disk): void {
                    $path = "quarantine/{$file->workspace_id}/{$file->id}.bin";
                    if (! Str::isUuid($file->id) || ! ctype_digit((string) $file->workspace_id) || $file->stored_path !== $path) {
                        throw new RuntimeException('Unexpected retired attachment path. Check the workspace file before retrying.');
                    }
                    if ($disk->exists($path) && ! $disk->delete($path)) {
                        throw new RuntimeException('Unable to remove a retired workspace attachment.');
                    }
                    DB::table('workspace_files')->where('id', $file->id)->delete();
                });
        }

        foreach ([
            'form_collaborators', 'form_responses', 'form_versions', 'forms',
            'document_shares', 'document_comments', 'document_versions', 'documents', 'doc_folders',
            'sheet_personal_filters', 'sheet_versions', 'sheet_shares', 'sheet_protected_ranges',
            'sheet_cells', 'sheet_tabs', 'sheet_workbooks',
        ] as $table) {
            Schema::dropIfExists($table);
        }
    }

    public function down(): void
    {
        throw new RuntimeException('Restore a pre-migration backup to recover deleted workspace data.');
    }
};
