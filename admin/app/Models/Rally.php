<?php

namespace App\Models;

use App\Support\RallyDates;
use App\Support\RallyProgress;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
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

    /** Waiting for its date. goes_live_on is a plain Y-m-d date in the admin time zone. */
    public function upcoming(): bool
    {
        return $this->goes_live_on !== null;
    }

    public function goesLiveLabel(): string
    {
        return $this->goes_live_on === null ? '' : Carbon::parse($this->goes_live_on)->format('D, j M Y');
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
     * Pick this unused rally as Rally of the Week.
     * It moves to the used archive. The previous current rally stays used.
     * If it was scheduled for a later date, that date is dropped. $since is when a scheduled rally's date started.
     */
    public function makeCurrent(?Carbon $since = null): void
    {
        DB::transaction(function () use ($since) {
            static::query()->where('is_current', true)->whereKeyNot($this->getKey())->update(['is_current' => false]);
            $this->is_current = true;
            $this->goes_live_on = null;
            if ($this->used_at === null) {
                $this->used_at = $since ?? now();
                $this->used_week = ((int) static::query()->max('used_week')) + 1;
            }
            $this->save();
        });
    }

    /** Put a rally picked by mistake back on the unused list. */
    public function restoreUnused(): void
    {
        $this->is_current = false;
        $this->used_at = null;
        $this->used_week = null;
        $this->save();
    }
}
