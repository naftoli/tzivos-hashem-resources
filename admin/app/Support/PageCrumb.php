<?php

namespace App\Support;

/** The breadcrumb bar for a page added under another page. Copies the parent's trail and adds this page. */
class PageCrumb
{
    public static function bar(string $parentHtml, string $parentKey, string $parentName, string $name): string
    {
        $fallback = '<div class="crumb"><div class="wrap"><button class="back" data-back="'.HtmlGrid::attr($parentKey).'">&#8592; Back<span class="bn"> to '.HtmlGrid::esc($parentName).'</span></button>'
            .'<span class="csep"></span><button data-go="home">Resources</button><span class="sep">›</span>'
            .'<button data-go="'.HtmlGrid::attr($parentKey).'">'.HtmlGrid::esc($parentName).'</button><span class="sep">›</span><span>'.HtmlGrid::esc($name).'</span></div></div>';
        if (! preg_match('/<div class="crumb"><div class="wrap">(.*?)<\/div><\/div>/s', $parentHtml, $m)) {
            return $fallback;
        }
        $inner = $m[1];
        $back = '<button class="back" data-back="'.HtmlGrid::attr($parentKey).'">&#8592; Back<span class="bn"> to '.HtmlGrid::esc($parentName).'</span></button>';
        $inner = preg_replace('/<button class="back" data-back="[^"]*">.*?<\/button>/s', $back, $inner, 1, $count);
        if ($count !== 1) {
            return $fallback;
        }
        $inner = preg_replace(
            '/<span>([^<]*)<\/span>\s*$/',
            '<button data-go="'.HtmlGrid::attr($parentKey).'">$1</button><span class="sep">›</span><span>'.HtmlGrid::esc($name).'</span>',
            $inner,
            1,
            $count
        );

        return $count === 1 ? '<div class="crumb"><div class="wrap">'.$inner.'</div></div>' : $fallback;
    }
}
