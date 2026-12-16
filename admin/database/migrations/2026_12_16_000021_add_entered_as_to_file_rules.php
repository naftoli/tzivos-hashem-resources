<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // From / Until on Files (and Site pages › Files, the same form) can be a secular date or a Hebrew date.
        // The moment is still starts_at / ends_at. These columns only remember which way it was typed,
        // so the form opens on Hebrew date again. Null is a secular date, including ones saved before this.
        foreach (['file_scope_rules', 'page_file_rules'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table) {
                $table->string('starts_entered_as', 16)->nullable();
                $table->string('ends_entered_as', 16)->nullable();
            });
        }
    }

    public function down(): void
    {
        foreach (['file_scope_rules', 'page_file_rules'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table) {
                $table->dropColumn(['starts_entered_as', 'ends_entered_as']);
            });
        }
    }
};
