<?php

use App\Support\RallySchedule;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** The week of each rally, past, current or upcoming, saved as its Sunday. One rally per week. Replaces goes_live_on. */
return new class extends Migration
{
    public function up(): void
    {
        RallySchedule::useWeeks();
    }

    public function down(): void
    {
        Schema::table('rallies', function (Blueprint $table) {
            $table->date('goes_live_on')->nullable()->unique();
        });
        DB::table('rallies')->whereNull('used_at')->update(['goes_live_on' => DB::raw('week_of')]);
        Schema::table('rallies', function (Blueprint $table) {
            $table->dropUnique(['week_of']);
        });
        Schema::table('rallies', function (Blueprint $table) {
            $table->dropColumn('week_of');
        });
    }
};
