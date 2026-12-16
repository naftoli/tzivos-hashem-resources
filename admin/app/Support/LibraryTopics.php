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
        return (bool) preg_match('/^topic_[a-z0-9]+$/', $key);
    }

    /**
     * @return array<int, array{name:string, above:string, under:string, go:string}>|null
     */
    public static function topics(string $html): ?array
    {
        $grid = HtmlGrid::grid($html, 'tiles', 'tile');
        if ($grid === null) {
            return null;
        }
        $out = [];
        foreach ($grid['items'] as [$start, $end]) {
            $src = substr($html, $start, $end - $start);
            $out[] = [
                'name' => preg_match('/<h3>(.*?)<\/h3>/s', $src, $m) ? HtmlGrid::plain($m[1]) : '',
                'above' => preg_match('/<div class="sub">(.*?)<\/div>/s', $src, $m) ? HtmlGrid::plain($m[1]) : '',
                'under' => preg_match('/<p>(.*?)<\/p>/s', $src, $m) ? HtmlGrid::plain($m[1]) : '',
                'go' => HtmlGrid::go(self::openTag($src)),
            ];
        }

        return $out;
    }

    /** A new card at the end of the row, built like the existing ones. The name is the only required line. */
    public static function add(string $html, string $name, string $above, string $under, string $go): string
    {
        $grid = HtmlGrid::grid($html, 'tiles', 'tile');
        if ($grid === null) {
            throw new \InvalidArgumentException('This page has no library cards.');
        }
        $name = HtmlGrid::clean($name, 120);
        $above = HtmlGrid::clean($above, 120);
        $under = HtmlGrid::clean($under, 200);
        if ($name === '' || ! preg_match('/^[A-Za-z0-9_-]+$/', $go)) {
            throw new \InvalidArgumentException('A topic needs a name.');
        }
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
        $grid = HtmlGrid::grid($html, 'tiles', 'tile');
        if ($grid === null) {
            throw new \InvalidArgumentException('This page has no library cards.');
        }

        return HtmlGrid::remove($html, $grid, $n);
    }

    /** The page a new card opens. Same shape as Date and Campaign: back to Resources, then the name. */
    public static function pageHtml(string $key, string $name, string $under): string
    {
        $name = HtmlGrid::clean($name, 120);
        $under = HtmlGrid::clean($under, 200);
        $p = $under === '' ? '' : '<p>'.HtmlGrid::esc($under).'</p>';

        return '<section class="page" data-page="'.HtmlGrid::attr($key).'">'
            .'<div class="crumb"><div class="wrap"><button class="back" data-back="home">&#8592; Back<span class="bn"> to Resources</span></button>'
            .'<span class="csep"></span><button data-go="home">Resources</button><span class="sep">›</span><span>'.HtmlGrid::esc($name).'</span></div></div>'
            .'<div class="sec"><div class="wrap"><div class="sec-h"><div class="eyebrow">Browse</div><h2>'.HtmlGrid::esc($name).'</h2>'.$p.'</div></div></div>'
            .'</section>';
    }

    private static function openTag(string $src): string
    {
        return preg_match('/^<button\b([^>]*)>/i', $src, $m) ? $m[1] : '';
    }
}
