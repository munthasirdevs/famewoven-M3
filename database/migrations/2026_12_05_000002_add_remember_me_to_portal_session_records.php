<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('portal_session_records', function (Blueprint $table): void {
            $table->char('remember_token_hash', 64)->nullable();
            $table->boolean('mfa_verified')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('portal_session_records', function (Blueprint $table): void {
            $table->dropColumn(['remember_token_hash', 'mfa_verified']);
        });
    }
};
