<?php

namespace App\Support;

use App\Models\PageBlock;
use App\Models\PageBlockRevision;
use App\Models\Upload;
use Illuminate\Support\Collection;

/**
 * Custom boxes on a section or subsection. A box is a library card (accent, eyebrow, name,
 * description) that opens its own page. That page can hold nested boxes, notes,
 * and files with their own title and description. Built-in cards are left as they are.
 */
class Boxes
{
    /** Same colors as the cards already on the home page, then the other colors the site uses. */
    public const COLORS = ['navy', 'blue', 'red', 'gold', 'cyan', 'teal', 'purple', 'green'];

    /** How deep a box may be nested under a page that was already on the site. */
    public const MAX_DEPTH = 12;

    public static function isKey(string $key): bool
    {
        return StaffPages::isKind('box', $key);
    }

    /** Any section or subsection that has a card grid, or a place to add one. */
    public static function canAddOn(PageBlock $block): bool
    {
        return HtmlGrid::grid($block->html, 'tiles', 'tile') !== null
            || HtmlGrid::wrapClose($block->html) !== null;
    }

    /**
     * Custom boxes on this page, in grid order.
     *
     * @return list<array{key:string, above:string, name:string, under:string, color:string}>
     */
    public static function boxes(string $html): array
    {
        $out = [];
        foreach (self::boxCards($html) as $src) {
            $key = self::keyOf($src);
            if ($key === '') {
                continue;
            }
            $out[] = self::cardFields($src) + ['key' => $key, 'color' => self::colorOf($src)];
        }

        return $out;
    }

    /**
     * The card look this page already uses, so an added box sits in the same grid.
     *
     * @return array{grid:string, item:string, kind:string, rtl:bool, color:bool}
     */
    public static function look(string $html): array
    {
        if (preg_match('/\bdata-page="box_[a-z0-9]+"/', $html)) {
            return self::lookOf('tiles', 'tile', 'tile', $html);
        }
        if (self::hasNativeTiles($html)) {
            return self::lookOf('tiles', 'tile', 'tile', $html);
        }
        foreach ([
            ['subgrid', 'sc', 'sc'],
            ['campgrid', 'campcard', 'campcard'],
            ['rgrid', 'rc', 'rc'],
            ['cards', 'card', 'card'],
            ['catgrid', 'cat', 'cat'],
            ['sichgrid', 'sicha', 'sicha'],
        ] as [$grid, $item, $kind]) {
            if (HtmlGrid::grids($html, $grid, $item) !== []) {
                return self::lookOf($grid, $item, $kind, $html);
            }
        }

        return self::lookOf('tiles', 'tile', 'tile', $html);
    }

    /** Rewrite added boxes so they use this page's own card style and grid. */
    public static function align(string $html): string
    {
        $boxes = self::boxes($html);
        if ($boxes === []) {
            return self::dropEmptyAddedGrid($html);
        }
        $look = self::look($html);
        $ok = true;
        foreach (self::boxCards($html) as $src) {
            if (! self::cardMatches($src, $look)) {
                $ok = false;
                break;
            }
        }
        if ($ok && ! self::hasStrayBoxGrid($html, $look)) {
            return $html;
        }
        $next = $html;
        foreach ($boxes as $box) {
            $next = self::removeCard($next, $box['key']);
        }
        $next = self::dropEmptyAddedGrid($next);
        foreach ($boxes as $box) {
            $next = self::insertNew($next, $box['key'], $box['above'], $box['name'], $box['under'], $box['color']);
        }

        return $next;
    }

    /** A new card at the end of the grid. An empty grid is added when the page is allowed to have one. */
    public static function add(string $html, string $key, string $above, string $name, string $under): string
    {
        [$above, $name, $under] = self::lines($above, $name, $under);
        if (! self::isKey($key)) {
            throw new \InvalidArgumentException('A box needs a name.');
        }
        $html = self::align($html);
        foreach (self::boxes($html) as $box) {
            if ($box['key'] === $key) {
                throw new \InvalidArgumentException('That box is already on the page.');
            }
        }

        return self::insertNew($html, $key, $above, $name, $under, null);
    }

    public static function remove(string $html, string $key): string
    {
        $html = self::align($html);

        return self::dropEmptyAddedGrid(self::removeCard($html, $key));
    }

