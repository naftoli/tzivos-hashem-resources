<?php

use App\Models\PageBlock;
use App\Models\Upload;
use App\Support\Boxes;
use App\Support\SharedPageFiles;
use App\Support\SichosLibrary;
use Illuminate\Database\Migrations\Migration;

/**
 * Live databases that already ran 000030 and 000031:
 * - a file filed under two years (10 Shevat 5710 and 5711) is on the Date page once
 * - box cards for Word, audio, and other files show the file type instead of an empty picture
 * - Hiskashrus gets the Sichos library card if its page was laid out differently before
 * Safe to run more than once. Does not copy or delete files.
 */
return new class extends Migration
{
    public function up(): void
    {
        SharedPageFiles::patchStoredPages();
        SichosLibrary::patchStoredPages();
        $uploads = Upload::query()->get()->keyBy('id');
        PageBlock::query()->where('html', 'like', '%class="boxfile"%')->eachById(function (PageBlock $block) use ($uploads) {
            $next = Boxes::patchStoredPreviews($block->html, $uploads);
            if ($next !== $block->html) {
                $block->update(['html' => $next]);
            }
        });
    }

    public function down(): void
    {
        // The cards stay as they are. Putting the double ones back would show the same file twice.
    }
};
