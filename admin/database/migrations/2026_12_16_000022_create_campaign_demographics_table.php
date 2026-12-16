<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Which mission types a campaign or sub-campaign is for.
        // Campaigns are cards in page HTML, so this is stored by the card's data-go
        // (and the site), not inside the HTML. Editing, reordering, or undoing the
        // card leaves the ticks on that same campaign, and the public site never sees them.
        Schema::create('campaign_demographics', function (Blueprint $table) {
            $table->id();
            $table->foreignId('site_id')->constrained('sites')->cascadeOnDelete();
            $table->string('campaign_key', 100);
            $table->json('demographics');
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['site_id', 'campaign_key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('campaign_demographics');
    }
};
