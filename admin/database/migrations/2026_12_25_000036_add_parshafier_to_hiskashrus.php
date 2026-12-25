<?php

use App\Support\HiskashrusParshafier;
use Illuminate\Database\Migrations\Migration;

/**
 * Live databases that already imported Hiskashrus get The Parshafier 1 and 2.
 * Fresh installs get them from src/data/pages/campaign.json.
 */
return new class extends Migration
{
    public function up(): void
    {
        HiskashrusParshafier::patchStoredPages();
    }

    public function down(): void
    {
        // The pages stay. Staff may have changed them since.
    }
};
