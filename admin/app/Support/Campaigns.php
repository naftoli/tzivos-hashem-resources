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
        return StaffPages::isKind('camp', $key);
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
        $html = HtmlGrid::ensure($html, 'subgrid', 'sc', '<div class="subgrid"></div>', 'This page has no place to add a sub-campaign.');
        $grid = HtmlGrid::gridOrFail($html, 'subgrid', 'sc', 'This page has no place to add a sub-campaign.');

        return HtmlGrid::insert($html, $grid, HtmlGrid::namedButton('sc', $go, $name, $desc));
    }

    public static function removeCard(string $html, int $n): string
    {
        return HtmlGrid::remove($html, HtmlGrid::gridOrFail($html, 'campgrid', 'campcard', 'This page has no campaigns.'), $n);
    }

    public static function removeSub(string $html, int $n): string
    {
        return HtmlGrid::removeEmpty($html, 'subgrid', 'sc', $n, 'That sub-campaign was not found.');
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

        return PageSection::page($key, PageCrumb::bar($parentHtml, $parentKey, $parentName, $name), $eyebrow, $name, $desc, '<div class="subgrid"></div>');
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
        return HtmlGrid::namedItem($src);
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
}
