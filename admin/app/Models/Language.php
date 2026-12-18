<?php

namespace App\Models;

use App\Support\SiteStrings;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class Language extends Model
{
    protected $fillable = ['site_id', 'name', 'slug', 'rtl', 'created_by', 'google_sheet_tab'];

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

    /**
     * Replace every saved row with the sheet that was just read.
     *
     * @param  list<array{key: string, english: string, translation: string}>  $rows
     */
    public function replaceTranslations(array $rows, ?int $userId): int
    {
        $this->translations()->delete();
        $count = 0;
        foreach ($rows as $row) {
            $translation = $row['translation'];
            Translation::create([
                'language_id' => $this->id,
                'source_key' => $row['key'],
                'english' => $row['english'],
                'translation' => $translation,
            ]);
            if (trim($translation) !== '') {
                $count++;
            }
        }
        if ($userId !== null) {
            $this->sheetUsers()->syncWithoutDetaching([$userId]);
        }

        return $count;
    }

    /** English strings now on the site that were not on the sheet they uploaded. */
    public function missingEnglishCount(?array $catalog = null): int
    {
        if (! $this->sheetUsers()->exists()) {
            return 0;
        }
        $have = array_flip($this->translations()->pluck('source_key')->all());
        $missing = 0;
        foreach ($catalog ?? SiteStrings::forSite($this->site_id) as $english) {
            if (! isset($have[SiteStrings::key($english)])) {
                $missing++;
            }
        }

        return $missing;
    }

    /**
     * Languages this person uploaded a sheet for, where English on the site has since changed.
     *
     * @return Collection<int, self>
     */
    public static function sheetUpdatesFor(User $user, int $siteId): Collection
    {
        if (! $user->canEditPages()) {
            return new Collection;
        }
        $languages = static::query()->where('site_id', $siteId)->orderBy('name')->get();
        $catalog = null;

        return $languages->filter(function (self $language) use ($user, $siteId, &$catalog) {
            if (! $language->sheetUsers()->where('users.id', $user->id)->exists()) {
                return false;
            }
            $catalog ??= SiteStrings::forSite($siteId);

            return $language->missingEnglishCount($catalog) > 0;
        })->values();
    }

    public static function uniqueSlug(int $siteId, string $name): string
    {
        $base = Str::slug($name);
        if ($base === '') {
            $base = 'language';
        }
        $slug = $base;
        $n = 2;
        while (static::query()->where('site_id', $siteId)->where('slug', $slug)->exists()) {
            $slug = $base.'-'.$n;
            $n++;
        }

        return $slug;
    }
}
