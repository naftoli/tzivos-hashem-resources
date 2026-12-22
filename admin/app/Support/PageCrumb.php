<?php

namespace App\Support;

use App\Models\PageBlock;

/** The breadcrumb bar for a page added under another page. Copies the parent's trail and adds this page. */
class PageCrumb
{
    public static function bar(string $parentHtml, string $parentKey, string $parentName, string $name): string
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

    /**
     * Page keys named by the Back button and the breadcrumb links.
     *
     * @return list<string>
     */
    public static function navKeys(string $html): array
    {
        $inner = self::inner($html);
        if ($inner === null) {
            return [];
        }
        $keys = [];
        if (preg_match_all('/\sdata-(?:back|go)="([^"]*)"/', $inner[0], $found)) {
            foreach ($found[1] as $raw) {
                $key = html_entity_decode($raw, ENT_QUOTES | ENT_HTML5, 'UTF-8');
                if ($key !== '' && ! in_array($key, $keys, true)) {
                    $keys[] = $key;
                }
            }
        }

        return $keys;
    }

    /**
     * Editor addresses for the Back button and breadcrumb links on this part.
     *
     * @return array<string, string> page key => editor address
     */
    public static function editorLinks(PageBlock $block): array
    {
        $keys = self::navKeys($block->html);
        if ($keys === []) {
            return [];
        }
        $out = [];
        $targets = PageBlock::query()
            ->where('site_id', $block->site_id)
            ->whereIn('block_key', $keys)
            ->with('page:id,slug')
            ->orderBy('id')
            ->get();
        foreach ($targets as $target) {
            if (! isset($out[$target->block_key]) && $target->page) {
                $out[$target->block_key] = Boxes::editorUrl($target);
            }
        }

        return $out;
    }

    /**
     * Text pieces inside the Back button and breadcrumb links. Those words
     * follow the pages they name, so the visual editor leaves them as buttons.
     *
     * @param  list<array{start:int,len:int}>|null  $segs
     * @return list<int>
     */
    public static function navSegmentIndexes(string $html, ?array $segs = null): array
    {
        $ranges = self::navRanges($html);
        if ($ranges === []) {
            return [];
        }
        $segs ??= HtmlText::segments($html);
        $out = [];
        foreach ($segs as $i => $s) {
            $a = $s['start'];
            $b = $s['start'] + $s['len'];
            foreach ($ranges as [$from, $to]) {
                if ($a >= $from && $b <= $to) {
                    $out[] = (int) $i;
                    break;
                }
            }
        }

        return $out;
    }

    /** Drop edits that target the Back button or a breadcrumb link. */
    public static function withoutNavChanges(string $html, array $changes): array
    {
        $locked = array_flip(self::navSegmentIndexes($html));
        foreach ($changes as $i => $_) {
            if (isset($locked[(int) $i])) {
                unset($changes[$i]);
            }
        }

        return $changes;
    }

    /** @return array{0:string,1:int}|null inner HTML of the crumb wrap, and its start offset */
    private static function inner(string $html): ?array
    {
        if (! preg_match('/<div class="crumb"><div class="wrap">/', $html, $m, PREG_OFFSET_CAPTURE)) {
            return null;
        }
        $from = $m[0][1] + strlen($m[0][0]);
        $end = strpos($html, '</div></div>', $from);
        if ($end === false) {
            return null;
        }

        return [substr($html, $from, $end - $from), $from];
    }

    /** @return list<array{0:int,1:int}> */
    private static function navRanges(string $html): array
    {
        $inner = self::inner($html);
        if ($inner === null) {
            return [];
        }
        [$slice, $from] = $inner;
        $ranges = [];
        if (preg_match_all('/<button\b[^>]*>.*?<\/button>/s', $slice, $matches, PREG_OFFSET_CAPTURE)) {
            foreach ($matches[0] as [$src, $at]) {
                $ranges[] = [$from + $at, $from + $at + strlen($src)];
            }
        }

        return $ranges;
    }
}
