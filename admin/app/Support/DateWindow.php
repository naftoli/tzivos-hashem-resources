<?php

namespace App\Support;

use Illuminate\Support\Carbon;

/**
 * One From or Until moment.
 * Staff type a secular date and time, or a Hebrew date and a time.
 * Both are stored as the same instant. The form remembers which one was typed.
 */
class DateWindow
{
    public static function isClock(string $time): bool
    {
        return (bool) preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $time);
    }

    /** "Y-m-d H:i" or "Y-m-d\TH:i" in the admin time zone, stored in the app time zone. */
    public static function moment(string $value): Carbon
    {
        $value = trim(str_replace('T', ' ', $value));
        $at = Carbon::createFromFormat('Y-m-d H:i', $value, config('admin.timezone'));
        if (! $at instanceof Carbon) {
            throw new \InvalidArgumentException('Enter the date and time again.');
        }

        return $at->setTimezone(config('app.timezone'));
    }

    /**
     * The boxes to show for a saved moment. $kind is "hebrew", "secular", or a stored value left as-is.
     *
     * @return array{kind: string, date: string, secular: string, time: string, hd: ?int, hm: ?int, hy: ?int}
     */
    public static function fields(?Carbon $at, string $kind, string $emptyTime = ''): array
    {
        $local = $at instanceof Carbon ? $at->copy()->timezone(config('admin.timezone')) : null;
        $hebrew = $local ? HebrewDate::fromSecular($local->toDateString()) : [null, null, null];

        return [
            'kind' => $kind,
            'date' => $local?->toDateString() ?? '',
            'secular' => $local ? $local->format('Y-m-d\TH:i') : '',
            'time' => $local?->format('H:i') ?? $emptyTime,
            'hd' => $hebrew[0],
            'hm' => $hebrew[1],
            'hy' => $hebrew[2],
        ];
    }
}
