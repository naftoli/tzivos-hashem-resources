<?php

use App\Support\SichosLibrary;
use Illuminate\Database\Migrations\Migration;

/**
 * Live databases that already imported Hiskashrus get the Sichos library card.
 * Fresh installs pick the same card up from src/data/pages/campaign.json.
 */
return new class extends Migration
{
    public function up(): void
    {
        SichosLibrary::patchStoredPages();
    }

    public function down(): void
    {
        // The card stays. Removing it would hide the library from Hiskashrus.
    }
};
