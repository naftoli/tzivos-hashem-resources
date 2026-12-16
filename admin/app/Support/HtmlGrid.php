<?php

namespace App\Support;

/**
 * Finds one grid of buttons in page HTML and inserts or removes a button,
 * copying every other byte through unchanged.
 */
class HtmlGrid
{
    /**
     * @return array{start:int,end:int,open:int,close:int,items:array<int,array{0:int,1:int}>}|null
     */
    public static function grid(string $html, string $gridClass, string $itemClass): ?array
    {
        [$root] = HtmlLayout::tree($html);
        $node = self::find($root, function (array $k) use ($gridClass) {
            return ($k['name'] ?? '') === 'div' && self::hasClass($k, $gridClass);
        });
        if ($node === null) {
            return null;
        }
        $slice = substr($html, $node['start'], $node['end'] - $node['start']);
        $close = strrpos($slice, '</');
        if ($close === false) {
            return null;
        }
        $items = [];
        foreach ($node['kids'] as $k) {
            if (($k['name'] ?? '') === 'button' && ! ($k['bad'] ?? false) && self::hasClass($k, $itemClass)) {
                $items[] = [$k['start'], $k['end']];
            }
        }

        return [
            'start' => $node['start'],
            'end' => $node['end'],
            'open' => strpos($html, '>', $node['start']) + 1,
            'close' => $node['start'] + $close,
            'items' => $items,
        ];
    }

    /** @param array{open:int,close:int,items:array<int,array{0:int,1:int}>} $grid */
    public static function insert(string $html, array $grid, string $piece): string
    {
        $items = $grid['items'];
        if ($items) {
            $last = $items[count($items) - 1];
            $gap = '';
            if (count($items) > 1) {
                $between = substr($html, $items[count($items) - 2][1], $last[0] - $items[count($items) - 2][1]);
                $gap = trim($between, " \t\n\r\f") === '' ? $between : '';
            }

            return substr($html, 0, $last[1]).$gap.$piece.substr($html, $last[1]);
        }

        return substr($html, 0, $grid['close']).$piece.substr($html, $grid['close']);
    }

    /**
     * @param  array{open:int,close:int,items:array<int,array{0:int,1:int}>}  $grid
     */
    public static function remove(string $html, array $grid, int $n): string
    {
        if (! isset($grid['items'][$n])) {
            throw new \InvalidArgumentException('That item was not found.');
        }
        [$start, $end] = $grid['items'][$n];
        $from = $start;
        $before = $n > 0 ? $grid['items'][$n - 1][1] : $grid['open'];
        $gap = substr($html, $before, $start - $before);
        if ($gap !== '' && trim($gap, " \t\n\r\f") === '') {
            $from = $before;
        }

        return substr($html, 0, $from).substr($html, $end);
    }

    /** The first div.sec's div.wrap, so a new block can be added at the end of the page body. */
    public static function wrapClose(string $html): ?int
    {
        [$root] = HtmlLayout::tree($html);
        $sec = self::find($root, fn (array $k) => ($k['name'] ?? '') === 'div' && self::hasClass($k, 'sec'));
        if ($sec === null) {
            return null;
        }
        $wrap = self::find($sec, fn (array $k) => ($k['name'] ?? '') === 'div' && self::hasClass($k, 'wrap'));
        if ($wrap === null) {
            return null;
        }
        $slice = substr($html, $wrap['start'], $wrap['end'] - $wrap['start']);
        $close = strrpos($slice, '</');

        return $close === false ? null : $wrap['start'] + $close;
    }

    public static function plain(string $inner): string
    {
        return trim(HtmlText::decode(strip_tags($inner)));
    }

    public static function esc(string $text): string
    {
        return htmlspecialchars($text, ENT_NOQUOTES | ENT_HTML5, 'UTF-8');
    }

    public static function attr(string $text): string
    {
        return htmlspecialchars($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    public static function clean(string $text, int $max): string
    {
        $text = trim(preg_replace('/\s+/u', ' ', strip_tags($text)) ?? '');
        if (mb_strlen($text) > $max) {
            $text = mb_substr($text, 0, $max);
        }

        return $text;
    }

    public static function go(string $attrs): string
    {
        if (! preg_match('/(?:^|\s)data-go\s*=\s*"([^"]*)"/i', $attrs, $m)) {
            return '';
        }

        return html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    /** @param array<string, mixed> $node */
    public static function hasClass(array $node, string $class): bool
    {
        if (! isset($node['attrs']) || ! preg_match('/(?:^|\s)class\s*=\s*"([^"]*)"/i', $node['attrs'], $m)) {
            return false;
        }

        return in_array($class, preg_split('/\s+/', $m[1], -1, PREG_SPLIT_NO_EMPTY), true);
    }

    /**
     * @param  array<string, mixed>  $node
     * @param  callable(array<string, mixed>): bool  $pred
     * @return array<string, mixed>|null
     */
    public static function find(array $node, callable $pred): ?array
    {
        foreach ($node['kids'] ?? [] as $k) {
            if (! is_array($k)) {
                continue;
            }
            if (isset($k['attrs']) && ! ($k['bad'] ?? false) && $pred($k)) {
                return $k;
            }
            if (isset($k['kids']) && ($found = self::find($k, $pred)) !== null) {
                return $found;
            }
        }

        return null;
    }
}
