<?php

namespace App\Support;

/**
 * The shell of a page added in the admin: the section, the breadcrumb, and the
 * heading. Campaigns, topics, categories, Sichos, and staff pages each fill this
 * in their own way. The markup matches the pages already on the site.
 */
class PageSection
{
    public const SEP = '<span class="sep">›</span>';

    public const CSEP = '<span class="csep"></span>';

    public static function page(string $key, string $crumb, ?string $eyebrow, string $title, string $blurb, string $afterHeading = ''): string
    {
        $blurb = $blurb === '' ? '' : '<p>'.HtmlGrid::esc($blurb).'</p>';
        $eye = $eyebrow === null ? '' : '<div class="eyebrow">'.HtmlGrid::esc($eyebrow).'</div>';

        return '<section class="page" data-page="'.HtmlGrid::attr($key).'">'
            .$crumb
            .'<div class="sec"><div class="wrap"><div class="sec-h">'.$eye.'<h2>'.HtmlGrid::esc($title).'</h2>'.$blurb.'</div>'
            .$afterHeading
            .'</div></div></section>';
    }

    public static function crumb(string $inner): string
    {
        return '<div class="crumb"><div class="wrap">'.$inner.'</div></div>';
    }

    public static function back(string $key, string $label): string
    {
        return '<button class="back" data-back="'.HtmlGrid::attr($key).'">&#8592; Back<span class="bn"> to '.HtmlGrid::esc($label).'</span></button>';
    }

    public static function link(string $key, string $label): string
    {
        return '<button data-go="'.HtmlGrid::attr($key).'">'.HtmlGrid::esc($label).'</button>';
    }

    public static function here(string $label): string
    {
        return '<span>'.HtmlGrid::esc($label).'</span>';
    }

    /** Back to Resources, then Resources › the current page. */
    public static function fromResources(string $current): string
    {
        return self::crumb(self::back('home', 'Resources').self::CSEP.self::link('home', 'Resources').self::SEP.self::here($current));
    }
}
