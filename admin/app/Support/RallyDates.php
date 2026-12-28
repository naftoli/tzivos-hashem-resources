<?php

namespace App\Support;

/**
 * Hebrew date, year, and calendar sort for one rally sicha title.
 * The school year runs Tishrei through Elul, so Tishrei comes first.
 */
class RallyDates
{
    /** @var array<string, int> */
    private const LETTERS = [
        'א' => 1, 'ב' => 2, 'ג' => 3, 'ד' => 4, 'ה' => 5, 'ו' => 6, 'ז' => 7, 'ח' => 8, 'ט' => 9,
        'י' => 10, 'כ' => 20, 'ל' => 30, 'מ' => 40, 'נ' => 50, 'ס' => 60, 'ע' => 70, 'פ' => 80, 'צ' => 90,
        'ך' => 20, 'ם' => 40, 'ן' => 50, 'ף' => 80, 'ץ' => 90,
    ];

    /**
     * Longest month names first so אד"ש is not read as אדר.
     *
     * @var list<array{0: string, 1: int, 2: string}>
     */
    private const MONTHS = [
        ['אדר ב\'', 7, 'אדר ב\''],
        ['מרחשון', 2, 'חשון'],
        ['חשוון', 2, 'חשון'],
        ['סיוון', 10, 'סיון'],
        ['תשרי', 1, 'תשרי'],
        ['חשון', 2, 'חשון'],
        ['מ"ח', 2, 'חשון'],
        ['כסלו', 3, 'כסלו'],
        ['טבת', 4, 'טבת'],
        ['שבט', 5, 'שבט'],
        ['אד"ש', 7, 'אדר ב\''],
        ['אדר', 6, 'אדר'],
        ['ניסן', 8, 'ניסן'],
        ['אייר', 9, 'אייר'],
        ['סיון', 10, 'סיון'],
        ['תמוז', 11, 'תמוז'],
        ['מנ"א', 12, 'מנחם אב'],
        ['אלול', 13, 'אלול'],
        ['אב', 12, 'מנחם אב'],
    ];

    /**
     * @return array{title: string, hebrew_date: string, hebrew_year: string, hebrew_month: int, hebrew_day: int, hebrew_year_num: int, sort_key: int}
     */
    public static function fromTitle(string $title): array
    {
        $title = trim($title);
        $year = self::yearFromTitle($title);
        $body = $year === '' ? $title : trim(mb_substr($title, 0, mb_strlen($title) - mb_strlen($year)), " \t,");
        $date = self::dateFromBody($body);
        $yearNum = $year === '' ? 0 : self::yearNumber($year);
        $sortDay = $date['sort_day'];

        return [
            'title' => $title,
            'hebrew_date' => $date['hebrew_date'],
            'hebrew_year' => $year,
            'hebrew_month' => $date['month'],
            'hebrew_day' => $date['day'],
            'hebrew_year_num' => $yearNum,
            'sort_key' => ($date['month'] * 100000) + ($sortDay * 1000) + max(0, $yearNum - 5700),
        ];
    }

    public static function yearFromTitle(string $title): string
    {
        if (preg_match('/(תנש"א|תש"[א-ת]|תש[א-ת]"[א-ת]|תש[א-ת]{1,2})$/u', trim($title), $match)) {
            return $match[1];
        }

        return '';
    }

    public static function yearNumber(string $year): int
    {
        $year = str_replace(['״', '"'], '', $year);
        if (str_starts_with($year, 'תנש')) {
            return 5750 + (self::gematria(mb_substr($year, 3)) ?? 0);
        }
        if (str_starts_with($year, 'תש')) {
            return 5700 + (self::gematria(mb_substr($year, 2)) ?? 0);
        }

        return 0;
    }

