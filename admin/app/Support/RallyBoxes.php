<?php

namespace App\Support;

/**
 * The boxes on the TH Rally page (the `rgrid` of `<button class="rc">` boxes, each with a bold
 * date line and a subtitle, and a "suggested" tag on some): list them, add one, delete one.
 * Everything else in the page HTML is copied through byte for byte.
 */
class RallyBoxes
{
    /**
     * The boxes in the page's first rally grid, in order, or null when the HTML has no rally grid.
     *
     * @return array<int, array{start:int, end:int, date:string, subtitle:string, suggested:bool}>|null
     */
    public static function boxes(string $html): ?array
    {
        $grid = HtmlGrid::grid($html, 'rgrid', 'rc');
        if ($grid === null) {
            return null;
        }
        $out = [];
        foreach ($grid['items'] as [$start, $end]) {
            $src = substr($html, $start, $end - $start);
            $out[] = [
                'start' => $start,
                'end' => $end,
                'date' => HtmlGrid::capture($src, '/<b>(.*?)<\/b>/s'),
                'subtitle' => HtmlGrid::capture($src, '/<span>(.*?)<\/span>/s'),
                'suggested' => (bool) preg_match('/^<button\b[^>]*\sclass="[^"]*\bsug\b/i', $src),
            ];
        }

        return $out;
    }

    /** A new box at the end of the grid, built like the existing ones. */
    public static function add(string $html, string $date, string $subtitle, bool $suggested): string
    {
        $grid = HtmlGrid::grid($html, 'rgrid', 'rc');
        if ($grid === null) {
            throw new \InvalidArgumentException('This part has no TH Rally boxes.');
        }
        $date = trim(preg_replace('/\s+/u', ' ', $date));
        $subtitle = trim(preg_replace('/\s+/u', ' ', $subtitle));
        if ($date === '' || $subtitle === '') {
            throw new \InvalidArgumentException('A box needs a date and a subtitle.');
        }
        $box = '<button class="rc'.($suggested ? ' sug' : '').'" data-go="rally">'
            .'<b>'.HtmlGrid::esc($date).'</b><span>'.HtmlGrid::esc($subtitle).'</span>'
            .($suggested ? '<span class="sg">suggested</span>' : '')
            .'</button>';

        return HtmlGrid::insert($html, $grid, $box);
    }

    /** The page HTML without box number $n (0 = the first box). */
    public static function delete(string $html, int $n): string
    {
        $grid = HtmlGrid::grid($html, 'rgrid', 'rc');
        if ($grid === null || ! isset($grid['items'][$n])) {
            throw new \InvalidArgumentException('That box was not found.');
        }

        return HtmlGrid::remove($html, $grid, $n);
    }
}
