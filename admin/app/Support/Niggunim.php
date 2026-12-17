<?php

namespace App\Support;

use App\Models\PageBlock;
use App\Models\PageFileRule;
use App\Models\Upload;
use App\Models\User;
use App\Services\PageFileLinker;
use Illuminate\Support\Collection;

/**
 * Niggunim on the site (each week's i{issue}niggun page), grouped by the Hebrew year of that Hachayol issue.
 * The year is read from the issue's own date. Nothing else is treated as a year.
 */
class Niggunim
{
    public const UNKNOWN = 'unknown';

    /** Extensions a niggun file may be replaced with: the audio, video, and PDFs already on these pages. */
    public const EXTENSIONS = ['pdf', 'mp3', 'mp4', 'm4a', 'wav', 'ogg', 'aac', 'mov', 'm4v', 'webm'];

    /**
     * Hebrew years written in the issue date (5600–6000), in the order they appear.
     *
     * @return list<string>
     */
    public static function yearsIn(string $text): array
    {
        preg_match_all('/\b(5[6-9]\d{2}|6000)\b/', $text, $m);

        return array_values(array_unique($m[1]));
    }

    /** The "Source:" line on a feature page, which the issue date is copied into. Empty when there is none. */
    public static function sourceLine(string $html): ?string
    {
        if (! preg_match('/class="srcline"[^>]*>\s*Source:\s*([^<]*)/i', $html, $m)) {
            return null;
        }
        $text = trim(html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8'));

        return $text === '' ? null : $text;
    }

    /**
     * One Hebrew year for an issue, or null when it cannot be read without guessing.
     * The Hachayol bar date wins. When that date has no year, the Source lines of that issue's features are used.
     * Two different years, or none, means unknown.
     *
     * @param  list<string>  $barLabels
     * @param  list<string>  $sourceLines
     */
    public static function yearFrom(array $barLabels, array $sourceLines): ?string
    {
        $fromBars = self::uniqueYears($barLabels);
        if (count($fromBars) === 1) {
            return $fromBars[0];
        }
        if (count($fromBars) > 1) {
            return null;
        }
        $fromSources = self::uniqueYears($sourceLines);

        return count($fromSources) === 1 ? $fromSources[0] : null;
    }

    public static function isNiggunKey(string $key): bool
    {
        return preg_match('/^i\d+niggun$/', $key) === 1;
    }

    public static function isImage(Upload $upload): bool
    {
        $mime = strtolower((string) $upload->mime_type);
        $ext = strtolower(pathinfo($upload->original_name, PATHINFO_EXTENSION));

        return str_starts_with($mime, 'image/') || in_array($ext, ['jpg', 'jpeg', 'png', 'gif', 'webp', 'svg'], true);
    }

    /**
     * @return array{years: list<array{key:string,label:string,count:int}>, selected: ?string, missing: ?string, niggunim: list<array>}
     */
    public static function forSite(int $siteId, ?string $year, User $user): array
    {
        $blocks = PageBlock::where('site_id', $siteId)->get();
        [$niggunBlocks, $barsByIssue, $sourcesByIssue] = self::issueNotes($blocks);
        $uploadsByBlock = self::uploadsFor($siteId, $niggunBlocks);
        $rulesByBlock = self::rulesFor($niggunBlocks);

        return self::yearView(self::grouped($niggunBlocks, $barsByIssue, $sourcesByIssue, $uploadsByBlock, $rulesByBlock, $user), $year);
    }

    /**
     * @param  iterable<int, PageBlock>  $blocks
     * @return array{0: array<string, PageBlock>, 1: array<string, list<string>>, 2: array<string, list<string>>}
     */
    private static function issueNotes(iterable $blocks): array
    {
        $niggunBlocks = [];
        $barsByIssue = [];
        $sourcesByIssue = [];
        foreach ($blocks as $block) {
            if (preg_match('/^i(\d+)niggun$/', $block->block_key, $m)) {
                $niggunBlocks[$m[1]] = $block;
            }
            $part = FileScopes::partOf($block->block_key);
            if ($part) {
                $source = self::sourceLine($block->html);
                if ($source !== null) {
                    $sourcesByIssue[$part[0]][] = $source;
                }
            }
            if (str_contains($block->html, 'hachayolbar')) {
                foreach (PageFiles::bars($block->html) as $bar) {
                    if ($bar['issue'] !== null && $bar['label'] !== '') {
                        $barsByIssue[$bar['issue']][] = $bar['label'];
                    }
                }
            }
        }

        return [$niggunBlocks, $barsByIssue, $sourcesByIssue];
    }

    /**
     * @param  array<string, PageBlock>  $niggunBlocks
     * @return array<int, list<Upload>>
     */
    private static function uploadsFor(int $siteId, array $niggunBlocks): array
    {
        $byId = [];
        foreach ($niggunBlocks as $block) {
            $byId[$block->id] = $block;
        }
        $uploadsByBlock = [];
        if ($byId === []) {
            return $uploadsByBlock;
        }
        $uploads = Upload::withTrashed()
            ->where('site_id', $siteId)
            ->where(function ($q) use ($byId, $niggunBlocks) {
                $q->whereIn('page_block_id', array_keys($byId))
                    ->orWhereIn('page_key', array_map(fn ($b) => $b->block_key, $niggunBlocks));
            })
            ->orderBy('id')
            ->get();
        foreach ($uploads as $upload) {
            $block = $byId[$upload->page_block_id] ?? null;
            if (! $block && $upload->page_key) {
                foreach ($niggunBlocks as $candidate) {
                    if ($candidate->block_key === $upload->page_key) {
                        $block = $candidate;
                        break;
                    }
                }
            }
            if ($block) {
                $uploadsByBlock[$block->id][] = $upload;
            }
        }

        return $uploadsByBlock;
    }

    /**
     * @param  array<string, PageBlock>  $niggunBlocks
     * @return array<int, array<string, PageFileRule>>
     */
    private static function rulesFor(array $niggunBlocks): array
    {
        $ids = [];
        foreach ($niggunBlocks as $block) {
            $ids[$block->id] = $block;
        }
        $rulesByBlock = [];
        if ($ids === []) {
            return $rulesByBlock;
        }
        foreach (PageFileRule::whereIn('page_block_id', array_keys($ids))->get() as $rule) {
            $rulesByBlock[(int) $rule->page_block_id][$rule->ref] = $rule;
        }

        return $rulesByBlock;
    }

    /**
     * @param  array<string, PageBlock>  $niggunBlocks
     * @param  array<string, list<string>>  $barsByIssue
     * @param  array<string, list<string>>  $sourcesByIssue
     * @param  array<int, list<Upload>>  $uploadsByBlock
     * @param  array<int, array<string, PageFileRule>>  $rulesByBlock
     * @return array<string, list<array<string, mixed>>>
     */
    private static function grouped(array $niggunBlocks, array $barsByIssue, array $sourcesByIssue, array $uploadsByBlock, array $rulesByBlock, User $user): array
    {
        $linker = app(PageFileLinker::class);
        $groups = [];
        foreach ($niggunBlocks as $issue => $block) {
            $bars = $barsByIssue[$issue] ?? [];
            $yearKey = self::yearFrom($bars, $sourcesByIssue[$issue] ?? []) ?? self::UNKNOWN;
            $label = $bars[0] ?? null;
            if ($label === null) {
                $own = self::sourceLine($block->html);
                $label = $own ? 'Hachayol #'.$issue.' · '.$own : 'Hachayol #'.$issue;
            }
            $groups[$yearKey][] = [
                'key' => $block->block_key,
                'issue' => (string) $issue,
                'title' => $block->heading() ?: 'Niggun',
                'issue_label' => $label,
                'year' => $yearKey === self::UNKNOWN ? null : $yearKey,
                'files' => self::filesFor(
                    $block,
                    collect($rulesByBlock[(int) $block->id] ?? []),
                    $uploadsByBlock[$block->id] ?? [],
                    $user,
                    $linker,
                ),
            ];
        }

        return $groups;
    }

    /**
     * @param  array<string, list<array<string, mixed>>>  $groups
     * @return array{years: list<array{key:string,label:string,count:int}>, selected: ?string, missing: ?string, niggunim: list<array>, current: ?array}
     */
    private static function yearView(array $groups, ?string $year): array
    {
        foreach ($groups as &$rows) {
            usort($rows, fn ($a, $b) => (int) $b['issue'] <=> (int) $a['issue']);
        }
        unset($rows);

        $yearNumbers = array_values(array_filter(array_keys($groups), fn ($key) => $key !== self::UNKNOWN));
        rsort($yearNumbers, SORT_NUMERIC);
        $years = [];
        foreach ($yearNumbers as $key) {
            $years[] = ['key' => (string) $key, 'label' => (string) $key, 'count' => count($groups[$key])];
        }
        if (isset($groups[self::UNKNOWN])) {
            $years[] = ['key' => self::UNKNOWN, 'label' => 'Year unknown', 'count' => count($groups[self::UNKNOWN])];
        }

        $selected = $year !== null && isset($groups[$year]) ? $year : null;
        $current = null;
        if ($selected !== null) {
            foreach ($years as $row) {
                if ($row['key'] === $selected) {
                    $current = $row;
                    break;
                }
            }
        }

        return [
            'years' => $years,
            'selected' => $selected,
            'missing' => $year !== null && $selected === null ? $year : null,
            'niggunim' => $selected ? $groups[$selected] : [],
            'current' => $current,
        ];
    }

    /**
     * Audio, video, and PDF files of one niggun. Page pictures are not niggun files.
     * An upload that only sits behind a link already listed is not listed again.
     *
     * @param  Collection<string, PageFileRule>  $rules
     * @param  list<Upload>  $uploads
     * @return list<array{kind:string,ref:?string,upload_id:?int,label:string,path:string,removed:bool,can_delete:bool,can_restore:bool}>
     */
    private static function filesFor(PageBlock $block, Collection $rules, array $uploads, User $user, PageFileLinker $linker): array
    {
        $files = [];
        $links = array_values(array_filter(PageFiles::list($block->html), fn ($f) => $f['kind'] === 'file'));
        foreach ($links as $link) {
            $rule = $rules[$link['ref']] ?? null;
            $removed = (bool) ($rule->removed ?? false);
            $label = $link['label'] !== '' ? $link['label'] : basename($link['path']);
            $files[] = [
                'kind' => 'link',
                'ref' => $link['ref'],
                'upload_id' => null,
                'label' => $label,
                'path' => $link['path'],
                'removed' => $removed,
                'can_delete' => ! $removed,
                'can_restore' => $removed,
            ];
        }

        foreach ($uploads as $upload) {
            if (self::isImage($upload)) {
                continue;
            }
            if (! $upload->trashed() && self::backsLink($upload, $links, $linker)) {
                continue;
            }
            if ($upload->trashed() && ! $upload->canBeRestoredBy($user)) {
                continue;
            }
            $files[] = [
                'kind' => 'upload',
                'ref' => null,
                'upload_id' => $upload->id,
                'label' => $upload->original_name,
                'path' => $upload->original_name,
                'removed' => $upload->trashed(),
                'can_delete' => $upload->canBeDeletedBy($user),
                'can_restore' => $upload->canBeRestoredBy($user),
            ];
        }

        return $files;
    }

    /** @param list<array{ref:string}> $links */
    private static function backsLink(Upload $upload, array $links, PageFileLinker $linker): bool
    {
        $one = collect([$upload]);
        foreach ($links as $link) {
            if ($linker->uploadFor(substr($link['ref'], 5), $one)) {
                return true;
            }
        }

        return false;
    }

    /** @param  list<string>  $texts */
    private static function uniqueYears(array $texts): array
    {
        $years = [];
        foreach ($texts as $text) {
            foreach (self::yearsIn((string) $text) as $found) {
                $years[$found] = true;
            }
        }

        return array_keys($years);
    }
}
