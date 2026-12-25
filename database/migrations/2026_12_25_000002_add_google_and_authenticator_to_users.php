<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->char('google_subject_hash', 64)->nullable()->unique();
            $table->text('authenticator_secret')->nullable();
            $table->unsignedBigInteger('authenticator_last_step')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['google_subject_hash']);
            $table->dropColumn(['google_subject_hash', 'authenticator_secret', 'authenticator_last_step']);
        });
    }
};
