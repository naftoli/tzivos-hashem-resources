<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Hiskashrus sorted into Sicha - Parsha and Sicha - Yom Tov. The Yom Tov cards
 * open the tabs already on the Yom Tov campaign, so nothing is stored twice.
 */
class HiskashrusCategories
{
    public const PARSHA = 'Sicha - Parsha';

    public const YOM_TOV = 'Sicha - Yom Tov';

    /** The Parsha Podcast 1, The Parsha Podcast 2, Orders from our General. */
    private const PARSHA_CARDS = ['hkT2', 'hkT3', 'hkT4'];

    /** "Living with the Yom Tov" is the tab named Yom Tov Seasons on the Yom Tov page. */
    private const YOM_TOV_CARDS = [
        'cYomTov?tab=ytg3' => 'Fly With Me',
        'cYomTov?tab=ytg2' => 'Living with the Yom Tov',
        'cYomTov?tab=ytg5' => "Sender's Adventures",
        'cYomTov?tab=ytg4' => "Esty's Entries",
    ];

    /**
     * Moves the Parsha cards as they are, including any text staff changed. A
     * card staff removed stays off, and every other card stays where it is.
     */
    public static function html(string $html): string
    {
        if (str_contains($html, self::heading(self::PARSHA)) || str_contains($html, self::heading(self::YOM_TOV))) {
            return $html;
        }
        if (HtmlGrid::grid($html, 'subgrid', 'sc') === null) {
            return $html;
        }
        $parsha = '';
        foreach (self::PARSHA_CARDS as $go) {
            [$html, $card] = self::take($html, $go);
            $parsha .= $card;
        }
        $yomTov = '';
        foreach (self::YOM_TOV_CARDS as $go => $name) {
            $yomTov .= HtmlGrid::namedButton('sc', $go, $name, '');
        }
        $grids = HtmlGrid::grids($html, 'subgrid', 'sc');
        $end = $grids[count($grids) - 1]['end'];

        return substr($html, 0, $end)
            .($parsha === '' ? '' : self::category(self::PARSHA, $parsha))
            .self::category(self::YOM_TOV, $yomTov)
            .substr($html, $end);
    }

    /** Live databases that already imported Hiskashrus. Never throws. */
    public static function patchStoredPages(): void
    {
        try {
            if (! Schema::hasTable('page_blocks') || ! Schema::hasColumn('page_blocks', 'html')) {
                return;
            }
            foreach (DB::table('page_blocks')->where('block_key', 'cHiskashrus')->get() as $block) {
                $html = (string) ($block->html ?? '');
                $next = self::html($html);
                if ($next !== $html) {
                    DB::table('page_blocks')->where('id', $block->id)->update(['html' => $next, 'updated_at' => now()]);
                }
            }
        } catch (Throwable $e) {
            report($e);
        }
    }

    /** @return array{0:string, 1:string} The page without the card, and the card. */
    private static function take(string $html, string $go): array
    {
        foreach (HtmlGrid::grids($html, 'subgrid', 'sc') as $grid) {
            foreach ($grid['items'] as $n => [$start, $end]) {
                $card = substr($html, $start, $end - $start);
                if (HtmlGrid::buttonGo($card) === $go) {
                    return [HtmlGrid::remove($html, $grid, $n), $card];
                }
            }
        }

        return [$html, ''];
    }

    private static function category(string $name, string $cards): string
    {
        return self::heading($name).'<div class="subgrid">'.$cards.'</div>';
    }

    private static function heading(string $name): string
    {
        return '<div class="sh mt">'.$name.'</div>';
    }
}
