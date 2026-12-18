<?php

namespace App\Support;

use App\Models\Language;
use App\Models\Site;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

/**
 * One Google Sheet for every language on a site. Each language is its own tab.
 * The link people paste is never fetched. Only the spreadsheet id is kept, and
 * the file is always downloaded from docs.google.com.
 */
class GoogleSheet
{
    public const UNREADABLE = "Couldn't read that Google Sheet. Make sure its sharing is set to 'Anyone with the link can view' and try again.";

    /** @var array<string, array{native: list<string>, codes: list<string>}> */
    private const ALIASES = [
        'hebrew' => ['native' => ['עברית'], 'codes' => ['he']],
        'spanish' => ['native' => ['español', 'espanol'], 'codes' => ['es']],
        'yiddish' => ['native' => ['ייִדיש', 'יידיש', 'אידיש'], 'codes' => ['yi']],
        'heimishe yiddish' => ['native' => ['היימישע אידיש'], 'codes' => []],
        'portuguese' => ['native' => ['português', 'portugues'], 'codes' => ['pt']],
        'italian' => ['native' => ['italiano'], 'codes' => ['it']],
        'russian' => ['native' => ['русский'], 'codes' => ['ru']],
        'french' => ['native' => ['français', 'francais'], 'codes' => ['fr']],
        'german' => ['native' => ['deutsch'], 'codes' => ['de']],
        'arabic' => ['native' => ['العربية'], 'codes' => ['ar']],
        'chinese' => ['native' => ['中文'], 'codes' => ['zh']],
        'dutch' => ['native' => ['nederlands'], 'codes' => ['nl']],
        'farsi' => ['native' => ['فارسی'], 'codes' => ['fa']],
        'persian' => ['native' => ['فارسی'], 'codes' => ['fa']],
        'polish' => ['native' => ['polski'], 'codes' => ['pl']],
        'ukrainian' => ['native' => ['українська'], 'codes' => ['uk']],
    ];

    public static function storedUrl(?string $url): ?string
    {
        $url = trim((string) $url);

        return $url !== '' && self::spreadsheetId($url) !== null ? $url : null;
    }

    /** The id from a Google Sheets link, or null when the link is not one. */
    public static function spreadsheetId(string $url): ?string
    {
        $url = trim($url);
        if ($url === '' || strlen($url) > 2000 || preg_match('/[\x00-\x20]/', $url)) {
            return null;
        }
        if (! preg_match('#\Ahttps://docs\.google\.com/spreadsheets/d/([A-Za-z0-9_-]{1,128})(?:[/?\#].*)?\z#', $url, $m)) {
            return null;
        }

        return $m[1];
    }

    public static function exportUrl(string $spreadsheetId): string
    {
        if (! preg_match('/\A[A-Za-z0-9_-]{1,128}\z/', $spreadsheetId)) {
            throw new RuntimeException('Paste a Google Sheets link, like the one from the address bar.');
        }

        return 'https://docs.google.com/spreadsheets/d/'.$spreadsheetId.'/export?format=xlsx';
    }

    public static function redirectHostAllowed(string $host): bool
    {
        $host = strtolower(rtrim($host, '.'));
        if ($host === '' || str_contains($host, '..')) {
            return false;
        }

        return $host === 'docs.google.com'
            || $host === 'googleusercontent.com'
            || str_ends_with($host, '.googleusercontent.com')
            || $host === 'google.com'
            || str_ends_with($host, '.google.com');
    }

    /** Names a tab may use for this language. A custom tab name replaces the others. */
    public static function matchLabels(Language $language): array
    {
        $custom = trim((string) $language->google_sheet_tab);
        if ($custom !== '') {
            return self::uniqueLabels([$custom]);
        }

        $labels = [$language->name];
        $alias = self::ALIASES[mb_strtolower(trim($language->name))] ?? null;
        if ($alias) {
            foreach ($alias['native'] as $native) {
                $labels[] = $native;
            }
            foreach ($alias['codes'] as $code) {
                $labels[] = $code;
            }
        }

        return self::uniqueLabels($labels);
    }

    /** Short list for the screen: the language name, its own name, and its short code. */
    public static function hint(Language $language): string
    {
        $parts = [trim($language->name)];
        $alias = self::ALIASES[mb_strtolower(trim($language->name))] ?? null;
        if ($alias) {
            if (($alias['native'][0] ?? '') !== '') {
                $parts[] = $alias['native'][0];
            }
            if (($alias['codes'][0] ?? '') !== '') {
                $parts[] = $alias['codes'][0];
            }
        }
        $parts = array_values(array_unique($parts));
        if (count($parts) === 1) {
            return $parts[0];
        }
        $last = array_pop($parts);

        return implode(', ', $parts).', or '.$last;
    }

