<?php

namespace App\Support;

/**
 * Placeholder cards that were printed on Date pages before a file was ready:
 * dashed "empty-card" boxes that say Awaiting issue / Empty, with no file behind them.
 * Real cards (a Hachayol feature, a file, a "Pages coming soon" card) stay.
 */
class EmptyCards
{
    public static function strip(string $html): string
    {
        while (preg_match('/<(div|button|a)\b[^>]*\bempty-card\b[^>]*>/i', $html, $m, PREG_OFFSET_CAPTURE)) {
            $tag = strtolower($m[1][0]);
            $start = $m[0][1];
            $end = self::endOf($html, $start, $tag);
            if ($end === null) {
                break;
            }
            $html = substr($html, 0, $start).substr($html, $end);
        }
        $html = preg_replace('/<div class="cards">\s*<\/div>/', '', $html) ?? $html;

        return $html;
    }

    /**
     * "Awaiting issue" says nothing has come in for this date. On a page that shows files it is wrong.
     * Only for what people see: the stored note is the place a new Hachayol is put into.
     */
    public static function dropWaitingNote(string $html): string
    {
        if (! preg_match('/<(?:button|a)\b[^>]*\bclass="(?:card|hachayolbar)\b/', $html)) {
            return $html;
        }

        return preg_replace('/<div class="note"><b>Awaiting issue<\/b>.*?<\/div>/s', '', $html) ?? $html;
    }

    public static function hasEmpty(string $html): bool
    {
        return str_contains($html, 'empty-card');
    }

    private static function endOf(string $html, int $start, string $tag): ?int
    {
        $openEnd = strpos($html, '>', $start);
        if ($openEnd === false) {
            return null;
        }
        $depth = 1;
        $i = $openEnd + 1;
        $len = strlen($html);
        $open = '<'.$tag;
        $close = '</'.$tag.'>';
        while ($i < $len && $depth > 0) {
            $nextOpen = stripos($html, $open, $i);
            $nextClose = stripos($html, $close, $i);
            if ($nextClose === false) {
                return null;
            }
            if ($nextOpen !== false && $nextOpen < $nextClose) {
                $after = $html[$nextOpen + strlen($open)] ?? '';
                if ($after === '>' || $after === ' ' || $after === "\n" || $after === "\t" || $after === '/') {
                    $depth++;
                }
                $i = $nextOpen + strlen($open);
            } else {
                $depth--;
                if ($depth === 0) {
                    return $nextClose + strlen($close);
                }
                $i = $nextClose + strlen($close);
            }
        }

        return null;
    }
}
