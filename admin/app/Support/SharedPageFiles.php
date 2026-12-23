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
    /**
     * Add cards for counterpart files that this page does not already show.
     *
     * @param  array<string, string>  $htmlByKey  block key => html, including this page
     */
    public static function apply(string $html, string $pageKey, array $htmlByKey): string
    {
        $html = EmptyCards::strip($html);
        if (! DateCampaignPages::sharesFiles($pageKey)) {
            return $html;
        }
        $cards = '';
        foreach (DateCampaignPages::counterparts($pageKey) as $other) {
            $source = $htmlByKey[$other] ?? '';
            if ($source === '') {
                continue;
            }
            foreach (self::files($source, $other) as $file) {
                if (self::alreadyShown($html.$cards, $file)) {
                    continue;
                }
                $cards .= FileCards::shared($file['title'], $file['kick'], $file['img'], $file['go'], $file['pdf']);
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

        // Empty placeholders on other Date pages (Yom Tov and any leftover empty-card)
        PageBlock::query()->where('html', 'like', '%empty-card%')->orderBy('id')->each(function (PageBlock $block) {
            $next = EmptyCards::strip($block->html);
            if ($next !== $block->html) {
                $block->update(['html' => $next]);
            }
        });
    }

    /**
     * Pictures and PDFs on a Yoma Depagra page.
     *
     * @return list<array{title:string, kick:string, img:string, pdf:string, go:string}>
     */
    public static function files(string $html, string $pageKey): array
    {
        $out = [];
        $seen = [];
        $heading = preg_match('/<h2>(.*?)<\/h2>/s', $html, $h) ? trim(html_entity_decode(strip_tags($h[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8')) : '';
        preg_match_all('/<img\b[^>]*\bdata-img="([^"]+)"[^>]*>/i', $html, $imgs, PREG_SET_ORDER);
        foreach ($imgs as $m) {
            $img = $m[1];
            if (isset($seen['img:'.$img])) {
                continue;
            }
            $seen['img:'.$img] = true;
            $alt = preg_match('/\balt="([^"]*)"/', $m[0], $a) ? html_entity_decode($a[1], ENT_QUOTES | ENT_HTML5, 'UTF-8') : '';
            $kind = str_starts_with($img, 'ydc') ? 'Comic' : (str_starts_with($img, 'ydt') ? 'Timeline' : 'File');
            $pdf = self::pdfNear($html, $m[0]);
            $out[] = [
                'title' => $alt !== '' ? $alt : $kind,
                'kick' => ($heading !== '' ? $heading.' · ' : 'Yoma Depagra · ').$kind,
                'img' => $img,
                'pdf' => $pdf,
                'go' => $pageKey,
            ];
        }
        preg_match_all('/<a\b[^>]*\shref=(["\'])([^"\']+\.pdf)\1[^>]*>/i', $html, $pdfs, PREG_SET_ORDER);
        foreach ($pdfs as $m) {
            $pdf = html_entity_decode($m[2], ENT_QUOTES);
            if (isset($seen['pdf:'.$pdf]) || self::pdfAlreadyListed($out, $pdf)) {
                continue;
            }
            $seen['pdf:'.$pdf] = true;
            $out[] = [
                'title' => pathinfo($pdf, PATHINFO_FILENAME) ?: 'PDF',
                'kick' => 'Yoma Depagra · PDF',
                'img' => '',
                'pdf' => $pdf,
                'go' => $pageKey,
            ];
        }
        // Uploaded file cards stored on the page
        preg_match_all('/<a\b[^>]*\b(?:file-card|boxfile)\b[^>]*\bdata-upload="(\d+)"[^>]*>.*?<\/a>/s', $html, $uploads, PREG_SET_ORDER);
        foreach ($uploads as $m) {
            $id = $m[1];
            if (isset($seen['upload:'.$id])) {
                continue;
            }
            $seen['upload:'.$id] = true;
            $href = preg_match('/\bhref="([^"]+)"/', $m[0], $h) ? html_entity_decode($h[1], ENT_QUOTES | ENT_HTML5, 'UTF-8') : '';
            $title = preg_match('/<b>(.*?)<\/b>/s', $m[0], $t)
                ? trim(html_entity_decode(strip_tags($t[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8'))
                : (preg_match('/<span class="ribbon[^"]*">(.*?)<\/span>/s', $m[0], $r)
                    ? trim(html_entity_decode(strip_tags($r[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8'))
                    : 'File');
            $img = preg_match('/\bdata-img="([^"]+)"/', $m[0], $i) ? $i[1] : '';
            $out[] = [
                'title' => $title !== '' ? $title : 'File',
                'kick' => 'Yoma Depagra · File',
                'img' => $img,
                'pdf' => $href,
                'go' => $pageKey,
            ];
        }
        // Resource cards that already have a preview (for example 5 Teves on the Date page)
        preg_match_all('/<button class="card\b[^"]*"[^>]*\bdata-go="([^"]+)"[^>]*>.*?<\/button>/s', $html, $cards, PREG_SET_ORDER);
        foreach ($cards as $m) {
            if (! str_contains($m[0], 'cardimg')) {
                continue;
            }
            $go = $m[1];
            if (isset($seen['go:'.$go]) || $go === $pageKey) {
                continue;
            }
            $seen['go:'.$go] = true;
            $img = preg_match('/\bdata-img="([^"]+)"/', $m[0], $i) ? $i[1] : '';
            if ($img !== '' && isset($seen['img:'.$img])) {
                continue;
            }
            if ($img !== '') {
                $seen['img:'.$img] = true;
            }
            $title = preg_match('/<span class="ribbon[^"]*">(.*?)<\/span>/s', $m[0], $r)
                ? trim(html_entity_decode(strip_tags($r[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8'))
                : $go;
            $out[] = [
                'title' => $title !== '' ? $title : $go,
                'kick' => 'Yoma Depagra',
                'img' => $img,
                'pdf' => '',
                'go' => $go,
            ];
        }

        return $out;
    }

    /** @param  array{title:string, kick:string, img:string, pdf:string, go:string}  $file */
    public static function alreadyShown(string $html, array $file): bool
    {
        if ($file['img'] !== '' && str_contains($html, 'data-img="'.$file['img'].'"')) {
            return true;
        }
        // Two Campaign years can share a PDF path and still have different pictures.
        if ($file['img'] === '' && $file['pdf'] !== '' && str_contains($html, $file['pdf'])) {
            return true;
        }
        if ($file['go'] !== '' && str_contains($html, 'data-go="'.$file['go'].'"') && $file['img'] === '' && $file['pdf'] === '') {
            return true;
        }

        return false;
    }

    /** @param  list<array{pdf:string}>  $out */
    private static function pdfAlreadyListed(array $out, string $pdf): bool
    {
        foreach ($out as $file) {
            if ($file['pdf'] === $pdf) {
                return true;
            }
        }

        return false;
    }

    private static function pdfNear(string $html, string $imgTag): string
    {
        $at = strpos($html, $imgTag);
        if ($at === false) {
            return '';
        }
        $slice = substr($html, $at, 800);
        if (preg_match('/href=(["\'])([^"\']+\.pdf)\1/', $slice, $m)) {
            return html_entity_decode($m[2], ENT_QUOTES);
        }

        return '';
    }
}
