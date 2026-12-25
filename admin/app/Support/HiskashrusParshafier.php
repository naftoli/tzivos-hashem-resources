<?php

namespace App\Support;

use App\Models\PageBlock;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The Parshafier 1 and The Parshafier 2, first under Hiskashrus › Sicha - Parsha.
 * Their two series pages and 78 issue pages are in database/data/parshafier.json,
 * the same as in src/data/pages/campaign.json.
 */
class HiskashrusParshafier
{
    public const HISKASHRUS = 'cHiskashrus';

    public const SERIES = ['hkT9' => 'The Parshafier 1', 'hkT10' => 'The Parshafier 2'];

    /** The Parsha Podcast 1, The Parsha Podcast 2, Orders from our General. */
    private const NEIGHBORS = ['hkT2', 'hkT3', 'hkT4'];

    /** @return array<string, string> block key => html, the series pages first */
    public static function pages(): array
    {
        return json_decode(file_get_contents(database_path('data/parshafier.json')), true, 512, JSON_THROW_ON_ERROR);
    }

    /**
     * Puts the cards that are not on the page yet at the start of Sicha - Parsha.
     *
     * @param  list<string>  $skip  series that must not get a card
     */
    public static function html(string $html, array $skip = []): string
    {
        $cards = '';
        foreach (self::SERIES as $go => $name) {
            if (! in_array($go, $skip, true) && ! str_contains($html, 'data-go="'.$go.'"')) {
                $cards .= HtmlGrid::namedButton('sc', $go, $name, '');
            }
        }
        $grids = HtmlGrid::grids($html, 'subgrid', 'sc');
        if ($cards === '' || $grids === []) {
            return $html;
        }
        $grid = self::parshaGrid($html, $grids);
        if ($grid !== null) {
            $at = $grid['items'][0][0] ?? $grid['close'];

            return substr($html, 0, $at).$cards.substr($html, $at);
        }
        $yomTov = strpos($html, HiskashrusCategories::heading(HiskashrusCategories::YOM_TOV));
        $at = $yomTov === false ? $grids[count($grids) - 1]['end'] : $yomTov;

        return substr($html, 0, $at).HiskashrusCategories::category(HiskashrusCategories::PARSHA, $cards).substr($html, $at);
    }

    /**
     * Live databases that already imported Hiskashrus. A page that is already there is not written
     * again, and a series whose page is there but whose card is not was removed by staff, so it stays off.
     */
    public static function patchStoredPages(): void
    {
        if (! Schema::hasTable('page_blocks') || ! Schema::hasColumn('page_blocks', 'html')) {
            return;
        }
        DB::transaction(function () {
            foreach (DB::table('page_blocks')->where('block_key', self::HISKASHRUS)->get() as $hiskashrus) {
                $pages = self::pages();
                $stored = PageBlock::query()->where('page_id', $hiskashrus->page_id)->whereIn('block_key', array_keys($pages))->pluck('block_key')->all();

                $html = (string) $hiskashrus->html;
                $next = self::html($html, array_values(array_intersect(array_keys(self::SERIES), $stored)));
                if ($next !== $html) {
                    DB::table('page_blocks')->where('id', $hiskashrus->id)->update(['html' => $next, 'updated_at' => now()]);
                }

                $position = (int) PageBlock::query()->where('page_id', $hiskashrus->page_id)->max('position');
                foreach (array_diff_key($pages, array_flip($stored)) as $key => $page) {
                    PageBlock::query()->create([
                        'site_id' => $hiskashrus->site_id,
                        'page_id' => $hiskashrus->page_id,
                        'block_key' => $key,
                        'position' => ++$position,
                        'html' => $page,
                    ]);
                }
            }
        });
    }

    /**
     * The cards under the Sicha - Parsha heading, or the ones with the podcasts when staff renamed it.
     *
     * @param  list<array{start:int,end:int,open:int,close:int,items:array<int,array{0:int,1:int}>,attrs:string}>  $grids
     * @return array{start:int,end:int,open:int,close:int,items:array<int,array{0:int,1:int}>,attrs:string}|null
     */
    private static function parshaGrid(string $html, array $grids): ?array
    {
        $heading = strpos($html, HiskashrusCategories::heading(HiskashrusCategories::PARSHA));
        foreach ($grids as $grid) {
            if ($heading !== false && $grid['start'] > $heading) {
                return $grid;
            }
        }
        foreach ($grids as $grid) {
            foreach ($grid['items'] as [$start, $end]) {
                if (in_array(HtmlGrid::buttonGo(substr($html, $start, $end - $start)), self::NEIGHBORS, true)) {
                    return $grid;
                }
            }
        }

        return null;
    }
}
