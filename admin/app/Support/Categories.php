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
        return (bool) preg_match('/^cat_[a-z0-9]+$/', $key);
    }

    /**
     * Categories on this page. An empty list when it has none yet.
     *
     * @return array<int, array{name:string, desc:string, go:string}>
     */
    public static function items(string $html): array
    {
        $grid = self::grid($html);
        if ($grid === null) {
            return [];
        }
        $out = [];
        foreach ($grid['items'] as [$start, $end]) {
            $out[] = self::item(substr($html, $start, $end - $start));
        }

        return $out;
    }

    public static function add(string $html, string $name, string $desc, string $go): string
    {
        [$name, $desc] = self::words($name, $desc, $go);
        $html = self::ensureGrid($html);
        $grid = self::grid($html);
        if ($grid === null) {
            throw new \InvalidArgumentException('This page has no place to add a category.');
        }

        return HtmlGrid::insert($html, $grid, self::button($name, $desc, $go));
    }

    public static function remove(string $html, int $n): string
    {
        $grid = self::grid($html);
        if ($grid === null) {
            throw new \InvalidArgumentException('That category was not found.');
        }
        $html = HtmlGrid::remove($html, $grid, $n);
        $left = self::grid($html);
        if ($left === null || $left['items'] !== []) {
            return $html;
        }
        $inner = substr($html, $left['open'], $left['close'] - $left['open']);
        if (trim($inner) !== '') {
            return $html;
        }
        if (self::insideSection($html, $left['start'])) {
            return $html;
        }

        return substr($html, 0, $left['start']).substr($html, $left['end']);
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
        $p = $desc === '' ? '' : '<p>'.HtmlGrid::esc($desc).'</p>';

        return '<section class="page" data-page="'.HtmlGrid::attr($key).'">'
            .PageCrumb::bar($parentHtml, $parentKey, $parentName, $name)
            .'<div class="sec"><div class="wrap"><div class="sec-h"><div class="eyebrow">'.HtmlGrid::esc($parentName).'</div><h2>'.HtmlGrid::esc($name).'</h2>'.$p.'</div>'
            .'</div></div></section>';
    }

    /** @return array{start:int,end:int,open:int,close:int,items:array<int,array{0:int,1:int}>}|null */
    private static function grid(string $html): ?array
    {
        return HtmlGrid::grid($html, 'catgrid', 'cat');
    }

    private static function ensureGrid(string $html): string
    {
        if (self::grid($html) !== null) {
            return $html;
        }
        $at = HtmlGrid::wrapClose($html);
        if ($at === null) {
            throw new \InvalidArgumentException('This page has no place to add a category.');
        }

        return substr($html, 0, $at).'<div class="catgrid"></div>'.substr($html, $at);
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

    private static function button(string $name, string $desc, string $go): string
    {
        $button = '<button class="cat" data-go="'.HtmlGrid::attr($go).'"><b>'.HtmlGrid::esc($name).'</b>';
        if ($desc !== '') {
            $button .= '<span>'.HtmlGrid::esc($desc).'</span>';
        }

        return $button.'</button>';
    }

    /** @return array{0:string,1:string} */
    private static function words(string $name, string $desc, string $go): array
    {
        $name = HtmlGrid::clean($name, 120);
        $desc = HtmlGrid::clean($desc, 200);
        if ($name === '' || ! preg_match('/^[A-Za-z0-9_-]+$/', $go)) {
            throw new \InvalidArgumentException('A category needs a name.');
        }

        return [$name, $desc];
    }

    /** @return array{name:string, desc:string, go:string} */
    private static function item(string $src): array
    {
        return [
            'name' => preg_match('/<b>(.*?)<\/b>/s', $src, $m) ? HtmlGrid::plain($m[1]) : '',
            'desc' => preg_match('/<span(?:\s[^>]*)?>(.*?)<\/span>/s', $src, $m) ? HtmlGrid::plain($m[1]) : '',
            'go' => HtmlGrid::go(preg_match('/^<button\b([^>]*)>/i', $src, $m) ? $m[1] : ''),
        ];
    }
}
