<?php

namespace App\Support;

/**
 * Campaigns are the cards on the Campaign page. A sub-campaign is a card on a
 * campaign's own page, and that page can hold further sub-campaigns, with no
 * fixed depth. Adding or removing one copies the rest of the HTML through.
 */
class Campaigns
{
    /** Same order as the cards already on the Campaign page. */
    private const COLORS = ['purple', 'blue', 'gold', 'red', 'teal', 'green', 'navy', 'cyan'];

    public static function isStaffKey(string $key): bool
    {
        return (bool) preg_match('/^camp_[a-z0-9]+$/', $key);
    }

    /**
     * Cards on the Campaign page, or null when this HTML is not that page.
     *
     * @return array<int, array{name:string, desc:string, go:string}>|null
     */
    public static function cards(string $html): ?array
    {
        $grid = HtmlGrid::grid($html, 'campgrid', 'campcard');
        if ($grid === null) {
            return null;
        }
        $out = [];
        foreach ($grid['items'] as [$start, $end]) {
            $out[] = self::card(substr($html, $start, $end - $start));
        }

        return $out;
    }

    /**
     * Sub-campaigns on a campaign's page (the buttons in its first subgrid).
     * An empty list when the page has none yet.
     *
     * @return array<int, array{name:string, desc:string, go:string}>
     */
    public static function subs(string $html): array
    {
        $grid = HtmlGrid::grid($html, 'subgrid', 'sc');
        if ($grid === null) {
            return [];
        }
        $out = [];
        foreach ($grid['items'] as [$start, $end]) {
            $out[] = self::sub(substr($html, $start, $end - $start));
        }

        return $out;
    }

    public static function addCard(string $html, string $name, string $desc, string $go): string
    {
        $grid = HtmlGrid::grid($html, 'campgrid', 'campcard');
        if ($grid === null) {
            throw new \InvalidArgumentException('This page has no campaigns.');
        }
        [$name, $desc] = self::words($name, $desc, $go);
        $color = self::COLORS[count($grid['items']) % count(self::COLORS)];
        $body = '<span class="cc-name">'.HtmlGrid::esc($name).'</span>';
        if ($desc !== '') {
            $body .= '<span class="cc-desc">'.HtmlGrid::esc($desc).'</span>';
        }
        $card = '<button class="campcard" data-go="'.HtmlGrid::attr($go).'" style="--c:var(--'.$color.')"><span class="cc-body">'.$body.'</span></button>';

        return HtmlGrid::insert($html, $grid, $card);
    }

    public static function addSub(string $html, string $name, string $desc, string $go): string
    {
        [$name, $desc] = self::words($name, $desc, $go);
        $html = self::ensureSubgrid($html);
        $grid = HtmlGrid::grid($html, 'subgrid', 'sc');
        if ($grid === null) {
            throw new \InvalidArgumentException('This page has no place to add a sub-campaign.');
        }
        $button = '<button class="sc" data-go="'.HtmlGrid::attr($go).'"><b>'.HtmlGrid::esc($name).'</b>';
        if ($desc !== '') {
            $button .= '<span>'.HtmlGrid::esc($desc).'</span>';
        }
        $button .= '</button>';

        return HtmlGrid::insert($html, $grid, $button);
    }

    public static function removeCard(string $html, int $n): string
    {
        $grid = HtmlGrid::grid($html, 'campgrid', 'campcard');
        if ($grid === null) {
            throw new \InvalidArgumentException('This page has no campaigns.');
        }

        return HtmlGrid::remove($html, $grid, $n);
    }

    public static function removeSub(string $html, int $n): string
    {
        $grid = HtmlGrid::grid($html, 'subgrid', 'sc');
        if ($grid === null) {
            throw new \InvalidArgumentException('That sub-campaign was not found.');
        }
        $html = HtmlGrid::remove($html, $grid, $n);
        $left = HtmlGrid::grid($html, 'subgrid', 'sc');
        if ($left === null || $left['items'] !== []) {
            return $html;
        }
        $inner = substr($html, $left['open'], $left['close'] - $left['open']);
        if (trim($inner) !== '') {
            return $html;
        }

        return substr($html, 0, $left['start']).substr($html, $left['end']);
    }

