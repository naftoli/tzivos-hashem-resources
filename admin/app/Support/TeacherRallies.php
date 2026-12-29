<?php

namespace App\Support;

use App\Models\Rally;
use App\Models\RallyCheck;
use App\Models\RallyLearner;
use App\Support\IndividualRallies;
use App\Support\RallyProgress;

/** Anyone's rally list. Signed-in people also keep a personal checklist, stored by email. */
class TeacherRallies
{
    /**
     * link.jem.tv pages are only a script that opens a JEM player.
     * These are the player addresses in those two pages. The player can be shown here; the short link cannot.
     */
    private const JEM_PLAYERS = [
        'https://link.jem.tv/p1Q2DD' => 'https://videos.jem.tv/video-player?position=750.8839999999618&clip=6448',
        'https://link.jem.tv/MsViRI' => 'https://videos.jem.tv/video-player?clip=8808',
    ];

    /**
     * The Lag BaOmer 5717 page names this HLS stream in its public media data.
     * The stream can be played here. The chabad.org page cannot.
     */
    private const STREAMS = [
        'https://www.chabad.org/therebbe/livingtorah/player_cdo/aid/1827342/jewish/Lag-Bomer-Parade.htm' => 'https://hls-vod-cdn.chabad.org/vod/_definst_/smil:smil_cache1/64/6401203.smil/playlist.m3u8?v=22120841',
    ];

    /** @return array{current_id: ?int, progress: array<string, int>, rallies: list<array<string, mixed>>} */
    public static function listFor(?SiteViewer $viewer): array
    {
        $empty = [
            'current_id' => null,
            'progress' => RallyProgress::summary(collect(), []),
            'rallies' => [],
        ];
        if (! IndividualRallies::ensureReady()) {
            return $empty;
        }

        $learnt = [];
        if ($viewer) {
            $learner = self::remember($viewer);
            $learntIds = $learner->checks()->pluck('rally_id')->all();
            $learnt = array_fill_keys($learntIds, true);
        }

        $current = null;
        $rows = [];
        try {
            $rallies = Rally::query()->orderBy('sort_key')->orderBy('id')->get();
        } catch (\Throwable $e) {
            report($e);

            return $empty;
        }
        if (! $viewer) {
            // The week filter is for signed-in people. A signed-out visitor is not told what is coming.
            $rallies->each(fn (Rally $rally) => $rally->week_of = null);
        }
        foreach ($rallies as $rally) {
            if ($rally->is_current) {
                $current = $rally->id;
            }
            $isLearnt = isset($learnt[$rally->id]);
            $links = self::links(is_array($rally->links) ? $rally->links : []);
            $rows[] = [
                'id' => $rally->id,
                'title' => (string) $rally->title,
                'date' => (string) $rally->hebrew_date,
                'year' => (string) $rally->hebrew_year,
                'current' => (bool) $rally->is_current,
                'used' => $rally->scheduled(),
                'learnt' => $isLearnt,
                'status' => RallyProgress::status($rally, $isLearnt),
                'scheduled_week' => $rally->week_of === null ? null : [
                    'start' => $rally->week_of,
                    'name' => ParshaWeeks::name($rally->week_of),
                    'dates' => ParshaWeeks::dates($rally->week_of),
                ],
                'pages' => $rally->pages,
                'links' => $links,
                // The public viewer still reads a one-sicha list for this rally.
                'week' => (string) $rally->title,
                'parsha' => (string) $rally->title,
                'sichos' => [[
                    'title' => (string) $rally->title,
                    'pages' => $rally->pages,
                    'links' => $links,
                ]],
            ];
        }

        return [
            'current_id' => $current,
            'progress' => RallyProgress::summary($rallies, $learnt),
            'rallies' => $rows,
        ];
    }

    public static function setLearnt(SiteViewer $viewer, Rally $rally, bool $learnt): bool
    {
        $learner = self::remember($viewer);
        $where = ['rally_learner_id' => $learner->id, 'rally_id' => $rally->id];
        if ($learnt) {
            RallyCheck::query()->firstOrCreate($where);
        } else {
            RallyCheck::query()->where($where)->delete();
        }

        return $learnt;
    }

