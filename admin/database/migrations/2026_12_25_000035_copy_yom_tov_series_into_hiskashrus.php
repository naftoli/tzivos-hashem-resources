<?php

use App\Support\HiskashrusYomTov;
use Illuminate\Database\Migrations\Migration;

/**
 * Live databases that already imported Hiskashrus get its own pages for the four
 * Sicha - Yom Tov series. Fresh installs get them from src/data/pages/campaign.json.
 */
return new class extends Migration
{
    public function up(): void
    {
        HiskashrusYomTov::patchStoredPages();
    }

    public function down(): void
    {
        // The pages stay. Staff may have changed them since.
    }
};
