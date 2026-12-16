<?php

namespace App\Support;

/**
 * Which language most of a file's text is in.
 * One word of another language does not decide it. A scanned page has no text, so the caller leaves it unset.
 *
 * Yiddish and Hebrew use the same alphabet. In Yiddish these six letters appear only inside words that come
 * from Hebrew or Aramaic: בֿ ח כּ שׂ ת תּ. Pointed alef (אַ אָ) and the Yiddish letters ײ װ ױ are Yiddish spelling.
 * Heimishe Yiddish is close to Yiddish, so this does not name it. Staff can set it.
 */
class LanguageDetector
{
    public const ENGLISH = 'English';

    public const ITALIAN = 'Italian';

    public const PORTUGUESE = 'Portuguese';

    public const SPANISH = 'Spanish';

    public const RUSSIAN = 'Russian';

    public const HEBREW = 'Hebrew';

    public const YIDDISH = 'Yiddish';

    /** @var array<string, array<string, int>> */
    private const LATIN_WORDS = [
        self::ENGLISH => [
            'the' => 4, 'and' => 2, 'of' => 2, 'to' => 1, 'for' => 2, 'with' => 2, 'that' => 2,
            'this' => 2, 'from' => 2, 'your' => 2, 'you' => 1, 'are' => 1, 'was' => 1, 'were' => 1,
            'have' => 1, 'has' => 1, 'not' => 1, 'be' => 1, 'is' => 1, 'it' => 1, 'on' => 1, 'in' => 1,
        ],
        self::SPANISH => [
            'el' => 3, 'los' => 3, 'las' => 3, 'una' => 2, 'para' => 1, 'por' => 1, 'con' => 2,
            'del' => 2, 'está' => 3, 'están' => 3, 'esta' => 1, 'como' => 1, 'más' => 2, 'niños' => 3,
            'niño' => 3, 'escuela' => 2, 'la' => 1, 'de' => 1, 'que' => 1, 'es' => 1, 'un' => 1,
        ],
        self::PORTUGUESE => [
            'não' => 6, 'nao' => 4, 'os' => 2, 'as' => 2, 'uma' => 1, 'para' => 1, 'com' => 2,
            'dos' => 2, 'das' => 2, 'da' => 2, 'do' => 2, 'você' => 4, 'voce' => 3, 'é' => 2,
            'escola' => 3, 'meninos' => 3, 'um' => 2, 'em' => 1, 'que' => 1,
        ],
        self::ITALIAN => [
            'della' => 4, 'delle' => 3, 'degli' => 3, 'dello' => 3, 'questo' => 3, 'questa' => 3,
            'sono' => 2, 'perché' => 4, 'anche' => 2, 'gli' => 3, 'non' => 2, 'per' => 1, 'che' => 1,
            'è' => 2, 'il' => 1, 'bambini' => 3, 'una' => 1,
        ],
    ];

    /** @var list<string> */
    private const YIDDISH_WORDS = [
        'דער', 'די', 'דאס', 'און', 'איז', 'פון', 'נישט', 'אויף', 'מיט', 'פאר', 'קיין', 'זיי',
        'האט', 'געווען', 'זיך', 'ביי', 'נאך', 'שוין', 'ניט', 'מען', 'האט',
    ];

    /** @var list<string> */
    private const HEBREW_WORDS = [
        'של', 'את', 'על', 'זה', 'לא', 'עם', 'כי', 'גם', 'או', 'אבל', 'הוא', 'היא', 'הם',
        'היה', 'יש', 'כל', 'אשר', 'אם', 'אל', 'מן', 'בין', 'עוד', 'רק', 'כבר', 'הזה',
        'זאת', 'אלה', 'אלו', 'שלנו', 'שלהם', 'אני', 'אנחנו',
    ];

    public static function detect(?string $text): ?string
    {
        $text = trim((string) $text);
        if ($text === '') {
            return null;
        }
        $letters = self::letters($text);
        if ($letters['total'] < 2) {
            return null;
        }
        $hebrew = $letters['hebrew'] / $letters['total'];
        $cyrillic = $letters['cyrillic'] / $letters['total'];
        $latin = $letters['latin'] / $letters['total'];
        $top = max($hebrew, $cyrillic, $latin);
        // No script is most of the text: one borrowed word is not enough.
        if ($top <= 0.5) {
            return null;
        }
        if ($hebrew > $cyrillic && $hebrew > $latin) {
            return self::hebrewOrYiddish($text);
        }
        if ($cyrillic > $hebrew && $cyrillic > $latin) {
            return self::RUSSIAN;
        }
        if ($latin > $hebrew && $latin > $cyrillic) {
            return self::latinLanguage($text);
        }

        return null;
    }