    /**
     * @param  list<array{name: string, rows: list<list<string>>}>  $sheets
     * @return array{name: string, rows: list<list<string>>}|null
     */
    public static function findTab(Language $language, array $sheets): ?array
    {
        $wanted = [];
        foreach (self::matchLabels($language) as $label) {
            $wanted[self::norm($label)] = true;
        }
        foreach ($sheets as $sheet) {
            $name = self::norm((string) ($sheet['name'] ?? ''));
            if ($name !== '' && isset($wanted[$name])) {
                return $sheet;
            }
        }

        return null;
    }

    public static function buildMaster(int $siteId): string
    {
        $languages = Language::query()->where('site_id', $siteId)->orderBy('name')->get();
        if ($languages->isEmpty()) {
            throw new RuntimeException('Add a language first.');
        }
        $catalog = SiteStrings::forSite($siteId);
        $used = [];
        $sheets = [];
        foreach ($languages as $language) {
            $preferred = trim((string) $language->google_sheet_tab);
            if ($preferred === '') {
                $preferred = $language->name;
            }
            $saved = [];
            foreach ($language->translations()->get(['source_key', 'translation']) as $row) {
                $saved[$row->source_key] = (string) $row->translation;
            }
            $rows = [['ID', 'English', 'Translation']];
            foreach ($catalog as $english) {
                $key = SiteStrings::key($english);
                $rows[] = [$key, $english, $saved[$key] ?? ''];
            }
            $sheets[] = [
                'name' => self::uniqueSheetName($preferred, $used),
                'rows' => $rows,
                'widths' => [0, 48, 48],
                'hidden' => [1],
            ];
        }

        return Xlsx::build($sheets);
    }

    /**
     * @return array{summary: string, lines: list<string>}
     */
    public static function syncAll(Site $site, int $userId): array
    {
        $languages = Language::query()->where('site_id', $site->id)->orderBy('name')->get();
        if ($languages->isEmpty()) {
            throw new RuntimeException('Add a language first.');
        }
        $sheets = self::sheets(self::download(self::requireUrl($site)));
        $catalog = SiteStrings::forSite($site->id);
        $synced = 0;
        $lines = [];
        foreach ($languages as $language) {
            $tab = self::findTab($language, $sheets);
            if ($tab === null) {
                $lines[] = $language->name.': no matching tab, so nothing was changed';

                continue;
            }
            try {
                $count = self::importTab($language, $tab['rows'], $catalog, $userId);
            } catch (RuntimeException $e) {
                $lines[] = $language->name.': '.$e->getMessage().' Nothing was changed.';

                continue;
            }
            $synced++;
            $word = $count === 1 ? 'translation' : 'translations';
            $lines[] = $language->name.': '.$count.' '.$word;
        }
        $summary = $synced === 0
            ? 'Nothing was changed.'
            : 'Synced '.$synced.' '.($synced === 1 ? 'language' : 'languages').' from the Google Sheet.';

        return ['summary' => $summary, 'lines' => $lines];
    }

    public static function syncOne(Language $language, int $userId): int
    {
        $site = $language->relationLoaded('site') ? $language->site : Site::query()->find($language->site_id);
        if (! $site instanceof Site) {
            throw new RuntimeException('Add the Google Sheet link on the Languages page first.');
        }
        $sheets = self::sheets(self::download(self::requireUrl($site)));
        $tab = self::findTab($language, $sheets);
        if ($tab === null) {
            $custom = trim((string) $language->google_sheet_tab);
            if ($custom !== '') {
                throw new RuntimeException('Couldn\'t find a tab named '.$custom.'. Nothing was changed.');
            }
            throw new RuntimeException('Couldn\'t find a tab for '.$language->name.'. Add a tab named '.self::hint($language).'. Nothing was changed.');
        }

        return self::importTab($language, $tab['rows'], SiteStrings::forSite($language->site_id), $userId);
    }

