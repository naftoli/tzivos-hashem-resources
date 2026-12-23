<?php

namespace App\Support;

use App\Models\Upload;
use Illuminate\Support\Collection;

/**
 * Resource cards for files: the same look as a Hachayol card, with a preview picture on top.
 * A picture file uses itself as the preview. A PDF uses data-pdf-preview so the site can draw page 1.
 */
class FileCards
{
    /** image, pdf, or file — from the stored type, then the file name. */
    public static function kindOf(Upload $upload): string
    {
        $mime = strtolower((string) $upload->mime_type);
        $name = strtolower((string) $upload->original_name);
        $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        if (str_starts_with($mime, 'image/') || in_array($ext, ['jpg', 'jpeg', 'png', 'gif', 'webp'], true)) {
            return 'image';
        }
        if ($mime === 'application/pdf' || $ext === 'pdf') {
            return 'pdf';
        }

        return 'file';
    }

    /**
     * Put a preview picture on a file card that was saved without one, and point
     * an existing preview at $href. Safe to run more than once.
     */
    public static function ensurePreview(string $card, string $href, string $kind, string $title = ''): string
    {
        $preview = self::preview($href, $kind === 'image' ? 'image' : ($kind === 'pdf' || $kind === 'file' ? 'pdf' : $kind), $title);
        if (preg_match('/<img\b[^>]*\bclass="[^"]*\bcardimg\b[^"]*"[^>]*>/i', $card)) {
            return preg_replace('/<img\b[^>]*\bclass="[^"]*\bcardimg\b[^"]*"[^>]*>/i', $preview, $card, 1) ?? $card;
        }
        if (! preg_match('/<a\b[^>]*>/i', $card, $m, PREG_OFFSET_CAPTURE)) {
            return $card;
        }
        $at = $m[0][1] + strlen($m[0][0]);

        return substr($card, 0, $at).$preview.substr($card, $at);
    }

    /**
     * File cards already on the page (uploaded listing cards) get a preview if they have none.
     *
     * @param  Collection<int, Upload>  $uploads
     */
    public static function ensureUploads(string $html, Collection $uploads): string
    {
        if (! str_contains($html, 'file-card') && ! str_contains($html, 'boxfile')) {
            return $html;
        }
        $byId = $uploads->keyBy('id');

        return preg_replace_callback(
            '/<a\b[^>]*\b(?:file-card|boxfile)\b[^>]*>.*?<\/a>/s',
            function (array $m) use ($byId) {
                $card = $m[0];
                $id = preg_match('/\bdata-upload="(\d+)"/', $card, $idMatch) ? (int) $idMatch[1] : 0;
                $href = preg_match('/\bhref="([^"]*)"/', $card, $h) ? html_entity_decode($h[1], ENT_QUOTES | ENT_HTML5, 'UTF-8') : '';
                $upload = $id > 0 ? $byId->get($id) : null;
                $kind = $upload ? self::kindOf($upload) : (preg_match('/\.(jpe?g|png|gif|webp)(\?|$)/i', $href) ? 'image' : 'pdf');
                $title = $upload ? (pathinfo((string) $upload->original_name, PATHINFO_FILENAME) ?: (string) $upload->original_name) : '';
                if ($href === '' && $upload) {
                    $href = SiteApi::file($upload->id);
                }
                if ($href === '') {
                    return $card;
                }

                return self::ensurePreview($card, $href, $kind, $title);
            },
            $html
        ) ?? $html;
    }

    public static function upload(int $id, string $href, string $title, string $kind): string
    {
        $safeHref = HtmlGrid::attr($href);
        $safeTitle = HtmlGrid::esc($title);
        $preview = self::preview($href, $kind, $title);

        return '<a class="card file-card" data-upload="'.$id.'" href="'.$safeHref.'" target="_blank" rel="noopener" style="--cc:var(--gold)">'
            .'<div class="ctop"></div>'.$preview
            .'<div class="in"><div class="kick">File</div>'
            .'<div class="rw" style="padding-left:0"><span class="ribbon c-gold">'.$safeTitle.'</span></div>'
            .'<div class="foot"><span class="go">Open →</span></div></div></a>';
    }

