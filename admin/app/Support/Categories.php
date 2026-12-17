<?php

namespace App\Support;

/**
 * Categories are cards inside a library topic, a staff page, or another category.
 * A subcategory is a category on a category's own page, with no fixed depth.
 * Adding or removing one copies the rest of the HTML through.
 */
class Categories
{
    public static function isStaffKey(string $key): bool
    {
        return StaffPages::isKind('cat', $key);
    }

    /**
     * Categories on this page. An empty list when it has none yet.
     *
     * @return array<int, array{name:string, desc:string, go:string}>
     */
    public static function items(string $html): array
    {
        $pieces = HtmlGrid::pieces($html, 'catgrid', 'cat');
        if ($pieces === null) {
            return [];
        }

        return array_map(fn (string $src) => HtmlGrid::namedItem($src), $pieces);
    }

    public static function add(string $html, string $name, string $desc, string $go): string
    {
        [$name, $desc] = HtmlGrid::label($name, $desc, $go, 'A category needs a name.');
        $html = HtmlGrid::ensure($html, 'catgrid', 'cat', '<div class="catgrid"></div>', 'This page has no place to add a category.');
        $grid = HtmlGrid::gridOrFail($html, 'catgrid', 'cat', 'This page has no place to add a category.');

        return HtmlGrid::insert($html, $grid, HtmlGrid::namedButton('cat', $go, $name, $desc));
    }

    public static function remove(string $html, int $n): string
    {
        return HtmlGrid::removeEmpty($html, 'catgrid', 'cat', $n, 'That category was not found.', function (string $html, array $left) {
            return self::insideSection($html, $left['start']);
        });
    }

    /** The page a category opens. The parent's breadcrumb, the name, and room for subcategories. */
    public static function childPage(string $key, string $name, string $desc, string $parentKey, string $parentName, string $parentHtml): string
    {
        $name = HtmlGrid::clean($name, 120);
        $desc = HtmlGrid::clean($desc, 200);
        $parentName = HtmlGrid::clean($parentName, 120);
        if ($parentName === '') {
            $parentName = 'Page';
        }

        return PageSection::page($key, PageCrumb::bar($parentHtml, $parentKey, $parentName, $name), $parentName, $name, $desc);
    }

    private static function insideSection(string $html, int $at): bool
    {
        [$root] = HtmlLayout::tree($html);

        return self::covers($root, $at);
    }

    /** @param array<string, mixed> $node */
    private static function covers(array $node, int $at): bool
    {
        foreach ($node['kids'] ?? [] as $k) {
            if (! is_array($k) || ! isset($k['start'], $k['end'])) {
                continue;
            }
            if ($at < $k['start'] || $at >= $k['end']) {
                continue;
            }
            if (($k['name'] ?? '') === 'div' && HtmlGrid::hasClass($k, 'staff-section')) {
                return true;
            }
            if (isset($k['kids']) && self::covers($k, $at)) {
                return true;
            }
        }

        return false;
    }
}
