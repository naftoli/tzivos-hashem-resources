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
     * @return array<int, array{start:int, end:int, date:string, subtitle:string, suggested:bool}>|null
     */
    public static function boxes(string $html): ?array
    {
        $grid = self::grid($html);
        if ($grid === null) {
            return null;
        }
        $out = [];
        foreach ($grid['items'] as [$start, $end]) {
            $src = substr($html, $start, $end - $start);
            $out[] = [
                'start' => $start,
                'end' => $end,
                'date' => preg_match('/<b>(.*?)<\/b>/s', $src, $m) ? self::plain($m[1]) : '',
                'subtitle' => preg_match('/<span>(.*?)<\/span>/s', $src, $m) ? self::plain($m[1]) : '',
                'suggested' => (bool) preg_match('/^<button\b[^>]*\sclass="[^"]*\bsug\b/i', $src),
            ];
        }
        return $out;
    }

    /** A new box at the end of the grid, built like the existing ones. */
    public static function add(string $html, string $date, string $subtitle, bool $suggested): string
    {
        $grid = self::grid($html);
        if ($grid === null) {
            throw new \InvalidArgumentException('This part has no TH Rally boxes.');
        }
        $date = trim(preg_replace('/\s+/u', ' ', $date));
        $subtitle = trim(preg_replace('/\s+/u', ' ', $subtitle));
        if ($date === '' || $subtitle === '') {
            throw new \InvalidArgumentException('A box needs a date and a subtitle.');
        }
        $box = '<button class="rc' . ($suggested ? ' sug' : '') . '" data-go="rally">'
            . '<b>' . self::esc($date) . '</b><span>' . self::esc($subtitle) . '</span>'
            . ($suggested ? '<span class="sg">suggested</span>' : '')
            . '</button>';
        $items = $grid['items'];
        if ($items) {
            $last = $items[count($items) - 1];
            $gap = '';
            if (count($items) > 1) {
                $between = substr($html, $items[count($items) - 2][1], $last[0] - $items[count($items) - 2][1]);
                $gap = trim($between, " \t\n\r\f") === '' ? $between : '';
            }
            return substr($html, 0, $last[1]) . $gap . $box . substr($html, $last[1]);
        }
        return substr($html, 0, $grid['close']) . $box . substr($html, $grid['close']);
    }

    /** The page HTML without box number $n (0 = the first box). */
    public static function delete(string $html, int $n): string
    {
        $grid = self::grid($html);
        if ($grid === null || ! isset($grid['items'][$n])) {
            throw new \InvalidArgumentException('That box was not found.');
        }
        [$start, $end] = $grid['items'][$n];
        $from = $start;
        $before = $n > 0 ? $grid['items'][$n - 1][1] : $grid['open'];
        $gap = substr($html, $before, $start - $before);
        if ($gap !== '' && trim($gap, " \t\n\r\f") === '') {
            $from = $before; // the spacing that led up to the box goes with it
        }
        return substr($html, 0, $from) . substr($html, $end);
    }

    /** @return array{open:int, close:int, items: array<int, array{0:int,1:int}>}|null */
    private static function grid(string $html): ?array
    {
        [$root] = HtmlLayout::tree($html);
        $find = function (array $node) use (&$find, $html) {
            foreach ($node['kids'] ?? [] as $k) {
                if (! isset($k['attrs'])) {
                    continue;
                }
                if ($k['name'] === 'div' && ! $k['bad'] && preg_match('/(?:^|\s)class\s*=\s*"([^"]*)"/i', $k['attrs'], $m)
                    && in_array('rgrid', preg_split('/\s+/', $m[1], -1, PREG_SPLIT_NO_EMPTY), true)) {
                    return $k;
                }
                if (($f = $find($k)) !== null) {
                    return $f;
                }
            }
            return null;
        };
        $node = $find($root);
        if ($node === null) {
            return null;
        }
        $close = strrpos(substr($html, $node['start'], $node['end'] - $node['start']), '</');
        if ($close === false) {
            return null;
        }
        $items = [];
        foreach ($node['kids'] as $k) {
            if (($k['name'] ?? '') === 'button' && ! $k['bad']
                && preg_match('/(?:^|\s)class\s*=\s*"([^"]*)"/i', $k['attrs'], $m)
                && in_array('rc', preg_split('/\s+/', $m[1], -1, PREG_SPLIT_NO_EMPTY), true)) {
                $items[] = [$k['start'], $k['end']];
            }
        }
        return ['open' => strpos($html, '>', $node['start']) + 1, 'close' => $node['start'] + $close, 'items' => $items];
    }

    private static function plain(string $inner): string
    {
        return trim(HtmlText::decode(strip_tags($inner)));
    }

    private static function esc(string $text): string
    {
        return htmlspecialchars($text, ENT_NOQUOTES | ENT_HTML5, 'UTF-8');
    }
}
