<?php

namespace App\Support;

use Illuminate\Support\Carbon;

/**
 * The Resources site's weeks, Sunday to Shabbos in the admin time zone. A week is known by its Sunday, "Y-m-d".
 * The names come from the site's own Parsha calendar (scripts/buildParshaWeeks.mjs in the top folder).
 */
class ParshaWeeks
{
    public static function current(): string
    {
        return self::containing(now(config('admin.timezone'))->toDateString());
    }

    /** The Sunday of the week that has this date. */
    public static function containing(string $date): string
    {
        return Carbon::parse($date)->startOfWeek(Carbon::SUNDAY)->toDateString();
    }

    public static function add(string $week, int $weeks): string
    {
        return Carbon::parse($week)->addWeeks($weeks)->toDateString();
    }

    /** The moment the week starts, 12:00 AM on its Sunday, in the app time zone. */
    public static function startsAt(string $week): Carbon
    {
        return Carbon::parse($week, config('admin.timezone'))->setTimezone(config('app.timezone'));
    }

    /** @return array{english: string, hebrew: string} empty when the site's calendar does not reach that week */
    public static function names(string $week): array
    {
        static $weeks = null;
        $weeks ??= json_decode((string) file_get_contents(database_path('data/parshaWeeks.json')), true, 512, JSON_THROW_ON_ERROR);
        [$english, $hebrew] = $weeks[$week] ?? ['', ''];

        return ['english' => $english, 'hebrew' => $hebrew];
    }

    /** "שְׁמוֹת / Shemos", or '' */
    public static function name(string $week): string
    {
        return implode(' / ', array_filter([self::names($week)['hebrew'], self::names($week)['english']]));
    }

    /** "3 – 9 Jan 2027", "31 Jan – 6 Feb 2027" or "27 Dec 2026 – 2 Jan 2027" */
    public static function dates(string $week): string
    {
        $from = Carbon::parse($week);
        $to = $from->copy()->addDays(6);
        $format = match (true) {
            $from->isSameMonth($to) => 'j',
            $from->isSameYear($to) => 'j M',
            default => 'j M Y',
        };

        return $from->format($format).' – '.$to->format('j M Y');
    }

    public static function label(string $week): string
    {
        return implode(' · ', array_filter([self::name($week), self::dates($week)]));
    }
}
