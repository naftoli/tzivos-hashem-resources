<?php

namespace App\Support;

/** The title the public site shows for a page: the first heading, or the page id. */
class PageHeading
{
    public static function fromHtml(string $html, string $fallback): string
    {
        if (preg_match('/<h[12][^>]*>(.*?)<\/h[12]>/is', $html, $m)) {
            $text = trim(html_entity_decode(strip_tags($m[1]), ENT_QUOTES));
            if ($text !== '') {
                return $text;
            }
        }

        return $fallback;
    }
}
