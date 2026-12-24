<?php

namespace App\Support;

use App\Models\Page;

/**
 * The yellow highlight box under the title of a Campaign page: an optional small
 * heading and some words. It is the same markup Biur Tefillah was printed with
 * (div.note), kept in the page's own HTML, so the site needs nothing new to show it.
 * A box saved here also gets data-callout, so it is still found after it is moved.
 */
class Callout
{
    public const MAX_HEADING = 120;

    public const MAX_BODY = 1000;

    /** Every Campaign page and everything added under one is a part of this page. */
    public static function availableOn(Page $page): bool
    {
        return $page->slug === 'campaign';
    }

    public static function canAdd(string $html): bool
    {
        return self::place($html) !== null;
    }

    /** @return array{heading:string, body:string}|null null when the page has no box */
    public static function read(string $html): ?array
    {
        $box = self::locate($html);

        return $box === null ? null : ['heading' => $box['heading'], 'body' => $box['body']];
    }

    /** Add the box under the title, or change the words of the one already there. */
    public static function set(string $html, string $heading, string $body): string
    {
        $heading = self::line($heading);
        $body = self::lines($body);
        if ($body === '') {
            throw new \InvalidArgumentException('Type the words for the highlight box.');
        }
        if (mb_strlen($heading) > self::MAX_HEADING || mb_strlen($body) > self::MAX_BODY) {
            throw new \InvalidArgumentException('Those words are too long for the highlight box.');
        }
        $box = self::locate($html);
        if ($box === null) {
            $at = self::place($html);
            if ($at === null) {
                throw new \InvalidArgumentException('This page has no place for a highlight box.');
            }

            return substr($html, 0, $at)
                .'<div class="note" data-callout>'.self::headingHtml($heading).self::bodyHtml($body).'</div>'
                .substr($html, $at);
        }
        if ($box['heading'] === $heading && $box['body'] === $body) {
            return $html;
        }
        // A part whose words did not change keeps its own code, such as a link typed in the code editor
        $inner = ($box['heading'] === $heading ? $box['headingHtml'] : self::headingHtml($heading))
            .($box['body'] === $body ? $box['bodyHtml'] : self::bodyHtml($body));
        $tag = substr($html, $box['start'], $box['open'] - $box['start']);
        if (! self::marked($tag)) {
            $tag = preg_replace('/(\sclass="[^"]*")/i', '$1 data-callout', $tag, 1) ?? $tag;
        }

        return substr($html, 0, $box['start']).$tag.$inner.substr($html, $box['close']);
    }

    public static function remove(string $html): string
    {
        $box = self::locate($html);
        if ($box === null) {
            throw new \InvalidArgumentException('This page has no highlight box.');
        }

        return substr($html, 0, $box['start']).substr($html, $box['end']);
    }

    /** Words can also be cleared in the preview. Leave no empty box, and no gap where a heading was. */
    public static function tidy(string $html): string
    {
        $box = self::locate($html);
        if ($box === null || $box['heading'] !== '') {
            return $html;
        }
        if ($box['body'] === '' && ! preg_match('/<(?:img|svg|video|audio|iframe|button)\b/i', $box['headingHtml'].$box['bodyHtml'])) {
            return self::remove($html);
        }
        if (preg_match('/^\s*<b\b[^>]*>\s*<\/b>$/i', $box['headingHtml'])) {
            return substr($html, 0, $box['open']).$box['bodyHtml'].substr($html, $box['close']);
        }

        return $html;
    }

    /**
     * @return array{start:int, end:int, open:int, close:int, heading:string, body:string, headingHtml:string, bodyHtml:string}|null
     */
    private static function locate(string $html): ?array
    {
        $wrap = self::wrap($html);
        if ($wrap === null) {
            return null;
        }
        $node = HtmlGrid::find($wrap, fn (array $k) => self::isNote($k) && self::marked($k['attrs']))
            ?? self::printed($wrap);
        if ($node === null) {
            return null;
        }
        $open = strpos($html, '>', $node['start']) + 1;
        $close = $node['start'] + strrpos(substr($html, $node['start'], $node['end'] - $node['start']), '</');
        $split = $open;
        $first = self::elements($node, true)[0] ?? null;
        if ($first !== null && $first['name'] === 'b' && ! $first['bad']) {
            $split = $first['end'];
        }
        $headingHtml = substr($html, $open, $split - $open);
        $bodyHtml = substr($html, $split, $close - $split);

        return [
            'start' => $node['start'],
            'end' => $node['end'],
            'open' => $open,
            'close' => $close,
            'heading' => self::line(HtmlGrid::plain($headingHtml)),
            'body' => self::lines(HtmlText::decode(strip_tags(
                preg_replace('/<br\b[^>]*>/i', "\n", preg_replace('/\s+/', ' ', $bodyHtml) ?? $bodyHtml) ?? $bodyHtml
            ))),
            'headingHtml' => $headingHtml,
            'bodyHtml' => $bodyHtml,
        ];
    }

