<?php

use App\Models\PageBlock;
use App\Models\Upload;
use App\Support\Boxes;
use Illuminate\Database\Migrations\Migration;

/**
 * Live databases:
 * - put a preview picture on box file cards that were saved before previews existed
 * Box pages stay one stored page; Date and Campaign share them when the site is read.
 * Safe to run more than once. Does not copy file bytes.
 */
return new class extends Migration
{
    public function up(): void
    {
        $uploads = Upload::query()->get()->keyBy('id');
        PageBlock::query()->where('html', 'like', '%class="boxfile"%')->orderBy('id')->each(function (PageBlock $block) use ($uploads) {
            $next = Boxes::patchStoredPreviews($block->html, $uploads);
            if ($next !== $block->html) {
                $block->update(['html' => $next]);
            }
        });
    }

    public function down(): void
    {
        // Preview pictures stay. Taking them off would hide the file again.
    }
};
