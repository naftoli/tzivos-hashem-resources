<?php

use App\Support\IndividualRallies;
use Illuminate\Database\Migrations\Migration;

/**
 * Each rally sicha is its own rally. The old 50 grouped weeks are dropped.
 * Teacher checks on a week are copied onto every sicha from that week.
 */
return new class extends Migration
{
    public function up(): void
    {
        IndividualRallies::migrate();
    }

    public function down(): void
    {
        // The grouped weeks are not rebuilt. The sichos and PDF links stay on the individual rows.
    }
};
