<?php

use App\Support\PromotionsLadder;
use Illuminate\Database\Migrations\Migration;

/**
 * Live databases that already imported Promotions get the 14-rank ladder.
 * Fresh installs pick the same ladder up from src/data/pages/promotions.json.
 */
return new class extends Migration
{
    public function up(): void
    {
        PromotionsLadder::patchStoredPages();
    }

    public function down(): void
    {
        // The ladder stays. Putting the old rows back would undo later edits made in the admin.
    }
};
