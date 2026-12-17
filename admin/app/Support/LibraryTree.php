<?php

namespace App\Support;

use App\Models\PageBlock;

/**
 * The campaign tree shown on Library: each campaign and the sub-campaigns
 * under it, as far down as they go. Read from the page HTML.
 */
class LibraryTree
{
    /**
     * @param  array<string, list<string>>  $demographics
     * @return array{0: array<int, array<string, mixed>>, 1: array<string, string>}
     */
    public static function of(int $siteId, string $campaignHtml, array $demographics): array
    {
        $seen = [];
        $bases = [];

        return [self::nodes($siteId, 'campaign', $campaignHtml, 0, $seen, $bases, $demographics), $bases];
    }

    /** True when $key is a campaign in this tree that still has its page. */
    public static function contains(int $siteId, string $campaignHtml, string $key): bool
    {
        $seen = [];

        return self::containsAt($siteId, 'campaign', $campaignHtml, 0, $seen, $key);
    }

    /**
     * @param  array<string, true>  $seen
     * @param  array<string, string>  $bases
     * @param  array<string, list<string>>  $demographics
     * @return array<int, array<string, mixed>>
     */
    private static function nodes(int $siteId, string $parentKey, string $html, int $depth, array &$seen, array &$bases, array $demographics): array
    {
        if ($depth > 40) {
            return [];
        }
        $out = [];
        foreach (Campaigns::listUnder($parentKey, $html) as $i => $item) {
            $go = $item['go'];
            $block = null;
            $children = [];
            if ($go !== '' && ! isset($seen[$go])) {
                $seen[$go] = true;
                $block = self::block($siteId, $go);
                if ($block) {
                    $bases[$go] = hash('sha256', $block->html);
                    $children = self::nodes($siteId, $go, $block->html, $depth + 1, $seen, $bases, $demographics);
                }
            }
            $page = $block?->page;
            $out[] = [
                'name' => $item['name'] !== '' ? $item['name'] : $go,
                'desc' => $item['desc'],
                'go' => $go,
                'index' => $i,
                'depth' => $depth,
                'parent' => $parentKey,
                'staff' => Campaigns::isStaffKey($go),
                'has_block' => $block !== null,
                'edit' => $block && $page ? route('admin.pages.block', [$page, $block]) : null,
                'demographics' => $go !== '' ? ($demographics[$go] ?? []) : [],
                'children' => $children,
            ];
        }

        return $out;
    }

    /** @param  array<string, true>  $seen */
    private static function containsAt(int $siteId, string $parentKey, string $html, int $depth, array &$seen, string $key): bool
    {
        if ($depth > 40) {
            return false;
        }
        foreach (Campaigns::listUnder($parentKey, $html) as $item) {
            $go = $item['go'];
            if ($go === '' || isset($seen[$go])) {
                continue;
            }
            $seen[$go] = true;
            $block = self::block($siteId, $go);
            if (! $block) {
                continue;
            }
            if ($go === $key || self::containsAt($siteId, $go, $block->html, $depth + 1, $seen, $key)) {
                return true;
            }
        }

        return false;
    }

    private static function block(int $siteId, string $key): ?PageBlock
    {
        return PageBlock::query()->where('site_id', $siteId)->where('block_key', $key)->first();
    }
}
