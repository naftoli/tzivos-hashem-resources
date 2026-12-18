<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Each role can have its own From / Until. Null means "not set yet": the shared
        // starts_at / ends_at window still applies, so rules saved before this keep working.
        foreach (['file_scope_rules', 'page_file_rules'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table) {
                $table->json('role_windows')->nullable();
            });
        }
    }

    public function down(): void
    {
        foreach (['file_scope_rules', 'page_file_rules'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table) {
                $table->dropColumn('role_windows');
            });
        }
    }
};
