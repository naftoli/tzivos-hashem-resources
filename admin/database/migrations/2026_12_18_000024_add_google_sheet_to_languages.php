<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * One shared Google Sheet per site, and an optional tab name on each language.
 * Existing translations and languages are left as they are.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sites', function (Blueprint $table) {
            $table->text('google_sheet_url')->nullable();
        });

        Schema::table('languages', function (Blueprint $table) {
            $table->string('google_sheet_tab', 100)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('languages', function (Blueprint $table) {
            $table->dropColumn('google_sheet_tab');
        });

        Schema::table('sites', function (Blueprint $table) {
            $table->dropColumn('google_sheet_url');
        });
    }
};