    public static function recolor(string $html, string $key, string $color): string
    {
        if (! in_array($color, self::COLORS, true)) {
            throw new \InvalidArgumentException('Choose one of the card colors.');
        }

        $html = self::align($html);
        if (! self::look($html)['color']) {
            return $html;
        }

        return self::mapCard($html, $key, function (string $src) use ($color) {
            $next = 'style="--c:var(--'.$color.')"';
            if (preg_match('/style="--c(?:c)?:var\(--[a-z]+\)"/', $src)) {
                return preg_replace('/style="--c(?:c)?:var\(--[a-z]+\)"/', $next, $src, 1) ?? $src;
            }

            return preg_replace('/^<button\b/', '<button '.$next, $src, 1) ?? $src;
        });
    }

    /** Swap a custom box with the card beside it. -1 is earlier, +1 is later. */
    public static function move(string $html, string $key, int $direction): string
    {
        $html = self::align($html);
        $look = self::look($html);
        $grid = self::gridHolding($html, $look, $key);
        $pieces = [];
        $index = null;
        foreach ($grid['items'] as $i => [$start, $end]) {
            $pieces[] = substr($html, $start, $end - $start);
            if (self::keyOf($pieces[$i]) === $key) {
                $index = $i;
            }
        }
        if ($index === null) {
            throw new \InvalidArgumentException('That box was not found.');
        }
        $next = $index + ($direction < 0 ? -1 : 1);
        if (! isset($pieces[$next])) {
            throw new \InvalidArgumentException($direction < 0 ? 'That box is already first.' : 'That box is already last.');
        }
        $gap = '';
        if (count($grid['items']) > 1) {
            $between = substr($html, $grid['items'][0][1], $grid['items'][1][0] - $grid['items'][0][1]);
            if (trim($between, " \t\n\r\f") === '') {
                $gap = $between;
            }
        }
        [$pieces[$index], $pieces[$next]] = [$pieces[$next], $pieces[$index]];

        return substr($html, 0, $grid['open']).implode($gap, $pieces).substr($html, $grid['close']);
    }

    /** The page a box opens. Breadcrumb back up, the three lines, a grid for nested boxes, and a place for files. */
    public static function pageHtml(string $key, string $above, string $name, string $under, string $parentKey, string $parentName, string $parentHtml): string
    {
        [$above, $name, $under] = self::lines($above, $name, $under);
        if (! self::isKey($key)) {
            throw new \InvalidArgumentException('A box needs a name.');
        }
        $parentName = HtmlGrid::clean($parentName, 120);
        if ($parentName === '') {
            $parentName = 'Page';
        }
        $crumb = $parentKey === 'home'
            ? PageSection::fromResources($name)
            : PageCrumb::bar($parentHtml, $parentKey, $parentName, $name);
        $after = '<div class="tiles" data-boxes></div><div class="boxfiles"></div>';

        return PageSection::page($key, $crumb, $above, $name, $under, $after);
    }

    /** @return array{above:string, name:string, under:string} */
    public static function heading(string $html): array
    {
        $sec = $html;
        // The eyebrow is its own div, so stop at the sec-h close that is followed by notes or the grid.
        if (preg_match('/<div class="sec-h">([\s\S]*?)<\/div>(?=<p class="boxnote"|<div class="tiles")/', $html, $m)) {
            $sec = $m[1];
        }

        return [
            'above' => HtmlGrid::capture($sec, '/<div class="eyebrow">(.*?)<\/div>/s'),
            'name' => HtmlGrid::capture($sec, '/<h2>(.*?)<\/h2>/s'),
            'under' => HtmlGrid::capture($sec, '/<p>(.*?)<\/p>/s'),
        ];
    }

    public static function notes(string $html): string
    {
        return HtmlGrid::capture($html, '/<p class="boxnote">(.*?)<\/p>/s');
    }

    public static function setNotes(string $html, string $notes): string
    {
        $notes = HtmlGrid::clean($notes, 2000);
        $html = preg_replace('/<p class="boxnote">.*?<\/p>/s', '', $html, 1) ?? $html;
        if ($notes === '') {
            return $html;
        }
        $piece = '<p class="boxnote">'.HtmlGrid::esc($notes).'</p>';
        $at = strpos($html, '<div class="tiles"');
        if ($at === false) {
            $at = HtmlGrid::wrapClose($html);
            if ($at === null) {
                throw new \InvalidArgumentException('This page has no place for notes.');
            }
        }

        return substr($html, 0, $at).$piece.substr($html, $at);
    }