    /** A new campaign page: the parent's breadcrumb, the name, and an empty place for sub-campaigns. */
    public static function childPage(string $key, string $name, string $desc, string $parentKey, string $parentName, string $parentHtml): string
    {
        $name = HtmlGrid::clean($name, 120);
        $desc = HtmlGrid::clean($desc, 200);
        $parentName = HtmlGrid::clean($parentName, 120);
        if ($parentName === '') {
            $parentName = 'Campaign';
        }
        $eyebrow = $parentKey === 'campaign' ? 'Campaign' : $parentName;
        $p = $desc === '' ? '' : '<p>'.HtmlGrid::esc($desc).'</p>';

        return '<section class="page" data-page="'.HtmlGrid::attr($key).'">'
            .self::crumb($parentHtml, $parentKey, $parentName, $name)
            .'<div class="sec"><div class="wrap"><div class="sec-h"><div class="eyebrow">'.HtmlGrid::esc($eyebrow).'</div><h2>'.HtmlGrid::esc($name).'</h2>'.$p.'</div>'
            .'<div class="subgrid"></div></div></div></section>';
    }

    /** @return array{0:string,1:string} */
    private static function words(string $name, string $desc, string $go): array
    {
        $name = HtmlGrid::clean($name, 120);
        $desc = HtmlGrid::clean($desc, 200);
        if ($name === '' || ! preg_match('/^[A-Za-z0-9_-]+$/', $go)) {
            throw new \InvalidArgumentException('A campaign needs a name.');
        }

        return [$name, $desc];
    }

    /** @return array{name:string, desc:string, go:string} */
    private static function card(string $src): array
    {
        return [
            'name' => preg_match('/<span class="cc-name">(.*?)<\/span>/s', $src, $m) ? HtmlGrid::plain($m[1]) : '',
            'desc' => preg_match('/<span class="cc-desc">(.*?)<\/span>/s', $src, $m) ? HtmlGrid::plain($m[1]) : '',
            'go' => HtmlGrid::go(self::openTag($src)),
        ];
    }

    /** @return array{name:string, desc:string, go:string} */
    private static function sub(string $src): array
    {
        return [
            'name' => preg_match('/<b>(.*?)<\/b>/s', $src, $m) ? HtmlGrid::plain($m[1]) : '',
            'desc' => preg_match('/<span(?:\s[^>]*)?>(.*?)<\/span>/s', $src, $m) ? HtmlGrid::plain($m[1]) : '',
            'go' => HtmlGrid::go(self::openTag($src)),
        ];
    }

    private static function openTag(string $src): string
    {
        return preg_match('/^<button\b([^>]*)>/i', $src, $m) ? $m[1] : '';
    }

    private static function ensureSubgrid(string $html): string
    {
        if (HtmlGrid::grid($html, 'subgrid', 'sc') !== null) {
            return $html;
        }
        $at = HtmlGrid::wrapClose($html);
        if ($at === null) {
            throw new \InvalidArgumentException('This page has no place to add a sub-campaign.');
        }

        return substr($html, 0, $at).'<div class="subgrid"></div>'.substr($html, $at);
    }

    private static function crumb(string $parentHtml, string $parentKey, string $parentName, string $name): string
    {
        $fallback = '<div class="crumb"><div class="wrap"><button class="back" data-back="'.HtmlGrid::attr($parentKey).'">&#8592; Back<span class="bn"> to '.HtmlGrid::esc($parentName).'</span></button>'
            .'<span class="csep"></span><button data-go="home">Resources</button><span class="sep">›</span>'
            .'<button data-go="'.HtmlGrid::attr($parentKey).'">'.HtmlGrid::esc($parentName).'</button><span class="sep">›</span><span>'.HtmlGrid::esc($name).'</span></div></div>';
        if (! preg_match('/<div class="crumb"><div class="wrap">(.*?)<\/div><\/div>/s', $parentHtml, $m)) {
            return $fallback;
        }
        $inner = $m[1];
        $back = '<button class="back" data-back="'.HtmlGrid::attr($parentKey).'">&#8592; Back<span class="bn"> to '.HtmlGrid::esc($parentName).'</span></button>';
        $inner = preg_replace('/<button class="back" data-back="[^"]*">.*?<\/button>/s', $back, $inner, 1, $count);
        if ($count !== 1) {
            return $fallback;
        }
        $inner = preg_replace(
            '/<span>([^<]*)<\/span>\s*$/',
            '<button data-go="'.HtmlGrid::attr($parentKey).'">$1</button><span class="sep">›</span><span>'.HtmlGrid::esc($name).'</span>',
            $inner,
            1,
            $count
        );

        return $count === 1 ? '<div class="crumb"><div class="wrap">'.$inner.'</div></div>' : $fallback;
    }
}
