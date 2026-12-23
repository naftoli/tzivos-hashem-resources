<?php

namespace App\Support;

use App\Models\PageBlock;

/**
 * Date Yoma Depagra and Campaign Yoma Depagra show the same files.
 * Built-in pictures and PDFs stay on the page they were written on; the matching
 * page gets a card that points at those same files (same image key, same PDF path).
 */
class SharedPageFiles
{
    /** The line above the name on a card that was copied from a Date page's own card. */
    private const COPIED_KICK = 'Yoma Depagra';

    private const CARD = '/<button class="card\b[^"]*"[^>]*>.*?<\/button>/s';

    /**
     * Add cards for the matching pages' files that this page does not already show, and take out shared
     * cards whose file is no longer on the page it came from.
     *
     * @param  array<string, string>  $htmlByKey  block key => html of the matching pages (this page may be in it too)
     */
    public static function apply(string $html, string $pageKey, array $htmlByKey): string
    {
        $html = EmptyCards::strip($html);
        if (! DateCampaignPages::sharesFiles($pageKey)) {
            return $html;
        }
        $sources = self::sources($pageKey, $htmlByKey);
        $html = self::dropStale($html, $pageKey, $sources);
        $shown = self::files($html, $pageKey);
        $cards = '';
        foreach ($sources as $other => $source) {
            foreach (self::files(self::dropStale($source, $other, $sources + [$pageKey => $html]), $other) as $file) {
                if ($file['go'] === $pageKey || self::alreadyShown($html.$cards, $file) || self::sameFileIn($shown, $file)) {
                    continue;
                }
                $shown[] = $file;
                $cards .= $file['upload'] > 0
                    ? FileCards::upload($file['upload'], $file['pdf'], $file['title'], 'pdf')
                    : FileCards::shared($file['title'], $file['kick'], $file['img'], $file['go'], $file['pdf']);
            }
        }

        return FileCards::insert($html, $cards);
    }

    /**
     * Show the same custom boxes (Hachana and any nested section) on every
     * matching Date / Campaign page. The box page itself stays one stored page.
     *
     * @param  array<string, string>  $htmlByKey
     */
    public static function shareBoxes(string $html, string $pageKey, array $htmlByKey): string
    {
        if (! DateCampaignPages::sharesFiles($pageKey)) {
            return $html;
        }
        foreach (DateCampaignPages::group($pageKey) as $other) {
            if ($other === $pageKey) {
                continue;
            }
            $source = $htmlByKey[$other] ?? '';
            if ($source === '') {
                continue;
            }
            foreach (Boxes::boxes($source) as $box) {
                if (self::hasBox($html, $box['key'])) {
                    continue;
                }
                try {
                    $html = Boxes::add($html, $box['key'], $box['above'], $box['name'], $box['under']);
                } catch (\InvalidArgumentException) {
                    // This page has no place for another box.
                }
            }
        }

        return $html;
    }

    public static function hasBox(string $html, string $key): bool
    {
        return str_contains($html, 'data-box="'.$key.'"') || str_contains($html, 'data-go="'.$key.'"');
    }

    /** Patch every stored Date / Campaign Yoma Depagra block. Safe to run more than once. */
    public static function patchStoredPages(): void
    {
        $blocks = PageBlock::query()->whereIn('block_key', DateCampaignPages::allKeys())->get();
        $bySite = $blocks->groupBy('site_id');
        foreach ($bySite as $siteBlocks) {
            $htmlByKey = [];
            foreach ($siteBlocks as $block) {
                $htmlByKey[$block->block_key] = EmptyCards::strip($block->html);
            }
            foreach ($siteBlocks as $block) {
                $next = self::apply($htmlByKey[$block->block_key], $block->block_key, $htmlByKey);
                if ($next !== $block->html) {
                    $block->update(['html' => $next]);
                }
            }
        }

        // Empty placeholders on other Date pages (Yom Tov and any leftover empty-card).
        // By id: each fixed page leaves this query, so paging by offset would jump over some.
        PageBlock::query()->where('html', 'like', '%empty-card%')->eachById(function (PageBlock $block) {
            $next = EmptyCards::strip($block->html);
            if ($next !== $block->html) {
                $block->update(['html' => $next]);
            }
        });
    }

