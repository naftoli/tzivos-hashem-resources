<?php

namespace App\Support;

/**
 * The cards on The library (the home page's `.tiles` row: Date, Campaign, TH Rally,
 * and the rest). List them, add one, remove one. Everything else is copied through.
 */
class LibraryTopics
{
    /** Same colors as the cards already on the page, then the other colors the site uses. */
    private const COLORS = ['navy', 'blue', 'red', 'gold', 'cyan', 'teal', 'purple', 'green'];

    public static function isStaffKey(string $key): bool
    {
        return StaffPages::isKind('topic', $key);
    }

    /**
     * @return array<int, array{name:string, above:string, under:string, go:string}>|null
     */
    public static function topics(string $html): ?array
    {
        $pieces = HtmlGrid::pieces($html, 'tiles', 'tile');
        if ($pieces === null) {
            return null;
        }
        $out = [];
        foreach ($pieces as $src) {
            $out[] = [
                'name' => HtmlGrid::capture($src, '/<h3>(.*?)<\/h3>/s'),
                'above' => HtmlGrid::capture($src, '/<div class="sub">(.*?)<\/div>/s'),
                'under' => HtmlGrid::capture($src, '/<p>(.*?)<\/p>/s'),
                'go' => HtmlGrid::buttonGo($src),
            ];
        }

        return $out;
    }

    /** A new card at the end of the row, built like the existing ones. The name is the only required line. */
    public static function add(string $html, string $name, string $above, string $under, string $go): string
    {
        $grid = HtmlGrid::gridOrFail($html, 'tiles', 'tile', 'This page has no library cards.');
        [$name, $under] = HtmlGrid::label($name, $under, $go, 'A topic needs a name.');
        $above = HtmlGrid::clean($above, 120);
        $color = self::COLORS[count($grid['items']) % count(self::COLORS)];
        $inner = '<div class="top"></div><div class="in">';
        if ($above !== '') {
            $inner .= '<div class="sub">'.HtmlGrid::esc($above).'</div>';
        }
        $inner .= '<h3>'.HtmlGrid::esc($name).'</h3>';
        if ($under !== '') {
            $inner .= '<p>'.HtmlGrid::esc($under).'</p>';
        }
        $inner .= '</div>';
        $card = '<button class="tile" data-go="'.HtmlGrid::attr($go).'" style="--c:var(--'.$color.')">'.$inner.'</button>';

        return HtmlGrid::insert($html, $grid, $card);
    }

    /** The page HTML without card number $n (0 = the first card). */
    public static function remove(string $html, int $n): string
    {
        return HtmlGrid::remove($html, HtmlGrid::gridOrFail($html, 'tiles', 'tile', 'This page has no library cards.'), $n);
    }

    /** The page a new card opens. Same shape as Date and Campaign: back to Resources, then the name. */
    public static function pageHtml(string $key, string $name, string $under): string
    {
        $name = HtmlGrid::clean($name, 120);
        $under = HtmlGrid::clean($under, 200);

        return PageSection::page($key, PageSection::fromResources($name), 'Browse', $name, $under);
    }
}