    /**
     * Files attached to this box, in page order.
     *
     * @return list<array{id:int, title:string, description:string}>
     */
    public static function files(string $html): array
    {
        preg_match_all('/<a class="boxfile" data-upload="(\d+)"[^>]*>.*?<b>(.*?)<\/b>(?:.*?<span>(.*?)<\/span>)?.*?<\/a>/s', $html, $all, PREG_SET_ORDER);
        $out = [];
        foreach ($all as $m) {
            $out[] = [
                'id' => (int) $m[1],
                'title' => HtmlGrid::plain($m[2]),
                'description' => HtmlGrid::plain($m[3] ?? ''),
            ];
        }

        return $out;
    }

    public static function addFile(string $html, int $id, string $title, string $description, string $href, ?Upload $upload = null): string
    {
        if ($id < 1) {
            throw new \InvalidArgumentException('Choose a file.');
        }
        $title = HtmlGrid::clean($title, 120);
        $description = HtmlGrid::clean($description, 200);
        if ($title === '') {
            throw new \InvalidArgumentException('A file needs a title.');
        }
        if ($description === '') {
            $description = 'Open this file';
        }
        foreach (self::files($html) as $file) {
            if ($file['id'] === $id) {
                throw new \InvalidArgumentException('That file is already in this box.');
            }
        }
        if (! str_contains($html, 'class="boxfiles"')) {
            $at = HtmlGrid::wrapClose($html);
            if ($at === null) {
                throw new \InvalidArgumentException('This page has no place to add a file.');
            }
            $html = substr($html, 0, $at).'<div class="boxfiles"></div>'.substr($html, $at);
        }
        $kind = $upload ? FileCards::kindOf($upload) : (preg_match('/\.(jpe?g|png|gif|webp)(\?|$)/i', $href) ? 'image' : 'pdf');
        $card = '<a class="boxfile" data-upload="'.$id.'" href="'.HtmlGrid::attr($href).'">'
            .FileCards::preview($href, $kind, $title, $upload ? FileCards::extOf($upload) : '')
            .'<div class="top"></div><div class="in"><div class="sub">File</div><b>'.HtmlGrid::esc($title).'</b><span>'.HtmlGrid::esc($description).'</span></div></a>';

        return self::insertIn($html, 'boxfiles', $card);
    }

    public static function removeFile(string $html, int $id): string
    {
        $next = preg_replace('/<a class="boxfile" data-upload="'.$id.'"[^>]*>.*?<\/a>/s', '', $html, 1, $count);
        if ($next === null || $count !== 1) {
            throw new \InvalidArgumentException('That file was not found in this box.');
        }

        return $next;
    }

    /**
     * Drop files this person may not open, point the rest at siteApi.php,
     * and put a preview on cards that were saved before previews existed.
     *
     * @param  Collection<int, Upload>  $uploads
     */
    public static function presentFiles(string $html, Collection $uploads, string $role): string
    {
        if (! str_contains($html, 'class="boxfile"')) {
            return $html;
        }
        $byId = $uploads->keyBy('id');

        return preg_replace_callback(
            '/<a class="boxfile" data-upload="(\d+)"[^>]*>.*?<\/a>/s',
            function (array $m) use ($byId, $role) {
                $upload = $byId->get((int) $m[1]);
                if (! $upload || ! $upload->isApproved() || ! $upload->visibleToRole($role)) {
                    return '';
                }
                $url = SiteApi::file($upload->id);
                $href = htmlspecialchars($url, ENT_QUOTES | ENT_HTML5, 'UTF-8');
                $card = preg_replace_callback('/\bhref="[^"]*"/', fn () => 'href="'.$href.'"', $m[0], 1) ?? $m[0];
                $title = pathinfo((string) $upload->original_name, PATHINFO_FILENAME) ?: (string) $upload->original_name;

                return FileCards::ensurePreview($card, $url, FileCards::kindOf($upload), $title, FileCards::extOf($upload));
            },
            $html
        ) ?? $html;
    }

