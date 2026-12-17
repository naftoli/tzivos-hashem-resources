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
        return StaffPages::isCampaign($key);
    }

    /**
     * Cards on the Campaign page, or null when this HTML is not that page.
     *
     * @return array<int, array{name:string, desc:string, go:string}>|null
     */
    public static function cards(string $html): ?array
    {
        return self::read($html, 'campgrid', 'campcard', fn (string $src) => self::card($src));
    }

    /**
     * Sub-campaigns on a campaign's page (the buttons in its first subgrid).
     * An empty list when the page has none yet.
     *
     * @return array<int, array{name:string, desc:string, go:string}>
     */
    public static function subs(string $html): array
    {
        return self::read($html, 'subgrid', 'sc', fn (string $src) => self::sub($src)) ?? [];
    }

    /**
     * The campaigns on the Campaign page, or the sub-campaigns on any other page.
     *
     * @return array<int, array{name:string, desc:string, go:string}>
     */
    public static function listUnder(string $parentKey, string $html): array
    {
        return $parentKey === 'campaign' ? (self::cards($html) ?? []) : self::subs($html);
    }

    public static function addUnder(string $parentKey, string $html, string $name, string $desc, string $go): string
    {
        return $parentKey === 'campaign'
            ? self::addCard($html, $name, $desc, $go)
            : self::addSub($html, $name, $desc, $go);
    }

    public static function removeUnder(string $parentKey, string $html, int $index): string
    {
        return $parentKey === 'campaign'
            ? self::removeCard($html, $index)
            : self::removeSub($html, $index);
    }

    public static function addCard(string $html, string $name, string $desc, string $go): string
    {
        $grid = HtmlGrid::gridOrFail($html, 'campgrid', 'campcard', 'This page has no campaigns.');
        [$name, $desc] = HtmlGrid::label($name, $desc, $go, 'A campaign needs a name.');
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
        [$name, $desc] = HtmlGrid::label($name, $desc, $go, 'A campaign needs a name.');
        $html = self::ensureSubgrid($html);
        $grid = HtmlGrid::gridOrFail($html, 'subgrid', 'sc', 'This page has no place to add a sub-campaign.');
        $button = '<button class="sc" data-go="'.HtmlGrid::attr($go).'"><b>'.HtmlGrid::esc($name).'</b>';
        if ($desc !== '') {
            $button .= '<span>'.HtmlGrid::esc($desc).'</span>';
        }
        $button .= '</button>';

        return HtmlGrid::insert($html, $grid, $button);
    }

    public static function removeCard(string $html, int $n): string
    {
        return HtmlGrid::remove($html, HtmlGrid::gridOrFail($html, 'campgrid', 'campcard', 'This page has no campaigns.'), $n);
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

        return PageSection::page($key, self::crumb($parentHtml, $parentKey, $parentName, $name), $eyebrow, $name, $desc, '<div class="subgrid"></div>');
    }

    /** @return array{name:string, desc:string, go:string} */
    private static function card(string $src): array
    {
        return [
            'name' => HtmlGrid::capture($src, '/<span class="cc-name">(.*?)<\/span>/s'),
            'desc' => HtmlGrid::capture($src, '/<span class="cc-desc">(.*?)<\/span>/s'),
            'go' => HtmlGrid::buttonGo($src),
        ];
    }

    /** @return array{name:string, desc:string, go:string} */
    private static function sub(string $src): array
    {
        return [
            'name' => HtmlGrid::capture($src, '/<b>(.*?)<\/b>/s'),
            'desc' => HtmlGrid::capture($src, '/<span(?:\s[^>]*)?>(.*?)<\/span>/s'),
            'go' => HtmlGrid::buttonGo($src),
        ];
    }

    /**
     * @param  callable(string): array{name:string, desc:string, go:string}  $parse
     * @return array<int, array{name:string, desc:string, go:string}>|null
     */
    private static function read(string $html, string $gridClass, string $itemClass, callable $parse): ?array
    {
        $pieces = HtmlGrid::pieces($html, $gridClass, $itemClass);
        if ($pieces === null) {
            return null;
        }

        return array_map($parse, $pieces);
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
        $fallback = PageSection::crumb(
            PageSection::back($parentKey, $parentName)
            .PageSection::CSEP
            .PageSection::link('home', 'Resources')
            .PageSection::SEP
            .PageSection::link($parentKey, $parentName)
            .PageSection::SEP
            .PageSection::here($name)
        );
        if (! preg_match('/<div class="crumb"><div class="wrap">(.*?)<\/div><\/div>/s', $parentHtml, $m)) {
            return $fallback;
        }
        $inner = $m[1];
        $inner = preg_replace('/<button class="back" data-back="[^"]*">.*?<\/button>/s', PageSection::back($parentKey, $parentName), $inner, 1, $count);
        if ($count !== 1) {
            return $fallback;
        }
        $inner = preg_replace(
            '/<span>([^<]*)<\/span>\s*$/',
            '<button data-go="'.HtmlGrid::attr($parentKey).'">$1</button>'.PageSection::SEP.PageSection::here($name),
            $inner,
            1,
            $count
        );

        return $count === 1 ? PageSection::crumb($inner) : $fallback;
    }
}
