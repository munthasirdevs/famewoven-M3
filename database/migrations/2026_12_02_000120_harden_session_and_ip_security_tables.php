<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('portal_session_records', function (Blueprint $table): void {
            if (! Schema::hasColumn('portal_session_records', 'ip_address')) {
                $table->string('ip_address', 45)->nullable()->index();
            }
            if (! Schema::hasColumn('portal_session_records', 'device_name')) {
                $table->string('device_name', 64)->nullable();
            }
            if (! Schema::hasColumn('portal_session_records', 'browser')) {
                $table->string('browser', 64)->nullable();
            }
            if (! Schema::hasColumn('portal_session_records', 'os')) {
                $table->string('os', 64)->nullable();
            }
            if (! Schema::hasColumn('portal_session_records', 'country')) {
                $table->string('country', 80)->nullable();
            }
            if (! Schema::hasColumn('portal_session_records', 'created_at')) {
                $table->unsignedBigInteger('created_at')->nullable();
            }
        });

        if (! Schema::hasTable('login_attempts')) {
            Schema::create('login_attempts', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
                $table->string('portal', 16)->index();
                $table->string('email', 255)->index();
                $table->string('ip_address', 45)->index();
                $table->string('device_name', 64)->nullable();
                $table->string('browser', 64)->nullable();
                $table->string('os', 64)->nullable();
                $table->string('country', 80)->nullable();
                $table->string('status', 24)->index();
                $table->string('failure_reason', 120)->nullable();
                $table->string('user_agent', 255)->nullable();
                $table->timestamp('created_at')->useCurrent()->index();
                $table->index(['ip_address', 'status', 'created_at']);
            });
        }

        if (! Schema::hasTable('ip_rules')) {
            Schema::create('ip_rules', function (Blueprint $table): void {
                $table->id();
                $table->string('ip_address', 64)->index();
                $table->string('rule_type', 16)->index();
                $table->string('scope', 24)->default('all');
                $table->string('reason', 255)->nullable();
                $table->timestamp('expires_at')->nullable()->index();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('created_at')->useCurrent();
                $table->index(['rule_type', 'scope', 'expires_at']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('ip_rules');
        Schema::dropIfExists('login_attempts');

        $ipIndex = 'portal_session_records_ip_address_index';
        if (Schema::hasIndex('portal_session_records', $ipIndex)) {
            Schema::table('portal_session_records', function (Blueprint $table) use ($ipIndex): void {
                $table->dropIndex($ipIndex);
            });
        }

        $columns = array_values(array_filter([
            'ip_address',
            'device_name',
            'browser',
            'os',
            'country',
            'created_at',
        ], static fn (string $column): bool => Schema::hasColumn('portal_session_records', $column)));

        if ($columns !== []) {
            Schema::table('portal_session_records', function (Blueprint $table) use ($columns): void {
                $table->dropColumn($columns);
            });
        }
    }
};
