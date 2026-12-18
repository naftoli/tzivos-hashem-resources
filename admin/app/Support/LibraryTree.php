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

    /**
     * Categories under one page, and the subcategories under those.
     *
     * @param  array<string, true>  $seen
     * @param  array<string, string>  $bases
     * @return array<int, array<string, mixed>>
     */
    public static function categories(int $siteId, string $parentKey, string $html, array &$seen, array &$bases, int $depth = 0): array
    {
        return self::branch($siteId, $parentKey, $html, $depth, $seen, $bases, fn (string $html) => Categories::items($html), fn (string $go) => Categories::isStaffKey($go), true, function (string $go, string $childHtml, int $next, array &$seen, array &$bases) use ($siteId) {
            return self::categories($siteId, $go, $childHtml, $seen, $bases, $next);
        });
    }

    /**
     * @param  array<int, array{name:string, desc:string, go:string}>  $items
     * @return array<int, array<string, mixed>>
     */
    public static function withLinks(int $siteId, array $items): array
    {
        $out = [];
        foreach ($items as $i => $item) {
            $child = $item['go'] !== '' ? self::block($siteId, $item['go']) : null;
            $page = $child?->page;
            $out[] = $item + [
                'index' => $i,
                'edit' => $child && $page ? route('admin.pages.block', [$page, $child]) : null,
                'files' => $child && $page ? route('admin.pages.block.files', [$page, $child]) : null,
            ];
        }

        return $out;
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

        return self::branch($siteId, $parentKey, $html, $depth, $seen, $bases, fn (string $html) => Campaigns::listUnder($parentKey, $html), fn (string $go) => Campaigns::isStaffKey($go), false, function (string $go, string $childHtml, int $next, array &$seen, array &$bases) use ($siteId, $demographics) {
            return self::nodes($siteId, $go, $childHtml, $next, $seen, $bases, $demographics);
        }, $demographics);
    }

    /**
     * @param  array<string, true>  $seen
     * @param  array<string, string>  $bases
     * @param  callable(string): array<int, array{name:string, desc:string, go:string}>  $items
     * @param  callable(string): bool  $staff
     * @param  callable(string, string, int, array<string, true>, array<string, string>): array<int, array<string, mixed>>  $again
     * @param  array<string, list<string>>  $demographics
     * @return array<int, array<string, mixed>>
     */
    private static function branch(int $siteId, string $parentKey, string $html, int $depth, array &$seen, array &$bases, callable $items, callable $staff, bool $files, callable $again, array $demographics = []): array
    {
        if ($depth > 40) {
            return [];
        }
        $out = [];
        foreach ($items($html) as $i => $item) {
            $go = $item['go'];
            $block = null;
            $children = [];
            if ($go !== '' && ! isset($seen[$go])) {
                $seen[$go] = true;
                $block = self::block($siteId, $go);
                if ($block) {
                    $bases[$go] = hash('sha256', $block->html);
                    $children = $again($go, $block->html, $depth + 1, $seen, $bases);
                }
            }
            $page = $block?->page;
            $row = [
                'name' => $item['name'] !== '' ? $item['name'] : $go,
                'desc' => $item['desc'],
                'go' => $go,
                'index' => $i,
                'depth' => $depth,
                'parent' => $parentKey,
                'staff' => $staff($go),
                'has_block' => $block !== null,
                'edit' => $block && $page ? route('admin.pages.block', [$page, $block]) : null,
                'children' => $children,
            ];
            if ($files) {
                $row['files'] = $block && $page ? route('admin.pages.block.files', [$page, $block]) : null;
            } else {
                $row['demographics'] = $go !== '' ? ($demographics[$go] ?? []) : [];
            }
            if ($block && $page && BiurTefillah::managesBlock($block)) {
                $row['pdfs'] = route('admin.pages.block.files', [$page, $block]);
            }
            $out[] = $row;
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
