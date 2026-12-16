<?php

namespace App\Support\Hachayol;

/**
 * Where one file from a mixed folder belongs: its Hachayol issue and its feature.
 *
 * The issue number comes from the file name, a folder name (for example 682), or the number
 * printed on the page (HachayolParser::issueOnPage, the same reading as a whole magazine).
 * The feature comes from the folder name, the file name, or the text inside the file.
 * A file that cannot be placed confidently comes back with sure = false ("Not sure").
 */
class MassPlacement
{
    /** Words dropped from a name before it is remembered. */
    private const FILLER = ['a', 'an', 'the', 'of', 'and', 'or', 'to', 'for', 'in', 'on'];

    /** Words that are not a placement on their own. Kept when a name also has a distinctive word ("my scans"). */
    private const GENERIC = [
        'file', 'files', 'folder', 'folders', 'scan', 'scans', 'image', 'images', 'img', 'imgs',
        'pic', 'pics', 'picture', 'pictures', 'photo', 'photos', 'page', 'pages', 'pdf', 'pdfs',
        'hachayol', 'hachayols', 'issue', 'issues', 'week', 'weekly', 'upload', 'uploads', 'new', 'final', 'copy',
    ];

    /**
     * @param  array<string, true>  $pageKeys  block keys that exist on the site, e.g. i666orders
     * @param  list<array{kind?:string, text?:string, feature?:?string, page_key?:?string, issue?:?string}>  $memory
     * @return array{issue:?string, feature:?string, page_key:?string, sure:bool}
     */
    public static function place(string $path, ?string $text, array $pageKeys, array $memory = []): array
    {
        $path = str_replace('\\', '/', $path);
        $text ??= '';
        $issue = self::issue($path, $text, $memory);
        $feature = self::feature($path, $text, $memory);

        $fixed = $feature['page_key'];
        $pageKey = null;
        if ($fixed !== null && isset($pageKeys[$fixed])) {
            $pageKey = $fixed;
        } elseif ($issue['value'] !== null && $feature['value'] !== null) {
            $candidate = 'i'.$issue['value'].$feature['value'];
            if (isset($pageKeys[$candidate])) {
                $pageKey = $candidate;
            }
        }

        $sure = $pageKey !== null && ($fixed !== null || ($issue['sure'] && $feature['sure']));

        return [
            'issue' => $issue['value'],
            'feature' => $feature['value'],
            'page_key' => $pageKey,
            'sure' => $sure,
        ];
    }

    /**
     * A name with the extension, numbers and filler words taken off, or null when nothing distinctive is left.
     * Used to remember a placement and to recognise a later file with a similar name or folder.
     */
    public static function phrase(string $label): ?string
    {
        $label = preg_replace('/\.[A-Za-z0-9]{1,8}$/', '', $label) ?? $label;
        $label = strtolower($label);
        $label = preg_replace('/\d+/', ' ', $label) ?? $label;
        $label = preg_replace('/[^a-z]+/', ' ', $label) ?? $label;
        $words = [];
        foreach (preg_split('/\s+/', trim($label)) ?: [] as $word) {
            if ($word !== '' && ! in_array($word, self::FILLER, true)) {
                $words[] = $word;
            }
        }
        $distinctive = array_filter($words, fn ($word) => ! in_array($word, self::GENERIC, true));
        if ($distinctive === []) {
            return null;
        }

        return implode(' ', $words);
    }

    /** Which feature a file or folder name is, or null */
    public static function featureInName(string $label): ?string
    {
        $bare = preg_replace('/\.[A-Za-z0-9]{1,8}$/', '', trim($label)) ?? trim($label);
        if (($f = HachayolParser::featureOf($bare)) !== null) {
            return $f;
        }
        $flat = strtolower((string) preg_replace('/[^a-z0-9]+/i', '', $bare));
        if (preg_match('/^(?:i)?(\d{3,4})?([a-z]+)$/', $flat, $m) && isset(HachayolParser::FEATURES[$m[2]])) {
            return $m[2];
        }
        $words = self::words($bare);
        if ($words === '') {
            return null;
        }
        if (isset(HachayolParser::FEATURES[$words])) {
            return $words;
        }
        foreach (HachayolParser::FEATURES as $key => $names) {
            foreach ($names as $name) {
                if (str_contains($words, strtolower($name))) {
                    return $key;
                }
            }
            if (in_array($key, explode(' ', $words), true)) {
                return $key;
            }
        }

        return null;
    }

