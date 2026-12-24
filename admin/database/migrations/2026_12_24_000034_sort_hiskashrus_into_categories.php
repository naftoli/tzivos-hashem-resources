<?php

use App\Support\HiskashrusCategories;
use Illuminate\Database\Migrations\Migration;

/**
 * Live databases that already imported Hiskashrus get its Sicha - Parsha and
 * Sicha - Yom Tov categories. Fresh installs get them from src/data/pages/campaign.json.
 */
return new class extends Migration
{
    public function up(): void
    {
        HiskashrusCategories::patchStoredPages();
    }

    public function down(): void
    {
        // The categories stay. Staff may have added cards to them since.
    }
};
