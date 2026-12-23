<?php

use App\Support\RallyPages;
use Illuminate\Database\Migrations\Migration;

/**
 * Live databases that already imported Campaign and Hiskashrus get a Rallies card.
 * Fresh installs pick the same card up from src/data/pages/campaign.json.
 */
return new class extends Migration
{
    public function up(): void
    {
        RallyPages::patchStoredPages();
    }

    public function down(): void
    {
        // The cards stay. Removing them would hide the Rallies page from Campaign and Hiskashrus.
    }
};
