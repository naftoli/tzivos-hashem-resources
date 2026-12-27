<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The date a rally is scheduled to become the Rally of the Week. One rally per date. */
return new class extends Migration
{
    public function up(): void
    {
        // Already there on a new database, or when the Rallies screen was opened before this ran
        if (Schema::hasColumn('rallies', 'goes_live_on')) {
            return;
        }
        Schema::table('rallies', function (Blueprint $table) {
            $table->date('goes_live_on')->nullable()->unique();
        });
    }

    public function down(): void
    {
        Schema::table('rallies', function (Blueprint $table) {
            $table->dropUnique(['goes_live_on']);
        });
        Schema::table('rallies', function (Blueprint $table) {
            $table->dropColumn('goes_live_on');
        });
    }
};