    /**
     * A PDF we stored is `file` (opened in the site's viewer).
     * A player we can show on our page is `embed`.
     * Anything else with an address is `href`, opened from our page.
     *
     * @param  list<mixed>  $links
     * @return list<array{label: string, file: ?string, embed: ?string, href: ?string, article: ?string}>
     */
    private static function links(array $links): array
    {
        $out = [];
        foreach ($links as $link) {
            if (! is_array($link)) {
                continue;
            }
            $label = trim((string) ($link['label'] ?? ''));
            if ($label === '') {
                continue;
            }
            $href = trim((string) ($link['href'] ?? ''));
            $out[] = self::present($label, $href);
        }

        return $out;
    }

    /** @return array{label: string, file: ?string, embed: ?string, href: ?string, article: ?string} */
    private static function present(string $label, string $href): array
    {
        $row = ['label' => $label, 'file' => null, 'embed' => null, 'href' => null, 'article' => null];
        if ($href === '' || ! preg_match('#^https?://#i', $href)) {
            return $row;
        }
        $stored = self::articles()[$href] ?? null;
        if (is_string($stored) && str_starts_with($stored, 'file:')) {
            $id = substr($stored, 5);
            if (self::pdfPath($id) !== null) {
                $row['file'] = $id;

                return $row;
            }
        }
        if (is_string($stored) && self::articleHtml($stored) !== null) {
            $row['article'] = $stored;

            return $row;
        }
        if (preg_match('#drive\.google\.com/(?:file/d/|open\?id=)([A-Za-z0-9_-]+)#', $href, $match) && self::pdfPath($match[1]) !== null) {
            $row['file'] = $match[1];

            return $row;
        }
        $player = self::JEM_PLAYERS[$href] ?? self::STREAMS[$href] ?? null;
        if ($player !== null) {
            $row['embed'] = $player;

            return $row;
        }
        $host = strtolower((string) parse_url($href, PHP_URL_HOST));
        if ($host === 'ashreinu.app' || $host === 'videos.jem.tv') {
            $row['embed'] = $href;

            return $row;
        }
        $row['href'] = $href;

        return $row;
    }

    /** A stored sicha PDF, or null. Never a path outside rally-files. */
    public static function pdfPath(string $id): ?string
    {
        if (! preg_match('/^[A-Za-z0-9_-]+$/', $id)) {
            return null;
        }
        $root = realpath(base_path('rally-files'));
        if ($root === false) {
            return null;
        }
        $path = realpath($root.DIRECTORY_SEPARATOR.$id.'.pdf');
        if ($path === false || ! is_file($path) || ! str_starts_with($path, $root.DIRECTORY_SEPARATOR)) {
            return null;
        }
        $handle = fopen($path, 'rb');
        $magic = $handle ? fread($handle, 4) : '';
        if ($handle) {
            fclose($handle);
        }

        return $magic === '%PDF' ? $path : null;
    }

    /** @return array<string, string> source address => article key */
    private static function articles(): array
    {
        static $map = null;
        if ($map === null) {
            $path = database_path('data/rally-articles.json');
            $decoded = is_file($path) ? json_decode((string) file_get_contents($path), true) : [];
            $map = is_array($decoded) ? $decoded : [];
        }

        return $map;
    }

    /** The stored English article, already limited to the words from the source page. */
    public static function articleHtml(string $key): ?string
    {
        if (! preg_match('/^(sie|chabad)-\d+$/', $key)) {
            return null;
        }
        if (! in_array($key, self::articles(), true)) {
            return null;
        }
        $root = realpath(database_path('data/rally-articles'));
        if ($root === false) {
            return null;
        }
        $path = realpath($root.DIRECTORY_SEPARATOR.$key.'.html');
        if ($path === false || ! is_file($path) || ! str_starts_with($path, $root.DIRECTORY_SEPARATOR)) {
            return null;
        }
        $html = file_get_contents($path);

        return is_string($html) && $html !== '' ? $html : null;
    }

    private static function remember(SiteViewer $viewer): RallyLearner
    {
        $learner = RallyLearner::query()->firstOrNew(['email' => strtolower($viewer->email)]);
        $name = trim(str_replace(["\r", "\n"], ' ', (string) $viewer->name));
        if ($name !== '') {
            $learner->name = $name;
        }
        $mashpia = trim((string) $viewer->mashpiaRole);
        if ($mashpia !== '') {
            $learner->mashpia_role = $mashpia;
        }
        $learner->role = $viewer->role;
        $learner->save();

        return $learner;
    }
}