    /**
     * Feature names printed in the file. Several names (a contents page, a whole magazine) are not one feature.
     *
     * @return list<string>
     */
    public static function featuresInText(string $text): array
    {
        if (trim($text) === '') {
            return [];
        }
        $found = [];
        $flat = strtolower((string) preg_replace('/\s+/u', ' ', $text));
        foreach (HachayolParser::FEATURES as $key => $names) {
            foreach ($names as $name) {
                if (str_contains($flat, strtolower($name))) {
                    $found[$key] = true;
                }
            }
        }
        foreach (preg_split('/\R/u', $text) ?: [] as $line) {
            $f = HachayolParser::featureOf(trim($line));
            if ($f !== null) {
                $found[$f] = true;
            }
        }

        return array_keys($found);
    }

    /** The same phrase, or a remembered phrase of two or more words found inside the new name. */
    public static function similar(string $remembered, string $have): bool
    {
        if ($remembered === $have) {
            return true;
        }

        return substr_count($remembered, ' ') >= 1 && str_contains(' '.$have.' ', ' '.$remembered.' ');
    }

    /** @return array{value:?string, sure:bool} */
    private static function issue(string $path, string $text, array $memory): array
    {
        $fromPath = self::issuesInPath($path);
        $fromText = self::issuesInText($text);

        if (count($fromPath) > 1 || count($fromText) > 1) {
            return ['value' => null, 'sure' => false];
        }
        $pathOne = $fromPath[0] ?? null;
        $textOne = $fromText[0] ?? null;
        if ($pathOne !== null && $textOne !== null && $pathOne !== $textOne) {
            return ['value' => null, 'sure' => false];
        }
        if ($pathOne !== null || $textOne !== null) {
            return ['value' => $pathOne ?? $textOne, 'sure' => true];
        }
        $remembered = self::memoryHit($path, $memory);

        return ($remembered['issue'] ?? null) !== null
            ? ['value' => $remembered['issue'], 'sure' => true]
            : ['value' => null, 'sure' => false];
    }

    /** @return array{value:?string, sure:bool, page_key:?string} */
    private static function feature(string $path, string $text, array $memory): array
    {
        $parts = array_values(array_filter(explode('/', $path), fn ($p) => $p !== ''));
        $file = $parts === [] ? '' : (string) array_pop($parts);
        $fromFile = $file === '' ? null : self::featureInName($file);
        $fromFolders = [];
        foreach ($parts as $folder) {
            $f = self::featureInName($folder);
            if ($f !== null) {
                $fromFolders[$f] = true;
            }
        }
        if (count($fromFolders) > 1) {
            return ['value' => null, 'sure' => false, 'page_key' => null];
        }
        $folderFeature = array_key_first($fromFolders);
        $textFeatures = self::featuresInText($text);
        $textFeature = count($textFeatures) === 1 ? $textFeatures[0] : null;

        $signals = array_values(array_unique(array_filter([$fromFile, $folderFeature, $textFeature])));
        if (count($signals) > 1) {
            return ['value' => null, 'sure' => false, 'page_key' => null];
        }
        if (count($signals) === 1) {
            return ['value' => $signals[0], 'sure' => true, 'page_key' => null];
        }

        $remembered = self::memoryHit($path, $memory);
        if ($remembered === null) {
            return ['value' => null, 'sure' => false, 'page_key' => null];
        }
        if ($remembered['page_key'] !== null && $remembered['feature'] === null) {
            return ['value' => null, 'sure' => true, 'page_key' => $remembered['page_key']];
        }

        return [
            'value' => $remembered['feature'],
            'sure' => $remembered['feature'] !== null,
            'page_key' => null,
        ];
    }

    /** @return list<string> */
    private static function issuesInPath(string $path): array
    {
        $parts = array_values(array_filter(explode('/', $path), fn ($p) => $p !== ''));
        if ($parts === []) {
            return [];
        }
        $file = (string) array_pop($parts);
        $found = [];
        foreach ($parts as $folder) {
            if (preg_match('/^\d{3,4}$/', $folder) && ! self::isYear($folder)) {
                $found[$folder] = $folder;
            }
        }
        if (preg_match_all('/(?<!\d)(\d{3,4})(?!\d)/', (string) preg_replace('/\.[A-Za-z0-9]{1,8}$/', '', $file), $m)) {
            foreach ($m[1] as $n) {
                if (! self::isYear($n)) {
                    $found[$n] = $n;
                }
            }
        }

        return array_values($found);
    }

