<?php

namespace App\Support;

/**
 * The 6-level Der Rebbe Ret Tzu Kinder / The Rebbe Speaks to Children library,
 * and the Y/E sicha IDs that belong on feature spreads.
 */
class SichosLibrary
{
    public const PAGE_KEY = 'sichos';

    public const HISKASHRUS_CARD = '<button class="sc" data-go="sichos"><b>Der Rebbe Ret Tzu Kinder</b><span>The Rebbe Speaks to Children — the sichos library, book by book.</span></button>';

    /** @return array<string, mixed> */
    public static function catalog(): array
    {
        return self::readJson('sichosCatalog.json');
    }

    /** @return array<string, mixed> */
    public static function features(): array
    {
        return self::readJson('featureSichos.json');
    }

    /** @return list<array<string, mixed>> */
    public static function books(): array
    {
        $books = self::catalog()['books'] ?? [];

        return is_array($books) ? array_values($books) : [];
    }

    /** @return array<string, mixed>|null */
    public static function sicha(string $id): ?array
    {
        $id = strtoupper(trim($id));
        foreach (self::catalog()['sichos'] ?? [] as $row) {
            if (! is_array($row)) {
                continue;
            }
            if (($row['yid'] ?? '') === $id || ($row['eid'] ?? '') === $id) {
                return $row;
            }
        }

        return null;
    }

    public static function englishIdFor(string $yiddishId): string
    {
        $id = strtoupper(trim($yiddishId));

        return preg_match('/^Y\d+$/', $id) ? 'E'.substr($id, 1) : '';
    }

    /**
     * Yiddish IDs named in a Features-tab cell. Cells that do not start with Y or E are skipped.
     *
     * @return list<string>
     */
    public static function yiddishIdsFromCell(string $cell): array
    {
        $cell = trim($cell);
        if ($cell === '' || ! preg_match('/[YE]/i', $cell)) {
            return [];
        }
        if (! preg_match_all('/[YE]\d+/i', $cell, $m)) {
            return [];
        }
        $out = [];
        foreach ($m[0] as $raw) {
            $id = strtoupper($raw);
            $yid = str_starts_with($id, 'E') ? 'Y'.substr($id, 1) : $id;
            if (! in_array($yid, $out, true)) {
                $out[] = $yid;
            }
        }

        return $out;
    }

    public static function cellStartsWithId(string $cell): bool
    {
        return (bool) preg_match('/^\s*[YE]\d+/i', $cell);
    }

    /** @return list<array<string, mixed>> */
    public static function featureSichosFor(string $pageId): array
    {
        $pages = self::features()['pages'] ?? [];
        $rows = is_array($pages) ? ($pages[$pageId] ?? $pages[HiskashrusYomTov::originalOf($pageId) ?? ''] ?? []) : [];

        return is_array($rows) ? array_values($rows) : [];
    }

    /** The name the PDF has in public/sichos, from the name an older page uses. The same as sichosPdf.ts on the site. */
    public static function fileName(string $name): string
    {
        $name = preg_replace('/^DRRTK vol\.?\s*(\d+)(?:,\s*p\.|\s+p)\s*/i', 'DRRTK vol $1 - p ', $name) ?? $name;

        return $name === 'Likkutei Sichos vol. 3, p. 823-827.pdf' ? 'Likkutei Sichos vol. 3, p. 827-830.pdf' : $name;
    }

    public static function hiskashrusHtml(string $html): string
    {
        if (str_contains($html, 'data-go="sichos"')) {
            return $html;
        }
        $needle = '</div></div></div></section>';
        $pos = strrpos($html, $needle);
        if ($pos === false) {
            // Edited in the admin since it was imported: put the card at the end of the page's last card grid
            $grids = HtmlGrid::grids($html, 'subgrid', 'sc');

            return $grids === [] ? $html : HtmlGrid::insert($html, $grids[count($grids) - 1], self::HISKASHRUS_CARD);
        }

        return substr($html, 0, $pos).self::HISKASHRUS_CARD.substr($html, $pos);
    }

    public static function patchStoredPages(): void
    {
        if (! \Illuminate\Support\Facades\Schema::hasTable('page_blocks')) {
            return;
        }
        $blocks = \Illuminate\Support\Facades\DB::table('page_blocks')->where('block_key', 'cHiskashrus')->get();
        foreach ($blocks as $block) {
            $next = self::hiskashrusHtml((string) $block->html);
            if ($next !== $block->html) {
                \Illuminate\Support\Facades\DB::table('page_blocks')->where('id', $block->id)->update([
                    'html' => $next,
                    'updated_at' => now(),
                ]);
            }
        }
    }

    /** @return array<string, mixed> */
    private static function readJson(string $file): array
    {
        $path = database_path('data/'.$file);
        $raw = is_file($path) ? file_get_contents($path) : false;
        $data = is_string($raw) ? json_decode($raw, true) : null;

        return is_array($data) ? $data : [];
    }
}
