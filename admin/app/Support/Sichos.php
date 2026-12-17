<?php

namespace App\Support;

/**
 * Individual Sichos under Hiskashrus · Sichos. The public list is the existing
 * Sichos page (Orders from our General). Each new entry is its own item on that
 * page, with its own page for a title, a line under it, and files. The weekly
 * cards already on that page are left as they are.
 */
class Sichos
{
    /** The page whose cards are labeled Hiskashrus · Sichos. */
    public const PAGE_KEY = 'hkT4';

    public static function isStaffKey(string $key): bool
    {
        return (bool) preg_match('/^sicha_[a-z0-9]+$/', $key);
    }

    /**
     * Entries added here. An empty list when there are none yet.
     *
     * @return array<int, array{name:string, desc:string, go:string}>
     */
    public static function entries(string $html): array
    {
        $grid = HtmlGrid::grid($html, 'sichgrid', 'sicha');
        if ($grid === null) {
            return [];
        }
        $out = [];
        foreach ($grid['items'] as [$start, $end]) {
            $src = substr($html, $start, $end - $start);
            $out[] = [
                'name' => preg_match('/<b>(.*?)<\/b>/s', $src, $m) ? HtmlGrid::plain($m[1]) : '',
                'desc' => preg_match('/<span(?:\s[^>]*)?>(.*?)<\/span>/s', $src, $m) ? HtmlGrid::plain($m[1]) : '',
                'go' => HtmlGrid::go(preg_match('/^<button\b([^>]*)>/i', $src, $m) ? $m[1] : ''),
            ];
        }

        return $out;
    }

    public static function add(string $html, string $name, string $desc, string $go): string
    {
        $name = HtmlGrid::clean($name, 120);
        $desc = HtmlGrid::clean($desc, 200);
        if ($name === '' || ! preg_match('/^[A-Za-z0-9_-]+$/', $go)) {
            throw new \InvalidArgumentException('A sicha needs a title.');
        }
        $html = self::ensureGrid($html);
        $grid = HtmlGrid::grid($html, 'sichgrid', 'sicha');
        if ($grid === null) {
            throw new \InvalidArgumentException('This page has no place to add a sicha.');
        }
        $button = '<button class="sicha" data-go="'.HtmlGrid::attr($go).'"><b>'.HtmlGrid::esc($name).'</b>';
        if ($desc !== '') {
            $button .= '<span>'.HtmlGrid::esc($desc).'</span>';
        }
        $button .= '</button>';

        return HtmlGrid::insert($html, $grid, $button);
    }

    public static function remove(string $html, int $n): string
    {
        $grid = HtmlGrid::grid($html, 'sichgrid', 'sicha');
        if ($grid === null) {
            throw new \InvalidArgumentException('That sicha was not found.');
        }
        $html = HtmlGrid::remove($html, $grid, $n);
        $left = HtmlGrid::grid($html, 'sichgrid', 'sicha');
        if ($left === null || $left['items'] !== []) {
            return $html;
        }
        $inner = substr($html, $left['open'], $left['close'] - $left['open']);
        if (trim($inner) !== '') {
            return $html;
        }

        return substr($html, 0, $left['start']).substr($html, $left['end']);
    }

    /** The page one sicha opens. */
    public static function entryPage(string $key, string $name, string $desc, string $parentHtml): string
    {
        $name = HtmlGrid::clean($name, 120);
        $desc = HtmlGrid::clean($desc, 200);
        $parentName = 'Orders from our General';
        if (preg_match('/<h2>(.*?)<\/h2>/s', $parentHtml, $m)) {
            $heading = HtmlGrid::plain($m[1]);
            if ($heading !== '') {
                $parentName = $heading;
            }
        }
        $p = $desc === '' ? '' : '<p>'.HtmlGrid::esc($desc).'</p>';

        return '<section class="page" data-page="'.HtmlGrid::attr($key).'">'
            .PageCrumb::bar($parentHtml, self::PAGE_KEY, $parentName, $name)
            .'<div class="sec"><div class="wrap"><div class="sec-h"><div class="eyebrow">Hiskashrus · Sichos</div><h2>'.HtmlGrid::esc($name).'</h2>'.$p.'</div>'
            .'</div></div></section>';
    }

    private static function ensureGrid(string $html): string
    {
        if (HtmlGrid::grid($html, 'sichgrid', 'sicha') !== null) {
            return $html;
        }
        $at = HtmlGrid::wrapClose($html);
        if ($at === null) {
            throw new \InvalidArgumentException('This page has no place to add a sicha.');
        }

        return substr($html, 0, $at).'<div class="sichgrid"></div>'.substr($html, $at);
    }
}
