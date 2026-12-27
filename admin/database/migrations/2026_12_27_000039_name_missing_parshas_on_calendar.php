<?php

use App\Support\CalendarParshas;
use Illuminate\Database\Migrations\Migration;

/**
 * Live databases that already imported the calendar pages get the Parshas those pages were missing.
 * Fresh installs get them from src/data/pages/date.json.
 */
return new class extends Migration
{
    public function up(): void
    {
        CalendarParshas::patchStoredPages();
    }

    public function down(): void
    {
        // The names stay. Taking them out could undo later edits made in the admin.
    }
};