    /**
     * @return array{hebrew_date: string, month: int, day: int, sort_day: int}
     */
    private static function dateFromBody(string $body): array
    {
        if (str_contains($body, 'ל"ג בעומר') || str_contains($body, 'ל״ג בעומר')) {
            return ['hebrew_date' => 'ח"י אייר', 'month' => 9, 'day' => 18, 'sort_day' => 18];
        }
        if (str_contains($body, 'פורים קטן')) {
            return ['hebrew_date' => 'י"ד אדר', 'month' => 6, 'day' => 14, 'sort_day' => 14];
        }
        if (self::isSukkos($body)) {
            if (str_contains($body, 'ח"י תשרי') || str_contains($body, "יום ד'") || str_contains($body, 'ב\' דחוה"מ')) {
                return ['hebrew_date' => 'ח"י תשרי', 'month' => 1, 'day' => 18, 'sort_day' => 18];
            }
            if (str_contains($body, "יום ה'") || str_contains($body, 'ג\' דחוה"מ')) {
                return ['hebrew_date' => 'י"ט תשרי', 'month' => 1, 'day' => 19, 'sort_day' => 19];
            }
            if (str_contains($body, "יום ו'") || str_contains($body, 'ד\' דחוה"מ')) {
                return ['hebrew_date' => 'כ\' תשרי', 'month' => 1, 'day' => 20, 'sort_day' => 20];
            }
        }
        if (self::isPesach($body)) {
            if (str_contains($body, 'ח"י ניסן') || str_contains($body, "יום ד'") || str_contains($body, 'ב\' דחוהמ"פ') || str_contains($body, 'ב\' דחוה"מ')) {
                return ['hebrew_date' => 'ח"י ניסן', 'month' => 8, 'day' => 18, 'sort_day' => 18];
            }
            if (str_contains($body, 'י"ט ניסן') || str_contains($body, 'ג\' דחוהמ"פ') || str_contains($body, 'ג\' דחוה"מ')) {
                return ['hebrew_date' => 'י"ט ניסן', 'month' => 8, 'day' => 19, 'sort_day' => 19];
            }
        }

        $monthAlt = self::monthAlternation();
        if (preg_match('/^(אדר"ח|בדר"ח|ר"ח)\s+('.$monthAlt.')/u', $body, $match)) {
            $month = self::month($match[2]);
            if ($month !== null) {
                if ($match[1] === 'אדר"ח') {
                    return [
                        'hebrew_date' => 'אדר"ח '.$month['display'],
                        'month' => $month['num'],
                        'day' => 30,
                        'sort_day' => 0,
                    ];
                }

                return [
                    'hebrew_date' => 'א\' '.$month['display'],
                    'month' => $month['num'],
                    'day' => 1,
                    'sort_day' => 1,
                ];
            }
        }

        $dayAlt = 'ר"ח|אדר"ח|בדר"ח|ח"י|יו"ד|ז"ך|ל"ג|[א-ת]"[א-ת]|[א-ת]\'?';
        if (preg_match('/^(?:ליל\s+|אור\s+ל|מוצאי\s+)?('.$dayAlt.')\s+ב?('.$monthAlt.')/u', $body, $match)
            || preg_match('/('.$dayAlt.')\s+ב?('.$monthAlt.')/u', $body, $match)) {
            $month = self::month($match[2]);
            $day = self::dayNumber($match[1]);
            if ($month !== null && $day !== null) {
                return [
                    'hebrew_date' => $match[1].' '.$month['display'],
                    'month' => $month['num'],
                    'day' => $day,
                    'sort_day' => $day,
                ];
            }
        }

        return ['hebrew_date' => '', 'month' => 99, 'day' => 0, 'sort_day' => 99];
    }

    private static function isSukkos(string $body): bool
    {
        if (str_contains($body, 'דחה"ס')) {
            return true;
        }

        return str_contains($body, 'דחוה"מ')
            && ! str_contains($body, 'פסח')
            && ! str_contains($body, 'דחה"פ')
            && ! str_contains($body, 'דחוהמ"פ')
            && ! str_contains($body, 'ניסן');
    }

    private static function isPesach(string $body): bool
    {
        return str_contains($body, 'דחה"פ')
            || str_contains($body, 'דחוהמ"פ')
            || str_contains($body, 'דחוה"מ פסח');
    }

    private static function monthAlternation(): string
    {
        $names = array_map(fn (array $row) => preg_quote($row[0], '/'), self::MONTHS);

        return implode('|', $names);
    }

    /** @return array{num: int, display: string}|null */
    private static function month(string $name): ?array
    {
        $name = str_replace('״', '"', $name);
        foreach (self::MONTHS as [$alias, $num, $display]) {
            if ($name === $alias) {
                return ['num' => $num, 'display' => $display];
            }
        }

        return null;
    }

    private static function dayNumber(string $token): ?int
    {
        $token = str_replace(['״', '׳', "'"], ['"', "'", ''], $token);
        $special = [
            'ר"ח' => 1, 'בדר"ח' => 1, 'אדר"ח' => 30, 'ח"י' => 18, 'יו"ד' => 10,
            'ז"ך' => 27, 'ל"ג' => 18, 'ט"ו' => 15, 'ט"ז' => 16,
        ];
        if (isset($special[$token])) {
            return $special[$token];
        }

        return self::gematria($token);
    }

    private static function gematria(string $value): ?int
    {
        $value = str_replace(['״', '׳', '"', "'", ' '], '', $value);
        if ($value === 'טו') {
            return 15;
        }
        if ($value === 'טז') {
            return 16;
        }
        if ($value === '') {
            return null;
        }
        $n = 0;
        $chars = preg_split('//u', $value, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        foreach ($chars as $char) {
            if (! isset(self::LETTERS[$char])) {
                return null;
            }
            $n += self::LETTERS[$char];
        }

        return $n > 0 ? $n : null;
    }
}