    /**
     * Add preview pictures to box file cards already stored without one.
     * Safe to run more than once. Does not copy files.
     *
     * @param  Collection<int, Upload>  $uploads
     */
    public static function patchStoredPreviews(string $html, Collection $uploads): string
    {
        if (! str_contains($html, 'class="boxfile"')) {
            return $html;
        }
        $byId = $uploads->keyBy('id');

        return preg_replace_callback(
            '/<a class="boxfile" data-upload="(\d+)"[^>]*>.*?<\/a>/s',
            function (array $m) use ($byId) {
                $upload = $byId->get((int) $m[1]);
                $href = preg_match('/\bhref="([^"]*)"/', $m[0], $h)
                    ? html_entity_decode($h[1], ENT_QUOTES | ENT_HTML5, 'UTF-8')
                    : ($upload ? SiteApi::file($upload->id) : '');
                if ($href === '') {
                    return $m[0];
                }
                $kind = $upload ? FileCards::kindOf($upload) : (preg_match('/\.(jpe?g|png|gif|webp)(\?|$)/i', $href) ? 'image' : 'pdf');
                $title = $upload ? (pathinfo((string) $upload->original_name, PATHINFO_FILENAME) ?: (string) $upload->original_name) : '';

                return FileCards::ensurePreview($m[0], $href, $kind, $title, $upload ? FileCards::extOf($upload) : '');
            },
            $html
        ) ?? $html;
    }

    /** How many boxes you pass through to reach this part. A built-in page is depth 0. */
    public static function depth(PageBlock $block): int
    {
        $n = 0;
        $current = $block;
        $seen = [];
        while (self::isKey($current->block_key) && $n < self::MAX_DEPTH) {
            if (isset($seen[$current->id])) {
                break;
            }
            $seen[$current->id] = true;
            $n++;
            $parent = self::parentBlock($current);
            if ($parent === null) {
                break;
            }
            $current = $parent;
        }

        return $n;
    }

    public static function parentBlock(PageBlock $block): ?PageBlock
    {
        if (! self::isKey($block->block_key)) {
            return null;
        }

        return PageBlock::query()
            ->where('site_id', $block->site_id)
            ->where('id', '!=', $block->id)
            ->where('html', 'like', '%data-box="'.$block->block_key.'"%')
            ->orderBy('id')
            ->first();
    }

    /**
     * Ancestor parts, outermost first, for the editor breadcrumb.
     *
     * @return list<array{name:string, url:string}>
     */
    public static function trail(PageBlock $block): array
    {
        $steps = [];
        $current = $block;
        $guard = 0;
        while ($guard++ < self::MAX_DEPTH + 2) {
            $parent = self::isKey($current->block_key) ? self::parentBlock($current) : null;
            if ($parent === null) {
                break;
            }
            array_unshift($steps, [
                'name' => self::label($parent),
                'url' => self::editorUrl($parent),
            ]);
            $current = $parent;
        }

        return $steps;
    }

    /** @return array<string, string> box key => editor address */
    public static function editorLinks(PageBlock $block): array
    {
        $keys = array_column(self::boxes($block->html), 'key');
        if ($keys === []) {
            return [];
        }
        $out = [];
        $children = PageBlock::query()->where('site_id', $block->site_id)->whereIn('block_key', $keys)->with('page:id,slug')->get();
        foreach ($children as $child) {
            $out[$child->block_key] = self::editorUrl($child);
        }

        return $out;
    }

    /**
     * Keep a box card and the page it opens saying the same three lines,
     * and keep breadcrumbs that name it up to date.
     */
    public static function sync(PageBlock $block, ?int $userId): void
    {
        if (self::isKey($block->block_key)) {
            self::syncCardFromPage($block, $userId);
        }
        self::syncPagesFromCards($block, $userId);
    }

    public static function editorUrl(PageBlock $block): string
    {
        $block->loadMissing('page:id,slug');

        return route('admin.pages.block', ['page' => $block->page->slug, 'block' => $block->id]);
    }

    public static function label(PageBlock $block): string
    {
        if ($block->block_key === 'home') {
            return 'Home';
        }

        return $block->heading() ?: 'Page';
    }

    /** @return array{0:string,1:string,2:string} */
    private static function lines(string $above, string $name, string $under): array
    {
        $above = HtmlGrid::clean($above, 120);
        $name = HtmlGrid::clean($name, 120);
        $under = HtmlGrid::clean($under, 200);
        if ($name === '') {
            throw new \InvalidArgumentException('A box needs a name.');
        }
        if ($above === '') {
            $above = 'Box';
        }
        if ($under === '') {
            $under = 'Add a line';
        }

        return [$above, $name, $under];
    }

    private static function insertNew(string $html, string $key, string $above, string $name, string $under, ?string $color): string
    {
        $html = self::ensureGrid($html);
        $look = self::look($html);
        $grid = self::targetGrid($html, $look);
        $color = $color && in_array($color, self::COLORS, true)
            ? $color
            : self::COLORS[count($grid['items']) % count(self::COLORS)];

        return HtmlGrid::insert($html, $grid, self::card($look, $key, $above, $name, $under, $color));
    }

