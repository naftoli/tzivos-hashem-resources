<?php

namespace App\Support;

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
}