    /**
     * Pictures, PDFs and other files on a Yoma Depagra page.
     *
     * @return list<array{title:string, kick:string, img:string, pdf:string, go:string, upload:int}>
     */
    public static function files(string $html, string $pageKey): array
    {
        $out = [];
        $seen = [];
        $heading = self::text(preg_match('/<h2[^>]*>(.*?)<\/h2>/s', $html, $h) ? $h[1] : '');
        // Resource cards first (for example 5 Teves on the Date page): a picture on a card opens what the card opens
        preg_match_all(self::CARD, $html, $cards);
        foreach ($cards[0] as $card) {
            $go = self::attr($card, 'data-go');
            if ($go === '' || $go === $pageKey || str_contains($card, 'data-box=')) {
                continue;   // boxes are shared on their own
            }
            $img = self::attr($card, 'data-img');
            $pdf = self::attr($card, 'data-pdf');
            $id = $img !== '' ? 'img:'.$img : 'go:'.$go.'|'.$pdf;
            if (isset($seen[$id])) {
                continue;
            }
            $seen[$id] = true;
            if ($pdf !== '') {
                $seen['pdf:'.$pdf] = true;
            }
            $title = self::cardTitle($card);
            $out[] = [
                'title' => $title !== '' ? $title : $go,
                'kick' => self::isGroupKey($pageKey, $go) ? self::kick($card) : self::COPIED_KICK,
                'img' => $img,
                'pdf' => $pdf,
                'go' => $go,
                'upload' => 0,
            ];
        }
        preg_match_all('/<img\b[^>]*\bdata-img="([^"]+)"[^>]*>/i', $html, $imgs, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);
        foreach ($imgs as $m) {
            $img = $m[1][0];
            if (isset($seen['img:'.$img])) {
                continue;
            }
            $seen['img:'.$img] = true;
            $alt = self::text(self::attr($m[0][0], 'alt'));
            $kind = str_starts_with($img, 'ydc') ? 'Comic' : (str_starts_with($img, 'ydt') ? 'Timeline' : 'File');
            $pdf = self::pdfAfter($html, $m[0][1] + strlen($m[0][0]));
            if ($pdf !== '') {
                $seen['pdf:'.$pdf] = true;
            }
            $out[] = [
                'title' => $alt !== '' ? $alt : $kind,
                'kick' => ($heading !== '' ? $heading.' · ' : 'Yoma Depagra · ').$kind,
                'img' => $img,
                'pdf' => $pdf,
                'go' => $pageKey,
                'upload' => 0,
            ];
        }
        foreach (PageFiles::list($html) as $f) {
            if ($f['kind'] !== 'file') {
                continue;
            }
            $path = html_entity_decode(substr($f['ref'], 5), ENT_QUOTES);
            if (isset($seen['pdf:'.$path])) {
                continue;
            }
            $seen['pdf:'.$path] = true;
            $ext = strtoupper(pathinfo($f['path'], PATHINFO_EXTENSION));
            $out[] = [
                'title' => pathinfo($f['path'], PATHINFO_FILENAME) ?: $ext,
                'kick' => 'Yoma Depagra · '.$ext,
                'img' => '',
                'pdf' => $path,
                'go' => $pageKey,
                'upload' => 0,
            ];
        }
        // Uploaded file cards stored on the page
        preg_match_all('/<a\b[^>]*\b(?:file-card|boxfile)\b[^>]*\bdata-upload="(\d+)"[^>]*>.*?<\/a>/s', $html, $uploads, PREG_SET_ORDER);
        foreach ($uploads as $m) {
            if (isset($seen['upload:'.$m[1]])) {
                continue;
            }
            $seen['upload:'.$m[1]] = true;
            $title = self::cardTitle($m[0]);
            $href = self::attr($m[0], 'href');
            $out[] = [
                'title' => $title !== '' ? $title : 'File',
                'kick' => 'Yoma Depagra · File',
                'img' => '',
                'pdf' => $href !== '' ? $href : SiteApi::file((int) $m[1]),
                'go' => $pageKey,
                'upload' => (int) $m[1],
            ];
        }

        return $out;
    }

    /** @param  array{title:string, kick:string, img:string, pdf:string, go:string, upload?:int}  $file */
    public static function alreadyShown(string $html, array $file): bool
    {
        if (($file['upload'] ?? 0) > 0) {
            return (bool) preg_match('/\bdata-upload="'.$file['upload'].'"|[?&](?:amp;)?file='.$file['upload'].'(?!\d)/', $html);
        }
        if ($file['img'] !== '') {
            return str_contains($html, 'data-img="'.HtmlGrid::attr($file['img']).'"');
        }
        if ($file['pdf'] !== '') {
            return str_contains($html, '"'.HtmlGrid::attr($file['pdf']).'"') || str_contains($html, '"'.$file['pdf'].'"');
        }

        return $file['go'] !== '' && str_contains($html, 'data-go="'.HtmlGrid::attr($file['go']).'"');
    }

