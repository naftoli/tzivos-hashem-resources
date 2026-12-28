<?php

namespace App\Support;

use App\Models\Rally;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Rallies and their weeks. An upcoming rally becomes the Rally of the Week when its week starts in the admin time zone.
 * There is no cron job: whoever reads the rallies first in that week makes the switch.
 */
class RallySchedule
{
    /** How far back and ahead the week list goes. */
    private const WEEKS = 52;

    /**
     * Switch to every rally whose week has started, oldest first, so the latest one ends up current.
     * A rally is used once its week starts, so it never overrides one somebody picks later.
     */
    public static function applyDue(): void
    {
        try {
            $due = Rally::query()->whereNull('used_at')->where('week_of', '<=', ParshaWeeks::current())->orderBy('week_of')->get();
            if ($due->isEmpty()) {
                return;
            }
            DB::transaction(function () use ($due) {
                foreach ($due as $rally) {
                    // Two visits can get here together. Only the one that marks the rally used makes the switch.
                    $claimed = Rally::query()
                        ->whereKey($rally->id)
                        ->where('week_of', $rally->week_of)
                        ->whereNull('used_at')
                        ->update(['used_at' => ParshaWeeks::startsAt($rally->week_of)]);
                    if ($claimed) {
                        $rally->refresh()->makeCurrent();
                    }
                }
            });
        } catch (Throwable $e) {
            report($e);
        }
    }

    /**
     * Every week a rally can have, oldest first. Past weeks go back as far as the site's Parsha calendar.
     *
     * @return list<string>
     */
    public static function weeks(): array
    {
        $weeks = [];
        for ($i = -self::WEEKS; $i <= self::WEEKS; $i++) {
            $week = ParshaWeeks::add(ParshaWeeks::current(), $i);
            if ($i >= 0 || ParshaWeeks::name($week) !== '') {
                $weeks[] = $week;
            }
        }

        return $weeks;
    }

    /**
     * The week to offer for the next rally: the first one after $after that has no rally yet.
     *
     * @param  array<string, mixed>  $taken  by week
     */
    public static function nextFree(array $taken, string $after): string
    {
        do {
            $after = ParshaWeeks::add($after, 1);
        } while (isset($taken[$after]));

        return $after;
    }

    /**
     * Give each rally its week in week_of, and drop goes_live_on, the date it was scheduled for before.
     * Runs from the migration, or on the first visit when that comes first. Safe to run twice.
     */
    public static function useWeeks(): void
    {
        $dates = Schema::hasColumn('rallies', 'goes_live_on');
        if (! Schema::hasColumn('rallies', 'week_of')) {
            Schema::table('rallies', fn ($table) => $table->date('week_of')->nullable()->unique());
        } elseif (! $dates) {
            return;
        }

        $taken = array_fill_keys(DB::table('rallies')->whereNotNull('week_of')->pluck('week_of')->all(), true);
        // When two rallies fall in one week, the Rally of the Week keeps it, then the last one picked, then the first one scheduled
        $rallies = DB::table('rallies')->whereNull('week_of')
            ->where(fn ($q) => $q->whereNotNull('used_at')->when($dates, fn ($q) => $q->orWhereNotNull('goes_live_on')))
            ->orderByDesc('is_current')->orderByDesc('used_week')->when($dates, fn ($q) => $q->orderBy('goes_live_on'))->orderBy('id')
            ->get();
        foreach ($rallies as $rally) {
            $week = ParshaWeeks::containing($rally->used_at !== null
                ? Carbon::parse($rally->used_at, config('app.timezone'))->setTimezone(config('admin.timezone'))->toDateString()
                : $rally->goes_live_on);
            if (! isset($taken[$week])) {
                $taken[$week] = true;
                DB::table('rallies')->where('id', $rally->id)->update(['week_of' => $week]);
            }
        }

        if ($dates) {
            Schema::table('rallies', fn ($table) => $table->dropUnique(['goes_live_on']));
            Schema::table('rallies', fn ($table) => $table->dropColumn('goes_live_on'));
        }
    }
}
