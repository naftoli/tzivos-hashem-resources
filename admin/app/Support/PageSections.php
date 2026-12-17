<?php

namespace App\Support;

/**
 * Sections added inside a page from the editor: text, files, or a categories grid.
 * Only these sections can be removed. The rest of the page is copied through.
 */
class PageSections
{
    public const KINDS = [
        'text' => 'Text',
        'files' => 'Files',
        'cards' => 'Categories',
    ];

    /**
     * @return array<int, array{id:string, kind:string, title:string, body:string}>
     */
    public static function list(string $html): array
    {
        [$root] = HtmlLayout::tree($html);
        $out = [];
        self::walk($root, $html, $out);

        return $out;
    }

    public static function hasCategories(string $html): bool
    {
        if (HtmlGrid::grid($html, 'catgrid', 'cat') !== null) {
            return true;
        }
        foreach (self::list($html) as $section) {
            if ($section['kind'] === 'cards') {
                return true;
            }
        }

        return false;
    }

    public static function add(string $html, string $id, string $kind, string $title, string $body): string
    {
        if (! isset(self::KINDS[$kind]) || ! preg_match('/^sec_[a-z0-9]+$/', $id)) {
            throw new \InvalidArgumentException('Choose text, files, or categories.');
        }
        $title = HtmlGrid::clean($title, 120);
        $body = HtmlGrid::clean($body, 400);
        if ($title === '') {
            throw new \InvalidArgumentException('A section needs a heading.');
        }
        if ($kind === 'cards' && self::hasCategories($html)) {
            throw new \InvalidArgumentException('This page already has categories. Add the next one there.');
        }
        foreach (self::list($html) as $section) {
            if ($section['id'] === $id) {
                throw new \InvalidArgumentException('That section is already on the page.');
            }
        }
        $at = HtmlGrid::wrapClose($html);
        if ($at === null) {
            throw new \InvalidArgumentException('This page has no place to add a section.');
        }

        return substr($html, 0, $at).self::html($id, $kind, $title, $body).substr($html, $at);
    }

    public static function remove(string $html, string $id): string
    {
        [$root] = HtmlLayout::tree($html);
        $node = self::find($root, $id);
        if ($node === null) {
            throw new \InvalidArgumentException('That section was not found.');
        }

        return substr($html, 0, $node['start']).substr($html, $node['end']);
    }

    /** @param array<string, mixed> $root @param array<int, array{id:string, kind:string, title:string, body:string}> $out */
    private static function walk(array $root, string $html, array &$out): void
    {
        foreach ($root['kids'] ?? [] as $k) {
            if (! is_array($k) || ! isset($k['attrs'])) {
                continue;
            }
            if (($k['name'] ?? '') === 'div' && ! ($k['bad'] ?? false) && HtmlGrid::hasClass($k, 'staff-section')) {
                $out[] = self::read($html, $k);

                continue;
            }
            if (isset($k['kids'])) {
                self::walk($k, $html, $out);
            }
        }
    }

    /**
     * @param  array<string, mixed>  $node
     * @return array{id:string, kind:string, title:string, body:string}
     */
    private static function read(string $html, array $node): array
    {
        $slice = substr($html, $node['start'], $node['end'] - $node['start']);

        return [
            'id' => self::attr($node['attrs'], 'data-id'),
            'kind' => self::attr($node['attrs'], 'data-kind'),
            'title' => preg_match('/<h2>(.*?)<\/h2>/s', $slice, $m) ? HtmlGrid::plain($m[1]) : '',
            'body' => preg_match('/<p>(.*?)<\/p>/s', $slice, $m) ? HtmlGrid::plain($m[1]) : '',
        ];
    }

    /** @param array<string, mixed> $node @return array<string, mixed>|null */
    private static function find(array $node, string $id): ?array
    {
        foreach ($node['kids'] ?? [] as $k) {
            if (! is_array($k)) {
                continue;
            }
            if (($k['name'] ?? '') === 'div' && isset($k['attrs']) && ! ($k['bad'] ?? false) && HtmlGrid::hasClass($k, 'staff-section') && self::attr($k['attrs'], 'data-id') === $id) {
                return $k;
            }
            if (isset($k['kids']) && ($found = self::find($k, $id)) !== null) {
                return $found;
            }
        }

        return null;
    }

    private static function attr(string $attrs, string $name): string
    {
        if (! preg_match('/(?:^|\s)'.preg_quote($name, '/').'\s*=\s*"([^"]*)"/i', $attrs, $m)) {
            return '';
        }

        return html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    private static function html(string $id, string $kind, string $title, string $body): string
    {
        $inner = '<div class="sec-h"><h2>'.HtmlGrid::esc($title).'</h2>';
        if ($body !== '') {
            $inner .= '<p>'.HtmlGrid::esc($body).'</p>';
        }
        $inner .= '</div>';
        if ($kind === 'files') {
            $inner .= '<div class="imgbtns"></div>';
        } elseif ($kind === 'cards') {
            $inner .= '<div class="catgrid"></div>';
        }

        return '<div class="staff-section" data-kind="'.HtmlGrid::attr($kind).'" data-id="'.HtmlGrid::attr($id).'">'.$inner.'</div>';
    }
}
