<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            if (! Schema::hasColumn('users', 'avatar_path')) {
                $table->string('avatar_path', 255)->nullable()->after('email');
            }
            if (! Schema::hasColumn('users', 'allowed_login_ip')) {
                $table->string('allowed_login_ip', 64)->nullable()->after('last_login_ip');
            }
        });
    }

    public function down(): void
    {
        $columns = array_values(array_filter(
            ['avatar_path', 'allowed_login_ip'],
            static fn (string $column): bool => Schema::hasColumn('users', $column)
        ));

        if ($columns !== []) {
            Schema::table('users', function (Blueprint $table) use ($columns): void {
                $table->dropColumn($columns);
            });
        }
    }
};
