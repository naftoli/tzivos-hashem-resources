<?php

namespace App\Support;

use App\Models\PageBlock;
use DOMDocument;
use DOMElement;
use DOMNode;
use DOMText;

/**
 * The English words and sentences a visitor can read. One row per distinct
 * string, in the order it first appears. File names are not included.
 */
class SiteStrings
{
    /** Visible words that live in the public site's own screens, not in a page's saved HTML. */
    public const CHROME = [
        'English',
        'This month',
        'Language',
        'Tzivos Hashem',
        "Commander\u{2019}s Resources",
        'Search the library…',
        'Search the library',
        'No matches',
        'Parshas',
        'Date',
        'Campaign',
        'TH Rally',
        'Promotions',
        'Mission Marking',
        'Daily Chitas',
        'Calendar',
        'Branches',
        'Back',
        'to Resources',
        'Resources',
        'Page not found',
        'Back to Resources',
        'Loading…',
        'Browse',
        'The whole 5787 year — every date and category, filtered and exported the way you need it.',
        'One branch among eight — but the one that closes the loop. A child reads a feature, does the mission, gets marked, and rises.',
        'Print',
        'Mission sheets, ready to hand out.',
        'Mark',
        'The grid where the platoon gets marked.',
        'Personalize',
        'Choose which missions a soldier gets.',
        'Duch',
        'Prepare and submit a Duch.',
        'Streaks',
        'Set up a streak on a task for a soldier.',
        'Couldn’t load',
        'The feed didn’t answer —',
        'open the news page',
        'instead.',
        'Loading',
        'Pulling today’s Chitas from the news feed…',
        'Choose a day',
        'Previous day',
        'Today',
        'Next day',
        'Posted',
        'Couldn’t load that day. Please try again.',
        'Today’s Chitas isn’t up yet. Please check again later.',
        'See the last one posted',
        'The Chitas for this day isn’t up yet.',
        'No Chitas was posted for this day.',
        'Soldier',
        'Was',
        'Now',
        'When',
        'Loading this month’s promotions…',
        'No promotions yet this month',
        'Couldn’t load this month’s promotions — try again in a moment.',
        'Close',
        'Download',
        'Nothing scheduled.',
        'None.',
        'Share with WhatsApp',
        'Exit',
        'Open full screen',
        'Still loading… if nothing appears,',
        'open it in a new tab',
        'Pick a tool above to open it here.',
    ];

    public static function key(string $english): string
    {
        return sha1($english);
    }

    /** @return list<string> */
    public static function forSite(int $siteId): array
    {
        $seen = [];
        $out = [];
        $add = function (string $text) use (&$seen, &$out) {
            $text = self::normalize($text);
            if (! self::keep($text) || isset($seen[$text])) {
                return;
            }
            $seen[$text] = true;
            $out[] = $text;
        };
        foreach (self::CHROME as $text) {
            $add($text);
        }
        $blocks = PageBlock::query()
            ->where('site_id', $siteId)
            ->orderBy('position')
            ->orderBy('id')
            ->get(['html']);
        foreach ($blocks as $block) {
            foreach (self::fromHtml($block->html) as $text) {
                $add($text);
            }
        }

        return $out;
    }

    public static function normalize(string $text): string
    {
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = str_replace(["\u{00A0}", "\u{200B}"], ' ', $text);
        $text = preg_replace('/\s+/u', ' ', $text) ?? $text;

        return trim($text);
    }

    public static function keep(string $text): bool
    {
        if ($text === '' || mb_strlen($text) > 2000) {
            return false;
        }
        if (! preg_match('/\p{Latin}/u', $text)) {
            return false;
        }
        if (preg_match('/^\d+\s+(?:features?|available)$/u', $text)) {
            return false;
        }
        if (preg_match('/^https?:\/\//i', $text)) {
            return false;
        }
        if (preg_match('/\.(pdf|png|jpe?g|gif|webp|svg|mp3|mp4|wav|zip|docx?|xlsx?|pptx?|csv|txt)$/iu', $text)) {
            return false;
        }

        return true;
    }

    /** @return list<string> */
    public static function fromHtml(string $html): array
    {
        $html = trim($html);
        if ($html === '') {
            return [];
        }
        $previous = libxml_use_internal_errors(true);
        $doc = new DOMDocument;
        $doc->loadHTML('<?xml encoding="UTF-8"><div>'.$html.'</div>', LIBXML_NOERROR | LIBXML_NOWARNING);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        $root = $doc->getElementsByTagName('div')->item(0);
        if (! $root) {
            return [];
        }
        $out = [];
        self::walk($root, $out);

        return $out;
    }

    /** @param  list<string>  $out */
    private static function walk(DOMNode $node, array &$out): void
    {
        if ($node instanceof DOMElement) {
            $tag = strtolower($node->tagName);
            if (in_array($tag, ['script', 'style', 'noscript'], true)) {
                return;
            }
            foreach (['alt', 'title', 'placeholder', 'aria-label'] as $attr) {
                if ($node->hasAttribute($attr)) {
                    $out[] = self::normalize($node->getAttribute($attr));
                }
            }
        }
        if ($node instanceof DOMText) {
            $out[] = self::normalize($node->nodeValue ?? '');

            return;
        }
        foreach ($node->childNodes as $child) {
            self::walk($child, $out);
        }
    }
}
