<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('work_presence') && ! Schema::hasColumn('work_presence', 'manual_availability')) {
            Schema::table('work_presence', function (Blueprint $table): void {
                $table->string('manual_availability', 16)->nullable()->after('interacted_at');
            });
        }
    }

    public function down(): void
    {
        // The original table migration also defines this column. Keep existing data on rollback.
    }
};