    /**
     * A box the page was printed with: the note right under the title, or, if it
     * was moved, the first note with a heading. Other notes are ordinary text.
     *
     * @param  array<string, mixed>  $wrap
     * @return array<string, mixed>|null
     */
    private static function printed(array $wrap): ?array
    {
        [$siblings, $title] = self::title($wrap);
        if ($title !== null && isset($siblings[$title + 1]) && self::isNote($siblings[$title + 1])) {
            return $siblings[$title + 1];
        }
        foreach ($siblings as $node) {
            if (self::isNote($node) && (self::elements($node, true)[0]['name'] ?? '') === 'b') {
                return $node;
            }
        }

        return null;
    }

    /** Right under the title and the line below it, or the top of the page when it has no title. */
    private static function place(string $html): ?int
    {
        $wrap = self::wrap($html);
        if ($wrap === null) {
            return null;
        }
        [$siblings, $title] = self::title($wrap);

        return $title !== null ? $siblings[$title]['end'] : strpos($html, '>', $wrap['start']) + 1;
    }

    /**
     * Listing pages have a div.sec-h. Item pages have a div.item with the title in
     * div.titlerow and its chips in div.metarow.
     *
     * @param  array<string, mixed>  $wrap
     * @return array{0: list<array<string, mixed>>, 1: int|null} the title and its neighbors, and which one the box goes after
     */
    private static function title(array $wrap): array
    {
        $kids = self::elements($wrap);
        foreach ($kids as $i => $kid) {
            if (HtmlGrid::hasClass($kid, 'sec-h')) {
                return [$kids, $i];
            }
        }
        foreach ($kids as $kid) {
            if (! HtmlGrid::hasClass($kid, 'item')) {
                continue;
            }
            $inside = self::elements($kid);
            foreach ($inside as $i => $row) {
                if (HtmlGrid::hasClass($row, 'titlerow')) {
                    $next = $inside[$i + 1] ?? null;

                    return [$inside, $next !== null && HtmlGrid::hasClass($next, 'metarow') ? $i + 1 : $i];
                }
            }
        }

        return [$kids, null];
    }

    /** @return array<string, mixed>|null the page's content column */
    private static function wrap(string $html): ?array
    {
        [$root] = HtmlLayout::tree($html);
        $sec = HtmlGrid::find($root, fn (array $k) => $k['name'] === 'div' && HtmlGrid::hasClass($k, 'sec'));

        return $sec === null ? null : HtmlGrid::find($sec, fn (array $k) => $k['name'] === 'div' && HtmlGrid::hasClass($k, 'wrap'));
    }

    /**
     * @param  array<string, mixed>  $node
     * @return list<array<string, mixed>> its elements, and with $text its words too (spaces and comments left out)
     */
    private static function elements(array $node, bool $text = false): array
    {
        return array_values(array_filter(
            $node['kids'] ?? [],
            fn (array $k) => isset($k['attrs']) || ($text && $k['name'] === '#text'),
        ));
    }

    /** @param array<string, mixed> $node */
    private static function isNote(array $node): bool
    {
        return $node['name'] === 'div' && ! $node['bad'] && HtmlGrid::hasClass($node, 'note');
    }

    private static function marked(string $tag): bool
    {
        return (bool) preg_match('/\sdata-callout(?=[\s=>\/]|$)/i', $tag);
    }

    private static function headingHtml(string $heading): string
    {
        return $heading === '' ? '' : '<b>'.HtmlGrid::esc($heading).'</b>';
    }

    private static function bodyHtml(string $body): string
    {
        return str_replace("\n", '<br>', HtmlGrid::esc($body));
    }

    private static function line(string $text): string
    {
        return trim(preg_replace('/\s+/u', ' ', $text) ?? '');
    }

    /** Line breaks are kept, with at most one blank line between paragraphs. */
    private static function lines(string $text): string
    {
        $lines = array_map(self::line(...), preg_split('/\r\n|\r|\n/', $text) ?: []);

        return trim(preg_replace('/\n{3,}/', "\n\n", implode("\n", $lines)) ?? '');
    }
}
