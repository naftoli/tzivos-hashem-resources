<?php

namespace App\Support;

use App\Models\PageBlock;
use App\Models\Site;
use App\Models\Upload;
use Illuminate\Support\Collection;

/** Pages and files the signed-in person may see, best matches first. Only whole words count, as in the site's `wholeWords.ts`. */
class SiteSearch
{
    /**
     * A query shorter than two characters matches nothing.
     *
     * @param  Collection<int, Upload>  $uploads
     * @return list<array{t: string, g: string, k: string, href: ?string}>
     */
    public static function results(Site $site, string $q, string $role, Collection $uploads): array
    {
        $q = trim($q);
        if (mb_strlen($q) < 2) {
            return [];
        }

        $pattern = self::wholeWords($q);
        $results = [];
        $scopes = FileScopes::load($site->id);
        $listed = PageBlock::query()->where('site_id', $site->id)->orderBy('position')->get(['block_key', 'html']);
        $onSite = null;
        $found = [];
        foreach ($listed as $block) {
            if (StaffPages::is($block->block_key)) {
                $onSite = StaffPages::reachable($site->id, $listed);
                break;
            }
        }
        foreach ($listed as $block) {
            if ($scopes->partIsRemoved($block->block_key) || ($onSite !== null && ! StaffPages::visible($block->block_key, $onSite))) {
                continue;
            }
            $title = PageHeading::fromHtml($block->html, $block->block_key);
            $inTitle = preg_match($pattern, $title) === 1;
            $inText = preg_match($pattern, self::text($block->html)) === 1;
            if (! $inTitle && ! $inText) {
                continue;
            }
            // A Hiskashrus copy of a Yom Tov page that is already in the results
            if (isset($found[HiskashrusYomTov::originalOf($block->block_key) ?? ''])) {
                continue;
            }
            $found[$block->block_key] = true;
            $results[] = ['rank' => $inTitle ? 0 : 1, 't' => $title, 'g' => $block->block_key, 'k' => 'Page', 'href' => null];
            if (count($results) >= 40) {
                break;
            }
        }

        foreach ($uploads as $upload) {
            if (! $upload->isApproved() || preg_match($pattern, $upload->original_name) !== 1 || ! $upload->visibleToRole($role)) {
                continue;
            }
            $results[] = [
                'rank' => 2,
                't' => $upload->original_name,
                'g' => '',
                'k' => 'File',
                'href' => SiteApi::file($upload->id),
            ];
        }

        usort($results, fn ($a, $b) => $a['rank'] <=> $b['rank'] ?: mb_strlen($a['t']) <=> mb_strlen($b['t']));
        $results = array_slice($results, 0, 20);
        foreach ($results as &$row) {
            unset($row['rank']);
        }

        return $results;
    }

    /**
     * Finds the words of the query, in English or Hebrew letters, when they are not part of a longer word:
     * `anger` is in `Anger,` and not in `danger`. A quote or apostrophe between two letters (`don't`, `חב"ד`)
     * does not end a word, but the one of `Rebbe's` does.
     */
    private static function wholeWords(string $q): string
    {
        $letter = '[\p{L}\p{N}\p{M}]';
        $quote = '["\'’׳״]';

        return "/(?<!{$letter})(?<!{$letter}{$quote})".preg_quote($q, '/')."(?!{$letter})(?!{$quote}(?!(?<=['’])s(?!{$letter})){$letter})/iu";
    }

    /** The words on the page. Tags between two letters end a word (`</p><p>`, `</b><span>`), except one italic tag (`Tzi<i>v`). */
    private static function text(string $html): string
    {
        $letter = '[\p{L}\p{N}\p{M}]';
        $tag = '<[^<>]+>';
        $spaced = preg_replace("/(?<={$letter})(?:(?!<\/?(?:i|em)\b){$tag}|{$tag}(?=<))(?=(?:{$tag})*{$letter})/iu", ' ', $html);

        return HtmlText::words($spaced ?? $html);
    }
}
