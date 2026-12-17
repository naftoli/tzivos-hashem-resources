<?php

namespace App\Support;

/**
 * Individual Sichos under Hiskashrus · Sichos. The public list is the existing
 * Sichos page (Orders from our General). Each new entry is its own item on that
 * page, with its own page for a title, a line under it, and files. The weekly
 * cards already on that page are left as they are.
 */
class Sichos
{
    /** The page whose cards are labeled Hiskashrus · Sichos. */
    public const PAGE_KEY = 'hkT4';

    public static function isStaffKey(string $key): bool
    {
        return StaffPages::isKind('sicha', $key);
    }

    /**
     * Entries added here. An empty list when there are none yet.
     *
     * @return array<int, array{name:string, desc:string, go:string}>
     */
    public static function entries(string $html): array
    {
        $pieces = HtmlGrid::pieces($html, 'sichgrid', 'sicha');
        if ($pieces === null) {
            return [];
        }

        return array_map(fn (string $src) => HtmlGrid::namedItem($src), $pieces);
    }

    public static function add(string $html, string $name, string $desc, string $go): string
    {
        [$name, $desc] = HtmlGrid::label($name, $desc, $go, 'A sicha needs a title.');
        $html = HtmlGrid::ensure($html, 'sichgrid', 'sicha', '<div class="sichgrid"></div>', 'This page has no place to add a sicha.');
        $grid = HtmlGrid::gridOrFail($html, 'sichgrid', 'sicha', 'This page has no place to add a sicha.');

        return HtmlGrid::insert($html, $grid, HtmlGrid::namedButton('sicha', $go, $name, $desc));
    }

    public static function remove(string $html, int $n): string
    {
        return HtmlGrid::removeEmpty($html, 'sichgrid', 'sicha', $n, 'That sicha was not found.');
    }

    /** The page one sicha opens. */
    public static function entryPage(string $key, string $name, string $desc, string $parentHtml): string
    {
        $name = HtmlGrid::clean($name, 120);
        $desc = HtmlGrid::clean($desc, 200);
        $parentName = 'Orders from our General';
        if (preg_match('/<h2>(.*?)<\/h2>/s', $parentHtml, $m)) {
            $heading = HtmlGrid::plain($m[1]);
            if ($heading !== '') {
                $parentName = $heading;
            }
        }

        return PageSection::page($key, PageCrumb::bar($parentHtml, self::PAGE_KEY, $parentName, $name), 'Hiskashrus · Sichos', $name, $desc);
    }
}
