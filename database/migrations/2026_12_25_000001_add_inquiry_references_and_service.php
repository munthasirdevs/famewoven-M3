<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('strategy_calls', function (Blueprint $table): void {
            $table->uuid('submission_id')->nullable()->unique();
            $table->string('service', 80)->nullable()->index();
        });
        Schema::table('creator_applications', function (Blueprint $table): void {
            $table->uuid('submission_id')->nullable()->unique();
        });
    }

    public function down(): void
    {
        Schema::table('creator_applications', function (Blueprint $table): void {
            $table->dropUnique(['submission_id']);
            $table->dropColumn('submission_id');
        });
        Schema::table('strategy_calls', function (Blueprint $table): void {
            $table->dropUnique(['submission_id']);
            $table->dropIndex(['service']);
            $table->dropColumn(['submission_id', 'service']);
        });
    }
};