    /** @param array{grid:string, item:string, kind:string, rtl:bool, color:bool} $look */
    private static function card(array $look, string $key, string $above, string $name, string $under, string $color): string
    {
        $go = HtmlGrid::attr($key);
        $rtl = $look['rtl'] ? ' rtl' : '';
        $paint = $look['color'] ? ' style="--c:var(--'.$color.')"' : '';
        if ($look['kind'] === 'tile') {
            return '<button class="tile" data-go="'.$go.'" data-box="'.$go.'"'.$paint.'>'
                .'<div class="top"></div><div class="in">'
                .'<div class="sub">'.HtmlGrid::esc($above).'</div>'
                .'<h3>'.HtmlGrid::esc($name).'</h3>'
                .'<p>'.HtmlGrid::esc($under).'</p>'
                .'</div></button>';
        }
        if ($look['kind'] === 'campcard') {
            return '<button class="campcard" data-go="'.$go.'" data-box="'.$go.'"'.$paint.'>'
                .'<span class="cc-emb"></span><span class="cc-body">'
                .'<span class="cc-name">'.HtmlGrid::esc($name).'</span>'
                .'<span class="cc-desc">'.HtmlGrid::esc($under).'</span>'
                .'</span></button>';
        }
        if ($look['kind'] === 'card') {
            $paint = $look['color'] ? ' style="--cc:var(--'.$color.')"' : '';

            return '<button class="card" data-go="'.$go.'" data-box="'.$go.'"'.$paint.'>'
                .'<div class="ctop"></div><div class="in">'
                .'<div class="kick">'.HtmlGrid::esc($above).'</div>'
                .'<b>'.HtmlGrid::esc($name).'</b>'
                .'<span>'.HtmlGrid::esc($under).'</span>'
                .'</div></button>';
        }

        return '<button class="'.$look['item'].$rtl.'" data-go="'.$go.'" data-box="'.$go.'">'
            .'<b>'.HtmlGrid::esc($name).'</b>'
            .'<span>'.HtmlGrid::esc($under).'</span>'
            .'</button>';
    }

    /**
     * A built-in page that gained a boxes grid keeps that grid only while a box
     * is still on it. A box page keeps its empty grid so another box can be added.
     */
    private static function dropEmptyAddedGrid(string $html): string
    {
        if (preg_match('/\bdata-page="box_[a-z0-9]+"/', $html)) {
            return $html;
        }
        foreach ([['tiles', 'tile'], ['subgrid', 'sc'], ['campgrid', 'campcard'], ['rgrid', 'rc'], ['cards', 'card'], ['catgrid', 'cat'], ['sichgrid', 'sicha']] as [$gridClass, $itemClass]) {
            foreach (HtmlGrid::grids($html, $gridClass, $itemClass) as $grid) {
                if ($grid['items'] !== [] || ! str_contains($grid['attrs'], 'data-boxes')) {
                    continue;
                }
                $inner = substr($html, $grid['open'], $grid['close'] - $grid['open']);
                if (trim($inner) !== '') {
                    continue;
                }

                return self::dropEmptyAddedGrid(substr($html, 0, $grid['start']).substr($html, $grid['end']));
            }
        }

        return $html;
    }

    /** @return list<string> */
    private static function boxCards(string $html): array
    {
        preg_match_all('/<button\b[^>]*\bdata-box="box_[a-z0-9]+"[^>]*>.*?<\/button>/s', $html, $found);

        return $found[0] ?? [];
    }

    /** @return array{above:string, name:string, under:string} */
    private static function cardFields(string $src): array
    {
        if (str_contains($src, '<h3>')) {
            return [
                'above' => HtmlGrid::capture($src, '/<div class="sub">(.*?)<\/div>/s'),
                'name' => HtmlGrid::capture($src, '/<h3>(.*?)<\/h3>/s'),
                'under' => HtmlGrid::capture($src, '/<p>(.*?)<\/p>/s'),
            ];
        }
        if (str_contains($src, 'cc-name')) {
            return [
                'above' => 'Box',
                'name' => HtmlGrid::capture($src, '/<span class="cc-name">(.*?)<\/span>/s'),
                'under' => HtmlGrid::capture($src, '/<span class="cc-desc">(.*?)<\/span>/s'),
            ];
        }
        if (str_contains($src, 'class="kick"')) {
            return [
                'above' => HtmlGrid::capture($src, '/<div class="kick">(.*?)<\/div>/s'),
                'name' => HtmlGrid::capture($src, '/<b>(.*?)<\/b>/s'),
                'under' => HtmlGrid::capture($src, '/<span>(.*?)<\/span>/s'),
            ];
        }

        return [
            'above' => 'Box',
            'name' => HtmlGrid::capture($src, '/<b>(.*?)<\/b>/s'),
            'under' => HtmlGrid::capture($src, '/<span>(.*?)<\/span>/s'),
        ];
    }

