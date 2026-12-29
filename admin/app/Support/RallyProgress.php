<?php

namespace App\Support;

use App\Models\Rally;
use App\Models\RallyLearner;
use App\Models\User;
use Illuminate\Support\Collection;

/** Learned / this week / missed / upcoming / not scheduled yet, for one teacher and for HQ. */
class RallyProgress
{
    public const LEARNED = 'learned';

    /** The Rally of the Week, until it is learned or another rally replaces it. */
    public const THIS_WEEK = 'this_week';

    public const MISSED = 'missed';

    /** Has a week that has not started. It is not one of the scheduled weeks to learn until then. */
    public const UPCOMING = 'upcoming';

    public const NOT_SCHEDULED = 'not_scheduled';

    public static function scheduled(Rally $rally): bool
    {
        return $rally->is_current || $rally->used_at !== null;
    }

    public static function status(Rally $rally, bool $learnt): string
    {
        if ($learnt) {
            return self::LEARNED;
        }
        if ($rally->is_current) {
            return self::THIS_WEEK;
        }

        if ($rally->upcoming()) {
            return self::UPCOMING;
        }

        return self::scheduled($rally) ? self::MISSED : self::NOT_SCHEDULED;
    }

    /**
     * @param  Collection<int, Rally>  $rallies
     * @param  array<int, true>  $learnt
     * @return array{scheduled_learned: int, scheduled_total: int, total_learned: int, total: int, learned: int, this_week: int, missed: int, upcoming: int, not_scheduled: int}
     */
    public static function summary(Collection $rallies, array $learnt): array
    {
        $scheduledLearned = 0;
        $scheduledTotal = 0;
        $learned = 0;
        $thisWeek = 0;
        $missed = 0;
        $upcoming = 0;
        $notScheduled = 0;
        foreach ($rallies as $rally) {
            $isLearnt = isset($learnt[$rally->id]);
            $status = self::status($rally, $isLearnt);
            if (self::scheduled($rally)) {
                $scheduledTotal++;
                if ($isLearnt) {
                    $scheduledLearned++;
                }
            }
            if ($status === self::LEARNED) {
                $learned++;
            } elseif ($status === self::THIS_WEEK) {
                $thisWeek++;
            } elseif ($status === self::MISSED) {
                $missed++;
            } elseif ($status === self::UPCOMING) {
                $upcoming++;
            } else {
                $notScheduled++;
            }
        }

        return [
            'scheduled_learned' => $scheduledLearned,
            'scheduled_total' => $scheduledTotal,
            'total_learned' => $learned,
            'total' => $rallies->count(),
            'learned' => $learned,
            'this_week' => $thisWeek,
            'missed' => $missed,
            'upcoming' => $upcoming,
            'not_scheduled' => $notScheduled,
        ];
    }

    /**
     * Teachers, principals, and Headquarters who have a user row or a rally record.
     *
     * @return Collection<int, RallyLearner>
     */
    public static function learners(): Collection
    {
        $teachers = User::query()->where('role', 'teacher')->orderBy('name')->orderBy('email')->get();
        foreach ($teachers as $user) {
            $learner = RallyLearner::query()->firstOrNew(['email' => strtolower($user->email)]);
            if (! $learner->exists) {
                $learner->name = $user->name;
                $learner->role = $user->role;
                $learner->mashpia_role = $user->mashpia_role ?: 'Teacher';
                $learner->save();
            }
        }

        return RallyLearner::query()->orderBy('name')->orderBy('email')->get();
    }
}
