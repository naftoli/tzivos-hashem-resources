<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

#[Fillable(['position', 'week_label', 'parsha', 'hebrew_date'])]
class Rally extends Model
{
    protected function casts(): array
    {
        return ['is_current' => 'boolean'];
    }

    public function sichos(): HasMany
    {
        return $this->hasMany(RallySicha::class)->orderBy('position')->orderBy('id');
    }

    public function checks(): HasMany
    {
        return $this->hasMany(RallyCheck::class);
    }

    /** One rally is the Rally of the Week. The others are cleared. */
    public function makeCurrent(): void
    {
        DB::transaction(function () {
            static::query()->where('is_current', true)->update(['is_current' => false]);
            $this->is_current = true;
            $this->save();
        });
    }
}