    /**
     * One magazine page can be filed under two years (ydc10shvat for 5710, ydc10shvat-2 for 5711): the same
     * name and the same PDF. Two years that share a PDF but have different names are two files.
     *
     * @param  list<array{title:string, img:string, pdf:string}>  $shown
     * @param  array{title:string, img:string, pdf:string}  $file
     */
    private static function sameFileIn(array $shown, array $file): bool
    {
        if ($file['img'] === '' || $file['pdf'] === '') {
            return false;
        }
        foreach ($shown as $one) {
            if ($one['pdf'] === $file['pdf'] && $one['title'] === $file['title'] && self::imageName($one['img']) === self::imageName($file['img'])) {
                return true;
            }
        }

        return false;
    }

    /** ydc10shvat-2 => ydc10shvat */
    private static function imageName(string $img): string
    {
        return preg_replace('/-\d+$/', '', $img) ?? $img;
    }

    /**
     * Shared cards are saved on the page, so they have to go when their file is hidden or taken off the page it
     * came from. A page that is not in $sources is not judged.
     *
     * @param  array<string, string>  $sources
     */
    private static function dropStale(string $html, string $pageKey, array $sources): string
    {
        $kept = [];

        return preg_replace_callback(self::CARD, function (array $m) use ($pageKey, $sources, &$kept) {
            $card = $m[0];
            $go = self::attr($card, 'data-go');
            if ($go === '' || str_contains($card, 'data-box=')) {
                return $card;
            }
            $file = ['title' => self::cardTitle($card), 'kick' => '', 'img' => self::attr($card, 'data-img'), 'pdf' => self::attr($card, 'data-pdf'), 'go' => $go];
            if ($go === $pageKey) {
                return '';   // a page does not link to itself
            }
            if (! self::isGroupKey($pageKey, $go)) {
                return self::kick($card) === self::COPIED_KICK && $sources !== [] && ! self::isOwnCard($go, $sources) ? '' : $card;
            }
            if (isset($sources[$go]) && ($file['img'] !== '' || $file['pdf'] !== '') && ! self::alreadyShown($sources[$go], $file)) {
                return '';
            }
            if (self::sameFileIn($kept, $file)) {
                return '';
            }
            $kept[] = $file;

            return $card;
        }, $html) ?? $html;
    }

    /** Is there a matching page where the card for $go is its own, not a copy? @param array<string, string> $sources */
    private static function isOwnCard(string $go, array $sources): bool
    {
        foreach ($sources as $source) {
            preg_match_all(self::CARD, $source, $cards);
            foreach ($cards[0] as $card) {
                if (self::attr($card, 'data-go') === $go && self::kick($card) !== self::COPIED_KICK) {
                    return true;
                }
            }
        }

        return false;
    }

    private static function isGroupKey(string $pageKey, string $go): bool
    {
        return in_array($go, DateCampaignPages::group($pageKey), true);
    }

    /**
     * The matching pages, Campaign first: the files are on those pages, so a card opens the page that has the file.
     *
     * @param  array<string, string>  $htmlByKey
     * @return array<string, string>
     */
    private static function sources(string $pageKey, array $htmlByKey): array
    {
        $group = DateCampaignPages::group($pageKey);
        $out = [];
        foreach ([...array_slice($group, 1), $group[0]] as $other) {
            if ($other !== $pageKey && ($htmlByKey[$other] ?? '') !== '') {
                $out[$other] = $htmlByKey[$other];
            }
        }

        return $out;
    }

    /** The PDF of the picture that ends at $at: the first one after it, before the next picture. */
    private static function pdfAfter(string $html, int $at): string
    {
        $slice = substr($html, $at, 800);
        $next = strpos($slice, 'data-img=');
        if ($next !== false) {
            $slice = substr($slice, 0, $next);
        }

        return preg_match('/href=(["\'])([^"\']+\.pdf)\1/i', $slice, $m) ? html_entity_decode($m[2], ENT_QUOTES) : '';
    }

    private static function cardTitle(string $card): string
    {
        foreach (['/<span class="ribbon[^"]*">(.*?)<\/span>/s', '/<b>(.*?)<\/b>/s', '/<h[34]>(.*?)<\/h[34]>/s'] as $pattern) {
            if (preg_match($pattern, $card, $m) && self::text($m[1]) !== '') {
                return self::text($m[1]);
            }
        }

        return '';
    }

    private static function kick(string $card): string
    {
        return self::text(preg_match('/<div class="kick">(.*?)<\/div>/s', $card, $m) ? $m[1] : '');
    }

    private static function attr(string $tag, string $name): string
    {
        return preg_match('/\s'.$name.'="([^"]*)"/', $tag, $m) ? html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8') : '';
    }

    private static function text(string $html): string
    {
        return trim(html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }
}