    public static function download(string $url): string
    {
        $id = self::spreadsheetId($url);
        if ($id === null) {
            throw new RuntimeException('Paste a Google Sheets link, like the one from the address bar.');
        }

        try {
            $response = Http::timeout(25)
                ->connectTimeout(10)
                ->withOptions([
                    'allow_redirects' => [
                        'max' => 5,
                        'strict' => false,
                        'referer' => false,
                        'protocols' => ['https'],
                        'track_redirects' => true,
                        'on_redirect' => function ($request, $response, $uri): void {
                            $host = is_object($uri) && method_exists($uri, 'getHost')
                                ? (string) $uri->getHost()
                                : (string) parse_url((string) $uri, PHP_URL_HOST);
                            if (! self::redirectHostAllowed($host)) {
                                throw new RuntimeException(self::UNREADABLE);
                            }
                        },
                    ],
                ])
                ->withHeaders([
                    'Accept' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet, application/octet-stream, */*',
                ])
                ->get(self::exportUrl($id));
        } catch (Throwable $e) {
            if (self::isUnreadable($e)) {
                throw new RuntimeException(self::UNREADABLE);
            }
            throw new RuntimeException("Couldn't download that Google Sheet. Try again in a moment.");
        }

        return self::bytes($response);
    }

    /**
     * @param  list<list<string>>  $rows
     * @param  list<string>  $catalog
     */
    public static function importTab(Language $language, array $rows, array $catalog, int $userId): int
    {
        $parsed = TranslationSheet::fromRows($rows, $catalog);

        return DB::transaction(fn () => $language->replaceTranslations($parsed, $userId));
    }

    private static function requireUrl(Site $site): string
    {
        $url = self::storedUrl($site->google_sheet_url);
        if ($url === null) {
            throw new RuntimeException('Add the Google Sheet link on the Languages page first.');
        }

        return $url;
    }

    /** @return list<array{name: string, rows: list<list<string>>}> */
    private static function sheets(string $bytes): array
    {
        $path = tempnam(sys_get_temp_dir(), 'gsheet');
        if ($path === false) {
            throw new RuntimeException("Couldn't read that Google Sheet. Try again in a moment.");
        }
        file_put_contents($path, $bytes);
        try {
            if (! Xlsx::isWorkbook($path)) {
                throw new RuntimeException(self::looksLikeHtml($bytes) ? self::UNREADABLE : "Couldn't read that Google Sheet. Check the link and try again.");
            }

            return Xlsx::read($path);
        } catch (RuntimeException $e) {
            if ($e->getMessage() === self::UNREADABLE) {
                throw $e;
            }
            if (self::looksLikeHtml($bytes)) {
                throw new RuntimeException(self::UNREADABLE);
            }
            throw new RuntimeException("Couldn't read that Google Sheet. Check the link and try again.");
        } finally {
            @unlink($path);
        }
    }

    private static function bytes(Response $response): string
    {
        $body = $response->body();
        if (in_array($response->status(), [401, 403], true) || self::htmlResponse($response)) {
            throw new RuntimeException(self::UNREADABLE);
        }
        if ($response->successful() && str_starts_with($body, 'PK')) {
            return $body;
        }
        if (self::looksLikeHtml($body)) {
            throw new RuntimeException(self::UNREADABLE);
        }
        throw new RuntimeException($response->successful()
            ? "Couldn't read that Google Sheet. Check the link and try again."
            : "Couldn't download that Google Sheet. Try again in a moment.");
    }

    private static function htmlResponse(Response $response): bool
    {
        $type = strtolower((string) $response->header('Content-Type'));

        return str_contains($type, 'text/html') || str_contains($type, 'application/xhtml');
    }

    private static function looksLikeHtml(string $body): bool
    {
        $head = strtolower(substr(ltrim($body), 0, 64));

        return str_starts_with($head, '<!doctype html')
            || str_starts_with($head, '<html')
            || str_starts_with($head, '<head')
            || str_starts_with($head, '<body');
    }

    private static function isUnreadable(Throwable $e): bool
    {
        for ($current = $e; $current; $current = $current->getPrevious()) {
            if ($current->getMessage() === self::UNREADABLE) {
                return true;
            }
        }

        return false;
    }

    /** @param  list<string>  $labels */
    private static function uniqueLabels(array $labels): array
    {
        $out = [];
        $seen = [];
        foreach ($labels as $label) {
            foreach ([$label, self::safeSheetName($label)] as $candidate) {
                $candidate = trim($candidate);
                $key = self::norm($candidate);
                if ($key === '' || isset($seen[$key])) {
                    continue;
                }
                $seen[$key] = true;
                $out[] = $candidate;
            }
        }

        return $out;
    }

    /** @param  array<string, true>  $used */
    private static function uniqueSheetName(string $preferred, array &$used): string
    {
        $base = self::safeSheetName($preferred);
        $name = $base;
        $n = 2;
        while (isset($used[self::norm($name)])) {
            $suffix = ' '.$n;
            $name = mb_substr($base, 0, 31 - mb_strlen($suffix)).$suffix;
            $n++;
        }
        $used[self::norm($name)] = true;

        return $name;
    }

    private static function safeSheetName(string $name): string
    {
        $name = preg_replace('/[:\\\\\\/?*\\[\\]]/u', ' ', $name) ?? $name;
        $name = trim(preg_replace('/\s+/u', ' ', $name) ?? $name);
        $name = trim($name, "'");
        if ($name === '') {
            $name = 'Language';
        }

        return mb_substr($name, 0, 31);
    }

    private static function norm(string $value): string
    {
        return mb_strtolower(trim($value));
    }
}