    public static function shared(string $title, string $kick, string $img, string $go, string $pdf = ''): string
    {
        $preview = '';
        if ($img !== '') {
            $preview = '<img class="cardimg zoom" data-img="'.HtmlGrid::attr($img).'" alt="" loading="lazy">';
        } elseif ($pdf !== '') {
            $preview = '<img class="cardimg" data-pdf-preview="'.HtmlGrid::attr($pdf).'" alt="" loading="lazy">';
        }
        $open = $go !== '' ? ' data-go="'.HtmlGrid::attr($go).'"' : '';
        $pdfAttr = $pdf !== '' ? ' data-pdf="'.HtmlGrid::attr($pdf).'"' : '';

        return '<button class="card"'.$open.$pdfAttr.' style="--cc:var(--gold)">'
            .'<div class="ctop"></div>'.$preview
            .'<div class="in"><div class="kick">'.HtmlGrid::esc($kick).'</div>'
            .'<div class="rw" style="padding-left:0"><span class="ribbon c-gold">'.HtmlGrid::esc($title).'</span></div>'
            .'<div class="foot"><span class="go">Open →</span></div></div></button>';
    }

    public static function preview(string $href, string $kind, string $title): string
    {
        $safeHref = HtmlGrid::attr($href);
        $safeTitle = HtmlGrid::attr($title);
        if ($kind === 'image') {
            return '<img class="cardimg zoom" src="'.$safeHref.'" alt="'.$safeTitle.'" loading="lazy">';
        }
        if ($kind === 'pdf' || $kind === 'file') {
            return '<img class="cardimg" data-pdf-preview="'.$safeHref.'" alt="'.$safeTitle.'" loading="lazy">';
        }

        return '<img class="cardimg" alt="'.$safeTitle.'" loading="lazy">';
    }

    /** Put $cards into the page's cards grid, or add a grid when the page has none. */
    public static function insert(string $html, string $cards): string
    {
        if ($cards === '') {
            return $html;
        }
        if (preg_match('/<div class="cards"[^>]*>/', $html, $m, PREG_OFFSET_CAPTURE)) {
            $open = $m[0][1];
            $close = strpos($html, '</div>', $open);
            // cards can hold nested divs; find the matching close of this cards grid
            $close = self::matchingClose($html, $open);
            if ($close !== null) {
                return substr($html, 0, $close).$cards.substr($html, $close);
            }
        }
        $grid = '<div class="cards">'.$cards.'</div>';
        if (preg_match('/<\/div><\/div><\/section>\s*$/', $html, $m, PREG_OFFSET_CAPTURE)) {
            return substr($html, 0, $m[0][1]).$grid.substr($html, $m[0][1]);
        }
        if (str_contains($html, '</section>')) {
            return (string) preg_replace('/<\/section>(?!.*<\/section>)/s', $grid.'</section>', $html, 1);
        }

        return $html.$grid;
    }

    private static function matchingClose(string $html, int $open): ?int
    {
        $gt = strpos($html, '>', $open);
        if ($gt === false) {
            return null;
        }
        $depth = 1;
        $i = $gt + 1;
        $len = strlen($html);
        while ($i < $len && $depth > 0) {
            $nextOpen = stripos($html, '<div', $i);
            $nextClose = stripos($html, '</div>', $i);
            if ($nextClose === false) {
                return null;
            }
            if ($nextOpen !== false && $nextOpen < $nextClose) {
                $depth++;
                $i = $nextOpen + 4;
            } else {
                $depth--;
                if ($depth === 0) {
                    return $nextClose;
                }
                $i = $nextClose + 6;
            }
        }

        return null;
    }
}
