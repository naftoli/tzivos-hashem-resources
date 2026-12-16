<?php

namespace App\Models;

use App\Support\SiteStrings;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Language extends Model
{
    protected $fillable = ['site_id', 'name', 'slug', 'rtl', 'created_by'];

    protected function casts(): array
    {
        return ['rtl' => 'boolean'];
    }

    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function translations(): HasMany
    {
        return $this->hasMany(Translation::class);
    }

    public function uploads(): HasMany
    {
        return $this->hasMany(Upload::class);
    }

    /** People who uploaded a sheet for this language. They are told when English words change. */
    public function sheetUsers(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'language_sheet_users')->withTimestamps();
    }

    /** English strings now on the site that were not on the sheet they uploaded. */
    public function missingEnglishCount(): int
    {
        if (! $this->sheetUsers()->exists()) {
            return 0;
        }
        $have = array_flip($this->translations()->pluck('source_key')->all());
        $missing = 0;
        foreach (SiteStrings::forSite($this->site_id) as $english) {
            if (! isset($have[SiteStrings::key($english)])) {
                $missing++;
            }
        }

        return $missing;
    }
}