    /** @return array{grid:string, item:string, kind:string, rtl:bool, color:bool} */
    private static function lookOf(string $grid, string $item, string $kind, string $html): array
    {
        $rtl = false;
        foreach (HtmlGrid::grids($html, $grid, $item) as $one) {
            if (preg_match('/(?:^|\s)rtl(?:\s|$)/', $one['attrs']) || str_contains($html, 'class="'.$item.' rtl"')) {
                $rtl = true;
                break;
            }
        }

        return [
            'grid' => $grid,
            'item' => $item,
            'kind' => $kind,
            'rtl' => $rtl,
            'color' => in_array($kind, ['tile', 'campcard', 'card'], true),
        ];
    }

    private static function hasNativeTiles(string $html): bool
    {
        foreach (HtmlGrid::grids($html, 'tiles', 'tile') as $grid) {
            if (str_contains($grid['attrs'], 'data-boxes')) {
                continue;
            }
            foreach ($grid['items'] as [$start, $end]) {
                if (self::keyOf(substr($html, $start, $end - $start)) === '') {
                    return true;
                }
            }
            if ($grid['items'] === []) {
                return true;
            }
        }

        return false;
    }

    /** @param array{grid:string, item:string, kind:string, rtl:bool, color:bool} $look */
    private static function cardMatches(string $src, array $look): bool
    {
        return (bool) preg_match('/\bclass="[^"]*\b'.preg_quote($look['item'], '/').'\b/', $src);
    }

    /** @param array{grid:string, item:string, kind:string, rtl:bool, color:bool} $look */
    private static function hasStrayBoxGrid(string $html, array $look): bool
    {
        if ($look['grid'] === 'tiles') {
            return false;
        }
        foreach (HtmlGrid::grids($html, 'tiles', 'tile') as $grid) {
            foreach ($grid['items'] as [$start, $end]) {
                if (self::keyOf(substr($html, $start, $end - $start)) !== '') {
                    return true;
                }
            }
        }

        return str_contains($html, 'data-boxes') && $look['grid'] !== 'tiles' && HtmlGrid::grid($html, 'tiles', 'tile') !== null;
    }

    private static function ensureGrid(string $html): string
    {
        $look = self::look($html);
        $grids = HtmlGrid::grids($html, $look['grid'], $look['item']);
        if (count($grids) === 1) {
            return $html;
        }
        if (count($grids) > 1) {
            foreach ($grids as $grid) {
                if (str_contains($grid['attrs'], 'data-boxes')) {
                    return $html;
                }
            }
        }
        $rtl = $look['rtl'] ? ' rtl' : '';
        $empty = '<div class="'.$look['grid'].$rtl.'" data-boxes></div>';
        if ($grids === []) {
            return HtmlGrid::ensure($html, $look['grid'], $look['item'], $empty, 'This page has no place to add a box.');
        }
        $last = $grids[count($grids) - 1];

        return substr($html, 0, $last['end']).$empty.substr($html, $last['end']);
    }

    /**
     * @param  array{grid:string, item:string, kind:string, rtl:bool, color:bool}  $look
     * @return array{start:int,end:int,open:int,close:int,items:array<int,array{0:int,1:int}>,attrs:string}
     */
    private static function targetGrid(string $html, array $look): array
    {
        $grids = HtmlGrid::grids($html, $look['grid'], $look['item']);
        if ($grids === []) {
            throw new \InvalidArgumentException('This page has no place to add a box.');
        }
        foreach ($grids as $grid) {
            if (str_contains($grid['attrs'], 'data-boxes')) {
                return $grid;
            }
        }

        return count($grids) === 1 ? $grids[0] : $grids[count($grids) - 1];
    }

