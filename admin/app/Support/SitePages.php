<?php

namespace App\Support;

use App\Models\Page;
use App\Models\PageBlock;

/** A site page added in the admin. It stays on the site until it is removed. */
class SitePages
{
    public static function label(Page $page): string
    {
        if (! self::is($page->slug)) {
            return ucfirst($page->slug);
        }
        $block = PageBlock::query()->where('page_id', $page->id)->where('block_key', $page->slug)->first();

        return $block?->heading() ?: 'Page';
    }

    public static function is(string $key): bool
    {
        return (bool) preg_match('/^page_[a-z0-9]+$/', $key);
    }

    /** The page people open. A heading, an optional line under it, and room for sections. */
    public static function shell(string $key, string $name, string $desc): string
    {
        $name = HtmlGrid::clean($name, 120);
        $desc = HtmlGrid::clean($desc, 200);
        if ($name === '' || ! self::is($key)) {
            throw new \InvalidArgumentException('A page needs a name.');
        }
        $p = $desc === '' ? '' : '<p>'.HtmlGrid::esc($desc).'</p>';

        return '<section class="page" data-page="'.HtmlGrid::attr($key).'">'
            .'<div class="crumb"><div class="wrap"><button class="back" data-back="home">&#8592; Back<span class="bn"> to Resources</span></button>'
            .'<span class="csep"></span><button data-go="home">Resources</button><span class="sep">›</span><span>'.HtmlGrid::esc($name).'</span></div></div>'
            .'<div class="sec"><div class="wrap"><div class="sec-h"><h2>'.HtmlGrid::esc($name).'</h2>'.$p.'</div></div></div>'
            .'</section>';
    }
}
