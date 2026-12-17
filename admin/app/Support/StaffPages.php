<?php

namespace App\Support;

use App\Models\PageBlock;
use Illuminate\Support\Collection;

/**
 * A topic or campaign added in Library. It is on the public site only while a
 * page that is itself on the site still links to it. Removing the card takes
 * it, and anything added under it, off the site. The saved page is kept, so
 * nothing that was already there is deleted, and Undo on the page can put the
 * card back.
 */
class StaffPages
{
    public static function isCampaign(string $key): bool
    {
        return (bool) preg_match('/^camp_[a-z0-9]+$/', $key);
    }

    public static function isTopic(string $key): bool
    {
        return (bool) preg_match('/^topic_[a-z0-9]+$/', $key);
    }

    public static function is(string $key): bool
    {
        return self::isCampaign($key) || self::isTopic($key);
    }

    /**
     * A built-in page is always listed. A page added in Library is listed only
     * while a page that was not added there still links to it.
     *
     * @param  array<string, true>  $reachable
     */
    public static function visible(string $key, array $reachable): bool
    {
        return ! self::is($key) || isset($reachable[$key]);
    }

    /** @param Collection<int, PageBlock>|null $blocks */
    public static function onSite(int $siteId, string $key, ?Collection $blocks = null): bool
    {
        if (! self::is($key)) {
            return true;
        }

        return isset(self::reachable($siteId, $blocks)[$key]);
    }

    /**
     * Staff page keys that can be reached by following links from a page that
     * was not added in Library.
     *
     * @param  Collection<int, PageBlock>|null  $blocks
     * @return array<string, true>
     */
    public static function reachable(int $siteId, ?Collection $blocks = null): array
    {
        if ($blocks === null) {
            $has = PageBlock::query()->where('site_id', $siteId)->where(function ($q) {
                self::whereStaffKey($q);
            })->exists();
            if (! $has) {
                return [];
            }
            $blocks = PageBlock::query()->where('site_id', $siteId)->where(function ($q) {
                self::whereStaffKey($q);
                $q->orWhereRaw("html like '%data-go=\"camp!_%' escape '!'")
                    ->orWhereRaw("html like '%data-go=\"topic!_%' escape '!'");
            })->get(['block_key', 'html']);
        }
        $points = [];
        foreach ($blocks as $block) {
            if (preg_match_all('/data-go="((?:camp|topic)_[a-z0-9]+)"/', $block->html, $m)) {
                $points[$block->block_key] = array_values(array_unique($m[1]));
            }
        }
        $reachable = [];
        $queue = [];
        foreach ($blocks as $block) {
            if (! self::is($block->block_key)) {
                foreach ($points[$block->block_key] ?? [] as $to) {
                    $queue[] = $to;
                }
            }
        }
        while ($queue) {
            $key = array_shift($queue);
            if (isset($reachable[$key])) {
                continue;
            }
            $reachable[$key] = true;
            foreach ($points[$key] ?? [] as $to) {
                $queue[] = $to;
            }
        }

        return $reachable;
    }

    private static function whereStaffKey($query): void
    {
        $query->whereRaw("block_key like 'camp!_%' escape '!'")
            ->orWhereRaw("block_key like 'topic!_%' escape '!'");
    }
}
