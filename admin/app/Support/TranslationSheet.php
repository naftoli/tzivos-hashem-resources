<?php

namespace App\Support;

use RuntimeException;

/** The Excel sheet staff fill in. The first tab is the instructions. The next tab is the words. */
class TranslationSheet
{
    public const INSTRUCTIONS = [
        "Fill in the translation column next to each English word. Don't change the English column.",
        "Leave a row empty if you don't have a translation for it yet.",
        'Download the sheet as an Excel file.',
        'Upload that file, and add the translated files on the same screen.',
    ];

    /** @param  list<string>  $english */
    public static function build(array $english): string
    {
        $rows = [['ID', 'English', 'Translation']];
        foreach ($english as $text) {
            $rows[] = [SiteStrings::key($text), $text, ''];
        }

        return Xlsx::build([
            [
                'name' => 'Instructions',
                'rows' => array_map(fn (string $line) => [$line], self::INSTRUCTIONS),
                'widths' => [120],
            ],
            [
                'name' => 'Translations',
                'rows' => $rows,
                'widths' => [0, 48, 48],
                'hidden' => [1],
            ],
        ]);
    }

    /**
     * Rows from a filled sheet. The English column is kept when they left it alone.
     * An id from our sheet wins if they edited the English cell.
     *
     * @param  list<string>  $catalog
     * @return list<array{key: string, english: string, translation: string}>
     */
    public static function read(string $path, array $catalog): array
    {
        $table = self::table(self::sheets($path));
        if ($table === null) {
            throw new RuntimeException('The sheet needs a column named English and a column named Translation.');
        }

        return self::fromRows($table[0], $catalog);
    }

    /**
     * Rows from one tab that was already read. The English column is kept when they left it alone.
     * An id from our sheet wins if they edited the English cell.
     *
     * @param  list<list<string>>  $rows
     * @param  list<string>  $catalog
     * @return list<array{key: string, english: string, translation: string}>
     */
    public static function fromRows(array $rows, array $catalog): array
    {
        $byKey = [];
        foreach ($catalog as $text) {
            $byKey[SiteStrings::key($text)] = $text;
        }
        $header = self::header($rows);
        if ($header === null) {
            throw new RuntimeException('The sheet needs a column named English and a column named Translation.');
        }
        $out = self::rows($rows, $header, $byKey);
        if ($out === []) {
            throw new RuntimeException('No English words from the site were found on that sheet.');
        }

        return $out;
    }

    /** @return list<array{name: string, rows: list<list<string>>}> */
    private static function sheets(string $path): array
    {
        if (! Xlsx::isWorkbook($path)) {
            throw new RuntimeException('Upload the sheet as an Excel file (.xlsx).');
        }
        try {
            return Xlsx::read($path);
        } catch (RuntimeException $e) {
            throw $e;
        } catch (\Throwable) {
            throw new RuntimeException('Upload the sheet as an Excel file (.xlsx).');
        }
    }

    /**
     * @param  list<array{name: string, rows: list<list<string>>}>  $sheets
     * @return array{0: list<list<string>>, 1: array{row: int, id: ?int, english: int, translation: int}}|null
     */
    private static function table(array $sheets): ?array
    {
        foreach ($sheets as $sheet) {
            $header = self::header($sheet['rows']);
            if ($header !== null) {
                return [$sheet['rows'], $header];
            }
        }

        return null;
    }

    /**
     * @param  list<list<string>>  $rows
     * @param  array{row: int, id: ?int, english: int, translation: int}  $header
     * @param  array<string, string>  $byKey
     * @return list<array{key: string, english: string, translation: string}>
     */
    private static function rows(array $rows, array $header, array $byKey): array
    {
        $out = [];
        $seen = [];
        foreach ($rows as $i => $row) {
            if ($i === $header['row']) {
                continue;
            }
            $picked = self::row($row, $header, $byKey);
            if ($picked === null || isset($seen[$picked['key']])) {
                continue;
            }
            $seen[$picked['key']] = true;
            $out[] = $picked;
        }

        return $out;
    }

    /**
     * @param  list<string>  $row
     * @param  array{row: int, id: ?int, english: int, translation: int}  $header
     * @param  array<string, string>  $byKey
     * @return array{key: string, english: string, translation: string}|null
     */
    private static function row(array $row, array $header, array $byKey): ?array
    {
        $id = $header['id'] === null ? '' : trim((string) ($row[$header['id']] ?? ''));
        $english = SiteStrings::normalize((string) ($row[$header['english']] ?? ''));
        $translation = trim((string) ($row[$header['translation']] ?? ''));
        if ($id !== '' && isset($byKey[$id])) {
            return ['key' => $id, 'english' => $byKey[$id], 'translation' => $translation];
        }
        $key = SiteStrings::key($english);
        if ($english !== '' && isset($byKey[$key])) {
            return ['key' => $key, 'english' => $byKey[$key], 'translation' => $translation];
        }

        return null;
    }

    /**
     * @param  list<list<string>>  $rows
     * @return array{row: int, id: ?int, english: int, translation: int}|null
     */
    private static function header(array $rows): ?array
    {
        foreach ($rows as $i => $row) {
            $english = null;
            $translation = null;
            $id = null;
            foreach ($row as $c => $value) {
                $label = strtolower(trim($value));
                if ($label === 'english') {
                    $english = $c;
                } elseif ($label === 'translation') {
                    $translation = $c;
                } elseif ($label === 'id') {
                    $id = $c;
                }
            }
            if ($english !== null && $translation !== null) {
                return ['row' => $i, 'id' => $id, 'english' => $english, 'translation' => $translation];
            }
        }

        return null;
    }
}
