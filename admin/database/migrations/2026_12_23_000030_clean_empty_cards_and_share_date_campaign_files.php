<?php

use App\Support\SharedPageFiles;
use Illuminate\Database\Migrations\Migration;

/**
 * Live databases that already imported pages:
 * - drop empty placeholder cards (the dashed "Awaiting issue" boxes)
 * - put Date Yoma Depagra and Campaign Yoma Depagra on the same file cards
 * Safe to run more than once. Does not copy file bytes.
 */
return new class extends Migration
{
    public function up(): void
    {
        SharedPageFiles::patchStoredPages();
    }

    public function down(): void
    {
        // The empty placeholders stay gone. Putting them back would hide real files again.
    }
};
