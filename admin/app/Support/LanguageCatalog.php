<?php

namespace App\Support;

use App\Models\Language;
use App\Models\Upload;

/** Translations and files the public site shows for one language. */
class LanguageCatalog
{
    /**
     * Languages the public site may offer. A language with no filled-in
     * translation stays in admin until someone imports or syncs a sheet.
     *
     * @return \Illuminate\Database\Eloquent\Collection<int, Language>
     */
    public static function forPublicSite(int $siteId)
    {
        return Language::query()
            ->where('site_id', $siteId)
            ->whereHas('translations', function ($query) {
                $query->whereNotNull('translation')->whereRaw("trim(translation) <> ''");
            })
            ->orderBy('name')
            ->get(['id', 'name', 'rtl']);
    }

    /**
     * Filled-in translations. An empty cell is left out, so that word stays English.
     * The stored wording is returned as it was saved, including any spaces around it.
     *
     * @return array<string, string>
     */
    public static function strings(Language $language): array
    {
        $strings = [];
        foreach ($language->translations()->get(['english', 'translation']) as $row) {
            if (trim((string) $row->translation) === '') {
                continue;
            }
            $strings[$row->english] = $row->translation;
        }

        return $strings;
    }

    /**
     * Approved files that belong to this language and that this person may open.
     *
     * @return list<array{id: int, name: string, href: string}>
     */
    public static function files(Language $language, string $role): array
    {
        $name = mb_strtolower($language->name);
        $uploads = Upload::with('permissions')
            ->where('site_id', $language->site_id)
            ->where('approval_status', Upload::APPROVAL_APPROVED)
            ->where(function ($q) use ($language, $name) {
                $q->where('language_id', $language->id)
                    ->orWhereRaw('lower(language_label) = ?', [$name]);
            })
            ->orderBy('original_name')
            ->get();
        $out = [];
        foreach ($uploads as $upload) {
            if (! $upload->visibleToRole($role)) {
                continue;
            }
            $out[] = [
                'id' => $upload->id,
                'name' => $upload->original_name,
                'href' => SiteApi::file($upload->id),
            ];
        }

        return $out;
    }
}