    /** @return array{hebrew: int, cyrillic: int, latin: int, total: int} */
    private static function letters(string $text): array
    {
        preg_match_all('/\p{Hebrew}/u', $text, $hebrew);
        preg_match_all('/\p{Cyrillic}/u', $text, $cyrillic);
        preg_match_all('/\p{Latin}/u', $text, $latin);
        $counts = [
            'hebrew' => count($hebrew[0]),
            'cyrillic' => count($cyrillic[0]),
            'latin' => count($latin[0]),
        ];
        $counts['total'] = $counts['hebrew'] + $counts['cyrillic'] + $counts['latin'];

        return $counts;
    }

    private static function latinLanguage(string $text): ?string
    {
        $lower = mb_strtolower($text);
        preg_match_all("/[\\p{Latin}]+(?:['’][\\p{Latin}]+)?/u", $lower, $found);
        $words = $found[0];
        $scores = [self::ENGLISH => 0, self::SPANISH => 0, self::PORTUGUESE => 0, self::ITALIAN => 0];
        $counts = array_count_values($words);
        foreach (self::LATIN_WORDS as $language => $weights) {
            foreach ($weights as $word => $weight) {
                $scores[$language] += ($counts[$word] ?? 0) * $weight;
            }
        }
        if (preg_match('/ñ/u', $lower)) {
            $scores[self::SPANISH] += 6;
        }
        if (preg_match('/[¿¡]/u', $text)) {
            $scores[self::SPANISH] += 6;
        }
        if (preg_match('/[ãõ]/u', $lower)) {
            $scores[self::PORTUGUESE] += 6;
        }
        if (preg_match('/ção/u', $lower)) {
            $scores[self::PORTUGUESE] += 4;
        }
        if (preg_match('/\b(della|delle|degli|dello|perché)\b/u', $lower)) {
            $scores[self::ITALIAN] += 4;
        }

        arsort($scores);
        $names = array_keys($scores);
        $best = $names[0];
        $bestScore = $scores[$best];
        $second = $scores[$names[1]] ?? 0;
        if ($bestScore >= 2 && $bestScore >= $second + 2) {
            return $best;
        }
        $romance = max($scores[self::SPANISH], $scores[self::PORTUGUESE], $scores[self::ITALIAN]);
        if ($romance === 0) {
            return self::ENGLISH;
        }
        if ($bestScore > $second) {
            return $best;
        }

        return null;
    }

    private static function hebrewOrYiddish(string $text): ?string
    {
        preg_match_all('/\p{Hebrew}+/u', $text, $found);
        $yiddishWords = 0;
        $hebrewWords = 0;
        $holy = 0;
        $words = $found[0];
        $total = count($words);
        if ($total === 0) {
            return null;
        }
        foreach ($words as $word) {
            $plain = self::stripPoints($word);
            if (in_array($plain, self::YIDDISH_WORDS, true)) {
                $yiddishWords++;
            }
            if (in_array($plain, self::HEBREW_WORDS, true)) {
                $hebrewWords++;
            }
            if (preg_match('/בֿ|ח|כּ|שׂ|תּ|ת/u', $word)) {
                $holy++;
            }
        }
        // Pointed alef and the letters used for Yiddish vowels, not ordinary Hebrew spelling.
        $strong = preg_match_all('/אַ|אָ|פֿ|ײ|װ|ױ/u', $text) ?: 0;
        $holyRatio = $holy / $total;

        if ($strong >= 1 && $hebrewWords === 0) {
            return self::YIDDISH;
        }
        if ($strong >= 2 && $strong > $hebrewWords) {
            return self::YIDDISH;
        }
        if ($yiddishWords >= 2 && $yiddishWords > $hebrewWords) {
            return self::YIDDISH;
        }
        if ($hebrewWords >= 2 && $hebrewWords > $yiddishWords && $strong === 0) {
            return self::HEBREW;
        }
        if ($hebrewWords >= 1 && $yiddishWords === 0 && $strong === 0) {
            return self::HEBREW;
        }
        if ($holyRatio >= 0.25 && $strong === 0 && $yiddishWords === 0) {
            return self::HEBREW;
        }
        if ($yiddishWords >= 1 && $yiddishWords > $hebrewWords && $strong === 0) {
            return self::YIDDISH;
        }

        return null;
    }

    private static function stripPoints(string $word): string
    {
        return preg_replace('/[\x{0591}-\x{05C7}]/u', '', $word) ?? $word;
    }
}