    /** @return list<string> */
    private static function issuesInText(string $text): array
    {
        if (trim($text) === '') {
            return [];
        }
        $found = [];
        foreach (explode("\f", $text) as $page) {
            // every line that is only the issue number, the same reading as HachayolParser::issueOnPage
            if (preg_match_all('/^\s*(\d{3,4})\s*$/m', $page, $lines)) {
                foreach ($lines[1] as $n) {
                    if (! self::isYear($n)) {
                        $found[$n] = $n;
                    }
                }
            }
            if (preg_match_all('/hachayol\s*#?\s*(\d{3,4})\b/i', $page, $m)) {
                foreach ($m[1] as $hit) {
                    if (! self::isYear($hit)) {
                        $found[$hit] = $hit;
                    }
                }
            }
        }

        return array_values($found);
    }

    private static function isYear(string $n): bool
    {
        return preg_match('/^(?:19|20)\d{2}$/', $n) === 1 || preg_match('/^5\d{3}$/', $n) === 1;
    }

    /** Lowercased words of a name, extension removed, so a feature title can be found inside it */
    private static function words(string $label): string
    {
        $label = preg_replace('/\.[A-Za-z0-9]{1,8}$/', '', $label) ?? $label;
        $label = strtolower($label);
        $label = preg_replace('/[^a-z]+/i', ' ', $label) ?? $label;

        return trim((string) preg_replace('/\s+/', ' ', $label));
    }

    /**
     * A file-name memory wins over a folder memory. Two folders that were saved to different places disagree.
     *
     * @param  list<array{kind?:string, text?:string, feature?:?string, page_key?:?string, issue?:?string}>  $memory
     * @return array{feature:?string, page_key:?string, issue:?string}|null
     */
    private static function memoryHit(string $path, array $memory): ?array
    {
        $parts = array_values(array_filter(explode('/', $path), fn ($p) => $p !== ''));
        if ($parts === []) {
            return null;
        }
        $filePhrase = self::phrase((string) array_pop($parts));
        $folderPhrases = [];
        foreach ($parts as $folder) {
            $phrase = self::phrase($folder);
            if ($phrase !== null) {
                $folderPhrases[] = $phrase;
            }
        }

        $fileHit = null;
        $folderHits = [];
        foreach ($memory as $row) {
            $text = (string) ($row['text'] ?? '');
            if ($text === '') {
                continue;
            }
            if (($row['kind'] ?? '') === 'file' && $filePhrase !== null && self::similar($text, $filePhrase)) {
                $fileHit = $row;
            }
            if (($row['kind'] ?? '') === 'folder') {
                foreach ($folderPhrases as $phrase) {
                    if (self::similar($text, $phrase)) {
                        $folderHits[$text] = $row;
                    }
                }
            }
        }
        if ($fileHit !== null) {
            return self::memoryRow($fileHit);
        }
        if ($folderHits === []) {
            return null;
        }
        $kinds = [];
        foreach ($folderHits as $row) {
            $kinds[(string) ($row['feature'] ?? '').'|'.(string) ($row['page_key'] ?? '').'|'.(string) ($row['issue'] ?? '')] = $row;
        }

        return count($kinds) === 1 ? self::memoryRow(array_values($kinds)[0]) : null;
    }

    /** @return array{feature:?string, page_key:?string, issue:?string} */
    private static function memoryRow(array $row): array
    {
        $feature = isset($row['feature']) && is_string($row['feature']) && isset(HachayolParser::FEATURES[$row['feature']]) ? $row['feature'] : null;
        $page = isset($row['page_key']) && is_string($row['page_key']) && $row['page_key'] !== '' ? $row['page_key'] : null;
        $issue = isset($row['issue']) && is_string($row['issue']) && preg_match('/^\d{3,4}$/', $row['issue']) && ! self::isYear($row['issue']) ? $row['issue'] : null;

        return ['feature' => $feature, 'page_key' => $page, 'issue' => $issue];
    }
}