    /**
     * @param  array{grid:string, item:string, kind:string, rtl:bool, color:bool}  $look
     * @return array{start:int,end:int,open:int,close:int,items:array<int,array{0:int,1:int}>,attrs:string}
     */
    private static function gridHolding(string $html, array $look, string $key): array
    {
        foreach (HtmlGrid::grids($html, $look['grid'], $look['item']) as $grid) {
            foreach ($grid['items'] as [$start, $end]) {
                if (self::keyOf(substr($html, $start, $end - $start)) === $key) {
                    return $grid;
                }
            }
        }

        throw new \InvalidArgumentException('That box was not found.');
    }

    private static function removeCard(string $html, string $key): string
    {
        foreach (self::boxCards($html) as $src) {
            if (self::keyOf($src) !== $key) {
                continue;
            }
            $at = strpos($html, $src);
            if ($at === false) {
                break;
            }

            return substr($html, 0, $at).substr($html, $at + strlen($src));
        }

        throw new \InvalidArgumentException('That box was not found.');
    }

    private static function keyOf(string $src): string
    {
        return preg_match('/\bdata-box="(box_[a-z0-9]+)"/', $src, $m) ? $m[1] : '';
    }

    private static function colorOf(string $src): string
    {
        if (preg_match('/--c(?:c)?:var\(--([a-z]+)\)/', $src, $m) && in_array($m[1], self::COLORS, true)) {
            return $m[1];
        }

        return self::COLORS[0];
    }

    /** @param callable(string): string $fn */
    private static function mapCard(string $html, string $key, callable $fn): string
    {
        foreach (self::boxCards($html) as $src) {
            if (self::keyOf($src) !== $key) {
                continue;
            }
            $next = $fn($src);
            if ($next === '') {
                throw new \InvalidArgumentException('That box could not be changed.');
            }
            $at = strpos($html, $src);
            if ($at === false) {
                break;
            }

            return substr($html, 0, $at).$next.substr($html, $at + strlen($src));
        }

        throw new \InvalidArgumentException('That box was not found.');
    }

    /** @deprecated Use mapCard */
    private static function mapTile(string $html, string $key, callable $fn): string
    {
        return self::mapCard($html, $key, $fn);
    }

    private static function insertIn(string $html, string $class, string $piece): string
    {
        [$root] = HtmlLayout::tree($html);
        $node = HtmlGrid::find($root, fn (array $k) => ($k['name'] ?? '') === 'div' && HtmlGrid::hasClass($k, $class) && ! ($k['bad'] ?? false));
        if ($node === null) {
            throw new \InvalidArgumentException('This page has no place to add a file.');
        }
        $slice = substr($html, $node['start'], $node['end'] - $node['start']);
        $close = strrpos($slice, '</');
        if ($close === false) {
            throw new \InvalidArgumentException('This page has no place to add a file.');
        }
        $at = $node['start'] + $close;

        return substr($html, 0, $at).$piece.substr($html, $at);
    }

    private static function syncCardFromPage(PageBlock $block, ?int $userId): void
    {
        $heading = self::heading($block->html);
        if ($heading['name'] === '') {
            return;
        }
        $parent = self::parentBlock($block);
        if ($parent !== null) {
            $current = null;
            foreach (self::boxes($parent->html) as $box) {
                if ($box['key'] === $block->block_key) {
                    $current = $box;
                    break;
                }
            }
            if ($current !== null && ($current['above'] !== $heading['above'] || $current['name'] !== $heading['name'] || $current['under'] !== $heading['under'])) {
                $above = $heading['above'] !== '' ? $heading['above'] : $current['above'];
                $under = $heading['under'] !== '' ? $heading['under'] : $current['under'];
                $next = self::setCardText($parent->html, $block->block_key, $above, $heading['name'], $under);
                self::write($parent, $next, $userId);
            }
        }
        self::renameCrumbs($block, $heading['name'], $userId);
    }

    private static function syncPagesFromCards(PageBlock $block, ?int $userId): void
    {
        foreach (self::boxes($block->html) as $box) {
            $child = PageBlock::query()->where('site_id', $block->site_id)->where('block_key', $box['key'])->first();
            if ($child === null) {
                continue;
            }
            $heading = self::heading($child->html);
            if ($heading['above'] === $box['above'] && $heading['name'] === $box['name'] && $heading['under'] === $box['under']) {
                continue;
            }
            $next = self::setHeading($child->html, $box['above'], $box['name'], $box['under']);
            if ($next === $child->html) {
                continue;
            }
            self::write($child, $next, $userId);
            $child->html = $next;
            self::renameCrumbs($child, $box['name'], $userId);
        }
    }

