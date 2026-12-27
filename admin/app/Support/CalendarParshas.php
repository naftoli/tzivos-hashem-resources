<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * The weeks of the 5787 calendar (Full Year and the month pages) that had no Parsha:
 * no name on Shabbos, and days that did not open the Parsha's page like in every other week.
 */
class CalendarParshas
{
    /** Parsha page => [Hebrew name, its days as in data-hd, Sunday to Shabbos]. */
    public const WEEKS = [
        'dpHaazinu' => ['הַאֲזִינוּ', ['Tishrei-2', 'Tishrei-3', 'Tishrei-4', 'Tishrei-5', 'Tishrei-6', 'Tishrei-7', 'Tishrei-8']],
        'dpVaeira' => ['וָאֵרָא', ['Teves-24', 'Teves-25', 'Teves-26', 'Teves-27', 'Teves-28', 'Teves-29', 'Shevat-1']],
        'dpBehaaloscha' => ['בְּהַעֲלֹתְךָ', ['Sivan-15', 'Sivan-16', 'Sivan-17', 'Sivan-18', 'Sivan-19', 'Sivan-20', 'Sivan-21']],
        'dpMatosMasei' => ['מַטּוֹת־מַסְעֵי', ['Tammuz-20', 'Tammuz-21', 'Tammuz-22', 'Tammuz-23', 'Tammuz-24', 'Tammuz-25', 'Tammuz-26']],
        'dpVaeschanan' => ['וָאֶתְחַנַּן', ['Av-5', 'Av-6', 'Av-7', 'Av-8', 'Av-9', 'Av-10', 'Av-11']],
        'dpReeh' => ['רְאֵה', ['Av-19', 'Av-20', 'Av-21', 'Av-22', 'Av-23', 'Av-24', 'Av-25']],
    ];

    /** Changes only these days, and only what they are missing, so other edits made in the admin stay. */
    public static function html(string $html): string
    {
        if (! str_contains($html, 'data-hd="')) {
            return $html;
        }
        foreach (self::WEEKS as $go => [$name, $days]) {
            foreach ($days as $day) {
                $html = self::link($html, $day, $go);
            }
            $html = self::name($html, $days[6], $name);
        }

        return $html;
    }

    /** Live databases that already imported the calendar pages. Never throws. */
    public static function patchStoredPages(): void
    {
        try {
            if (! Schema::hasTable('page_blocks') || ! Schema::hasColumn('page_blocks', 'html')) {
                return;
            }
            $calendars = DB::table('page_blocks')->where('block_key', 'dYear')->orWhere('block_key', 'like', 'dm%')->get(['id', 'html']);
            foreach ($calendars as $block) {
                $html = (string) $block->html;
                $next = self::html($html);
                if ($next !== $html) {
                    DB::table('page_blocks')->where('id', $block->id)->update(['html' => $next, 'updated_at' => now()]);
                }
            }
        } catch (Throwable $e) {
            report($e);
        }
    }

    /** A plain day becomes a button to the Parsha's page. A day that is already a button is left alone. */
    private static function link(string $html, string $day, string $go): string
    {
        return preg_replace_callback(
            '~<div class="(d(?: oom)?)" data-hd="'.preg_quote($day, '~').'">((?:[^<]++|<(?!/?div\b)|<div\b[^>]*+>(?2)</div>)*+)</div>~u',
            function (array $m) use ($day, $go) {
                $label = preg_match('~<span class="hh">([^<]*)</span><span class="gg">([^<]*)</span>~u', $m[2], $date)
                    ? ' aria-label="'.$date[1].' '.$date[2].'"'
                    : '';

                return '<button class="'.$m[1].' db" data-hd="'.$day.'" data-go="'.$go.'"'.$label.'>'.$m[2].'</button>';
            },
            $html,
        ) ?? $html;
    }

    /** The name goes under the date, after Rosh Chodesh when it is that too. */
    private static function name(string $html, string $shabbos, string $name): string
    {
        return preg_replace(
            '~<button class="d[^>]* data-hd="'.preg_quote($shabbos, '~').'"[^>]*><div class="dtop">(?:(?!</div>).)*+</div>(?:<div class="drc">[^<]*</div>)?+(?!<div class="dpar">)~u',
            '$0<div class="dpar">'.$name.'</div>',
            $html,
        ) ?? $html;
    }
}
