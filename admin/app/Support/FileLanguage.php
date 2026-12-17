<?php

namespace App\Support;

use App\Models\Language;
use App\Models\Upload;

/** Remember which language a file is, and let staff change the guess. */
class FileLanguage
{
    /** @var list<string> */
    public const NAMES = [
        LanguageDetector::ENGLISH,
        LanguageDetector::HEBREW,
        LanguageDetector::YIDDISH,
        'Heimishe Yiddish',
        LanguageDetector::SPANISH,
        LanguageDetector::PORTUGUESE,
        LanguageDetector::ITALIAN,
        LanguageDetector::RUSSIAN,
    ];

    public static function isRtl(string $name): bool
    {
        $name = mb_strtolower(trim(preg_replace('/\s+/u', ' ', $name) ?? $name));

        return in_array($name, ['yiddish', 'heimishe yiddish', 'hebrew'], true);
    }

    /** Read the file once and store what it looks like. A picture or a scan stays unset. */
    public static function inspect(Upload $upload): void
    {
        $text = FileText::fromUpload($upload);
        $detected = $text === null ? null : LanguageDetector::detect($text);
        $fill = [
            'detected_language' => $detected,
            'language_checked_at' => now(),
        ];
        if (! $upload->language_staff_set) {
            $fill['language_label'] = $detected;
            $fill['language_id'] = self::matchLanguageId($upload->site_id, $detected);
        }
        $upload->forceFill($fill)->save();
    }

    /** Staff picked this. Pass null to leave the file unset. */
    public static function assign(Upload $upload, ?string $label): void
    {
        $label = $label === null ? null : trim($label);
        if ($label === '') {
            $label = null;
        }
        $upload->forceFill([
            'language_label' => $label,
            'language_id' => self::matchLanguageId($upload->site_id, $label),
            'language_staff_set' => true,
        ])->save();
    }

    /** @return list<string> */
    public static function choices(int $siteId): array
    {
        $choices = self::NAMES;
        foreach (Language::query()->where('site_id', $siteId)->orderBy('name')->pluck('name') as $name) {
            if (! self::listed($choices, (string) $name)) {
                $choices[] = $name;
            }
        }

        return $choices;
    }

    /** @param  list<string>  $choices */
    private static function listed(array $choices, string $name): bool
    {
        foreach ($choices as $choice) {
            if (mb_strtolower($choice) === mb_strtolower($name)) {
                return true;
            }
        }

        return false;
    }

    public static function matchLanguageId(?int $siteId, ?string $label): ?int
    {
        if ($siteId === null || $label === null || $label === '') {
            return null;
        }
        $id = Language::query()
            ->where('site_id', $siteId)
            ->whereRaw('lower(name) = ?', [mb_strtolower($label)])
            ->value('id');

        return $id === null ? null : (int) $id;
    }
}