    private static function setCardText(string $html, string $key, string $above, string $name, string $under): string
    {
        return self::mapCard($html, $key, function (string $src) use ($above, $name, $under) {
            if (str_contains($src, '<h3>')) {
                $src = self::replaceFirst($src, '/<div class="sub">(.*?)<\/div>/s', '<div class="sub">'.HtmlGrid::esc($above).'</div>');
                $src = self::replaceFirst($src, '/<h3>(.*?)<\/h3>/s', '<h3>'.HtmlGrid::esc($name).'</h3>');

                return self::replaceFirst($src, '/<p>(.*?)<\/p>/s', '<p>'.HtmlGrid::esc($under).'</p>');
            }
            if (str_contains($src, 'cc-name')) {
                $src = self::replaceFirst($src, '/<span class="cc-name">(.*?)<\/span>/s', '<span class="cc-name">'.HtmlGrid::esc($name).'</span>');

                return self::replaceFirst($src, '/<span class="cc-desc">(.*?)<\/span>/s', '<span class="cc-desc">'.HtmlGrid::esc($under).'</span>');
            }
            if (str_contains($src, 'class="kick"')) {
                $src = self::replaceFirst($src, '/<div class="kick">(.*?)<\/div>/s', '<div class="kick">'.HtmlGrid::esc($above).'</div>');
            }
            $src = self::replaceFirst($src, '/<b>(.*?)<\/b>/s', '<b>'.HtmlGrid::esc($name).'</b>');

            return self::replaceFirst($src, '/<span>(.*?)<\/span>/s', '<span>'.HtmlGrid::esc($under).'</span>');
        });
    }

    private static function setHeading(string $html, string $above, string $name, string $under): string
    {
        $html = self::replaceFirst($html, '/<div class="eyebrow">(.*?)<\/div>/s', '<div class="eyebrow">'.HtmlGrid::esc($above).'</div>');
        $html = self::replaceFirst($html, '/<h2>(.*?)<\/h2>/s', '<h2>'.HtmlGrid::esc($name).'</h2>');
        $html = self::replaceFirst($html, '/<p>(.*?)<\/p>/s', '<p>'.HtmlGrid::esc($under).'</p>');

        return self::replaceFirst($html, '/<span>([^<]*)<\/span>\s*<\/div><\/div>/', '<span>'.HtmlGrid::esc($name).'</span></div></div>');
    }

    private static function renameCrumbs(PageBlock $block, string $name, ?int $userId): void
    {
        if ($name === '' || ! self::isKey($block->block_key)) {
            return;
        }
        $key = $block->block_key;
        $blocks = PageBlock::query()
            ->where('site_id', $block->site_id)
            ->where('id', '!=', $block->id)
            ->where(function ($q) use ($key) {
                $q->where('html', 'like', '%data-go="'.$key.'"%')
                    ->orWhere('html', 'like', '%data-back="'.$key.'"%');
            })
            ->get();
        foreach ($blocks as $other) {
            $next = self::renameIn($other->html, $key, $name);
            self::write($other, $next, $userId);
        }
    }

    private static function renameIn(string $html, string $key, string $name): string
    {
        $quoted = preg_quote($key, '/');
        $safe = HtmlGrid::esc($name);
        $html = preg_replace_callback(
            '/(<button data-go="'.$quoted.'">)(.*?)(<\/button>)/s',
            fn (array $m) => $m[1].$safe.$m[3],
            $html
        ) ?? $html;

        return preg_replace_callback(
            '/(<button class="back" data-back="'.$quoted.'">.*? to )(.*?)(<\/span><\/button>)/s',
            fn (array $m) => $m[1].$safe.$m[3],
            $html,
            1
        ) ?? $html;
    }

    private static function replaceFirst(string $html, string $pattern, string $with): string
    {
        $done = false;
        $out = preg_replace_callback($pattern, function (array $m) use ($with, &$done) {
            if ($done) {
                return $m[0];
            }
            $done = true;

            return $with;
        }, $html, 1);

        return $out ?? $html;
    }

    private static function write(PageBlock $block, string $html, ?int $userId): void
    {
        if ($html === $block->html) {
            return;
        }
        PageBlockRevision::record($block, $block->html, $userId);
        $block->update(['html' => $html, 'edited_at' => now(), 'edited_by' => $userId]);
    }
}
