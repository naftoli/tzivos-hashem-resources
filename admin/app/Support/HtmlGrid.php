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
        $all = self::grids($html, $gridClass, $itemClass);

        return $all[0] ?? null;
    }

    /**
     * Every grid of this class, in page order.
     *
     * @return list<array{start:int,end:int,open:int,close:int,items:array<int,array{0:int,1:int}>,attrs:string}>
     */
    public static function grids(string $html, string $gridClass, string $itemClass): array
    {
        [$root] = HtmlLayout::tree($html);
        $nodes = [];
        self::collect($root, function (array $k) use ($gridClass) {
            return ($k['name'] ?? '') === 'div' && self::hasClass($k, $gridClass);
        }, $nodes);
        $out = [];
        foreach ($nodes as $node) {
            $parsed = self::gridFromNode($html, $node, $itemClass);
            if ($parsed !== null) {
                $out[] = $parsed;
            }
        }

        return $out;
    }

    /**
     * @param  array<string, mixed>  $node
     * @return array{start:int,end:int,open:int,close:int,items:array<int,array{0:int,1:int}>,attrs:string}|null
     */
    private static function gridFromNode(string $html, array $node, string $itemClass): ?array
    {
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
            'attrs' => (string) ($node['attrs'] ?? ''),
        ];
    }

    /**
     * The HTML of each button in the grid, or null when that grid is not in the page.
     *
     * @return list<string>|null
     */
    public static function pieces(string $html, string $gridClass, string $itemClass): ?array
    {
        $grid = self::grid($html, $gridClass, $itemClass);
        if ($grid === null) {
            return null;
        }
        $out = [];
        foreach ($grid['items'] as [$start, $end]) {
            $out[] = substr($html, $start, $end - $start);
        }

        return $out;
    }

    /**
     * @return array{start:int,end:int,open:int,close:int,items:array<int,array{0:int,1:int}>}
     */
    public static function gridOrFail(string $html, string $gridClass, string $itemClass, string $missing): array
    {
        $grid = self::grid($html, $gridClass, $itemClass);
        if ($grid === null) {
            throw new \InvalidArgumentException($missing);
        }

        return $grid;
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

    /**
     * Remove item $n. An empty grid that holds only whitespace is removed too,
     * unless $keep says to leave it.
     *
     * @param  callable(string, array{start:int,end:int,open:int,close:int,items:array<int,array{0:int,1:int}>}): bool|null  $keep
     */
    public static function removeEmpty(string $html, string $gridClass, string $itemClass, int $n, string $missing, ?callable $keep = null): string
    {
        $grid = self::grid($html, $gridClass, $itemClass);
        if ($grid === null) {
            throw new \InvalidArgumentException($missing);
        }
        $html = self::remove($html, $grid, $n);
        $left = self::grid($html, $gridClass, $itemClass);
        if ($left === null || $left['items'] !== []) {
            return $html;
        }
        $inner = substr($html, $left['open'], $left['close'] - $left['open']);
        if (trim($inner) !== '' || ($keep !== null && $keep($html, $left))) {
            return $html;
        }

        return substr($html, 0, $left['start']).substr($html, $left['end']);
    }

    /** Add an empty grid at the end of the page body when that grid is not there yet. */
    public static function ensure(string $html, string $gridClass, string $itemClass, string $emptyGrid, string $missing): string
    {
        if (self::grid($html, $gridClass, $itemClass) !== null) {
            return $html;
        }
        $at = self::wrapClose($html);
        if ($at === null) {
            throw new \InvalidArgumentException($missing);
        }

        return substr($html, 0, $at).$emptyGrid.substr($html, $at);
    }

    /** A button with a bold name and an optional line under it. */
    public static function namedButton(string $class, string $go, string $name, string $desc): string
    {
        $button = '<button class="'.$class.'" data-go="'.self::attr($go).'"><b>'.self::esc($name).'</b>';
        if ($desc !== '') {
            $button .= '<span>'.self::esc($desc).'</span>';
        }

        return $button.'</button>';
    }

    /** @return array{name:string, desc:string, go:string} */
    public static function namedItem(string $src): array
    {
        return [
            'name' => self::capture($src, '/<b>(.*?)<\/b>/s'),
            'desc' => self::capture($src, '/<span(?:\s[^>]*)?>(.*?)<\/span>/s'),
            'go' => self::buttonGo($src),
        ];
    }

    public static function typed(string $raw): string
    {
        return trim(preg_replace('/\s+/u', ' ', strip_tags($raw)) ?? '');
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

    /** The attributes of a button's opening tag, or an empty string. */
    public static function buttonAttrs(string $src): string
    {
        return preg_match('/^<button\b([^>]*)>/i', $src, $m) ? $m[1] : '';
    }

    public static function buttonGo(string $src): string
    {
        return self::go(self::buttonAttrs($src));
    }

    /** The plain text of the first match, or an empty string. */
    public static function capture(string $src, string $pattern): string
    {
        return preg_match($pattern, $src, $m) ? self::plain($m[1]) : '';
    }

    /**
     * Clean a name and a second line. A blank name, or a key that is not a page id, is refused.
     *
     * @return array{0:string,1:string}
     */
    public static function label(string $name, string $line, string $go, string $error): array
    {
        $name = self::clean($name, 120);
        $line = self::clean($line, 200);
        if ($name === '' || ! preg_match('/^[A-Za-z0-9_-]+$/', $go)) {
            throw new \InvalidArgumentException($error);
        }

        return [$name, $line];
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

    /**
     * @param  array<string, mixed>  $node
     * @param  callable(array<string, mixed>): bool  $pred
     * @param  list<array<string, mixed>>  $out
     */
    private static function collect(array $node, callable $pred, array &$out): void
    {
        foreach ($node['kids'] ?? [] as $k) {
            if (! is_array($k)) {
                continue;
            }
            if (isset($k['attrs']) && ! ($k['bad'] ?? false) && $pred($k)) {
                $out[] = $k;
            }
            if (isset($k['kids'])) {
                self::collect($k, $pred, $out);
            }
        }
    }
}
