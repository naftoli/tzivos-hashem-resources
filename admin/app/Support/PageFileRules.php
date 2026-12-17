<?php

namespace App\Support;

use App\Models\PageBlock;
use App\Models\PageFileRule;

/** One file's own setting on a page part: who can see it, and whether it was taken off the site. */
class PageFileRules
{
    public static function find(PageBlock $block, string $ref): PageFileRule
    {
        return PageFileRule::firstOrNew(['page_block_id' => $block->id, 'ref' => $ref]);
    }

    public static function remove(PageBlock $block, string $ref, int $userId): PageFileRule
    {
        $rule = self::find($block, $ref);
        $rule->fill(['removed' => true, 'updated_by' => $userId])->save();

        return $rule;
    }

    /** Put the file back. A setting that is now the same as no setting is dropped. */
    public static function restore(PageBlock $block, string $ref, int $userId): PageFileRule
    {
        $rule = self::find($block, $ref);
        $rule->fill(['removed' => false, 'updated_by' => $userId])->save();
        self::dropIfPlain($rule);

        return $rule;
    }

    /** On the site for everyone: no setting left to keep. */
    public static function dropIfPlain(PageFileRule $rule): void
    {
        if ($rule->exists && $rule->isPlain()) {
            $rule->delete();
        }
    }
}
