<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('forms', function (Blueprint $table): void {
            $table->string('linked_work_project_id', 64)->nullable()->change();
        });
    }

    public function down(): void
    {
        // Keep string column safely reversible
    }
};
