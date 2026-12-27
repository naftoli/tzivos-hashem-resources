<?php

namespace App\Support;

use App\Models\Rally;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Rallies picked ahead of time. A rally becomes the Rally of the Week when its date starts in the admin time zone.
 * There is no cron job: whoever reads the rallies first on that date makes the switch.
 */
class RallySchedule
{
    public static function today(): string
    {
        return now(config('admin.timezone'))->toDateString();
    }

    /**
     * Switch to every rally whose date has come, oldest first, so the latest one ends up current.
     * A date is used up when it is applied, so it never overrides a rally somebody picks later.
     */
    public static function applyDue(): void
    {
        try {
            $due = Rally::query()->where('goes_live_on', '<=', self::today())->orderBy('goes_live_on')->get();
            if ($due->isEmpty()) {
                return;
            }
            DB::transaction(function () use ($due) {
                foreach ($due as $rally) {
                    // Two visits can get here together. Only the one that clears the date makes the switch.
                    $claimed = Rally::query()
                        ->whereKey($rally->id)
                        ->where('goes_live_on', $rally->goes_live_on)
                        ->update(['goes_live_on' => null]);
                    if ($claimed) {
                        $rally->makeCurrent(
                            Carbon::parse($rally->goes_live_on, config('admin.timezone'))->setTimezone(config('app.timezone')),
                        );
                    }
                }
            });
        } catch (Throwable $e) {
            report($e);
        }
    }

    /**
     * The date to offer for the next rally: a week after the last scheduled one.
     *
     * @param  Collection<int, Rally>  $upcoming
     */
    public static function nextDate(Collection $upcoming): string
    {
        $last = $upcoming->max('goes_live_on');

        return $last ? Carbon::parse($last)->addWeek()->toDateString() : '';
    }
}
