<?php

namespace App\Models;

use App\Support\ParshaWeeks;
use App\Support\RallyDates;
use App\Support\RallyProgress;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

#[Fillable([
    'position', 'title', 'hebrew_date', 'hebrew_year', 'hebrew_month', 'hebrew_day',
    'hebrew_year_num', 'sort_key', 'pages', 'links',
])]
class Rally extends Model
{
    protected function casts(): array
    {
        return [
            'is_current' => 'boolean',
            'links' => 'array',
            'used_at' => 'datetime',
        ];
    }

    public function checks(): HasMany
    {
        return $this->hasMany(RallyCheck::class);
    }

    public function scheduled(): bool
    {
        return RallyProgress::scheduled($this);
    }

    /** Waiting for its week to start. week_of is the Sunday of the rally's week, a plain Y-m-d date in the admin time zone. */
    public function upcoming(): bool
    {
        return $this->week_of !== null && ! $this->scheduled();
    }

    public function dateLabel(): string
    {
        return trim($this->hebrew_date.' '.$this->hebrew_year);
    }

    /** Fill structured date fields from the title when they are empty. */
    public function fillDatesFromTitle(): void
    {
        $parsed = RallyDates::fromTitle((string) $this->title);
        $this->hebrew_date = $parsed['hebrew_date'];
        $this->hebrew_year = $parsed['hebrew_year'];
        $this->hebrew_month = $parsed['hebrew_month'];
        $this->hebrew_day = $parsed['hebrew_day'];
        $this->hebrew_year_num = $parsed['hebrew_year_num'];
        $this->sort_key = $parsed['sort_key'];
    }

    /**
     * Give this rally a past week, the current week, or an upcoming week. It leaves the week it had.
     * This week's rally becomes the Rally of the Week. A past week does not change which rally that is.
     */
    public function assignWeek(string $week): void
    {
        DB::transaction(function () use ($week) {
            $now = ParshaWeeks::current();
            if ($week > $now || $this->week_of === $now) {
                $this->is_current = false;
            }
            $this->week_of = $week;
            $this->used_at = $week > $now ? null : ParshaWeeks::startsAt($week);
            $this->save();
            if ($week === $now) {
                $this->makeCurrent();
            }
        });
    }

    /** The Rally of the Week stays up until another one takes over, also when its own week has passed. */
    public function makeCurrent(): void
    {
        static::query()->where('is_current', true)->whereKeyNot($this->getKey())->update(['is_current' => false]);
        $this->is_current = true;
        $this->save();
    }

    /** Back to the available list, whether its week is past, current or upcoming. */
    public function removeWeek(): void
    {
        $this->is_current = false;
        $this->used_at = null;
        $this->used_week = null;
        $this->week_of = null;
        $this->save();
    }
}
