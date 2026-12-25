<?php

namespace App\Support;

use App\Models\PageBlock;
use App\Models\Site;
use App\Models\Upload;
use Illuminate\Support\Collection;

/** Pages and files the signed-in person may see, best matches first. */
class SiteSearch
{
    /**
     * A query shorter than two characters matches nothing.
     *
     * @param  Collection<int, Upload>  $uploads
     * @return list<array{t: string, g: string, k: string, href: ?string}>
     */
    public static function results(Site $site, string $q, string $role, Collection $uploads): array
    {
        $q = trim($q);
        if (mb_strlen($q) < 2) {
            return [];
        }

        $needle = mb_strtolower($q);
        $results = [];
        $scopes = FileScopes::load($site->id);
        $listed = PageBlock::query()->where('site_id', $site->id)->orderBy('position')->get(['block_key', 'html']);
        $onSite = null;
        $found = [];
        foreach ($listed as $block) {
            if (StaffPages::is($block->block_key)) {
                $onSite = StaffPages::reachable($site->id, $listed);
                break;
            }
        }
        foreach ($listed as $block) {
            if ($scopes->partIsRemoved($block->block_key) || ($onSite !== null && ! StaffPages::visible($block->block_key, $onSite))) {
                continue;
            }
            $title = PageHeading::fromHtml($block->html, $block->block_key);
            $text = mb_strtolower(trim(preg_replace('/\s+/u', ' ', strip_tags($block->html)) ?? ''));
            $inTitle = mb_stripos($title, $q) !== false;
            $inText = mb_stripos($text, $needle) !== false;
            if (! $inTitle && ! $inText) {
                continue;
            }
            // A Hiskashrus copy of a Yom Tov page that is already in the results
            if (isset($found[HiskashrusYomTov::originalOf($block->block_key) ?? ''])) {
                continue;
            }
            $found[$block->block_key] = true;
            $results[] = ['rank' => $inTitle ? 0 : 1, 't' => $title, 'g' => $block->block_key, 'k' => 'Page', 'href' => null];
            if (count($results) >= 40) {
                break;
            }
        }

        foreach ($uploads as $upload) {
            if (! $upload->isApproved() || mb_stripos($upload->original_name, $q) === false || ! $upload->visibleToRole($role)) {
                continue;
            }
            $results[] = [
                'rank' => 2,
                't' => $upload->original_name,
                'g' => '',
                'k' => 'File',
                'href' => SiteApi::file($upload->id),
            ];
        }

        usort($results, fn ($a, $b) => $a['rank'] <=> $b['rank'] ?: mb_strlen($a['t']) <=> mb_strlen($b['t']));
        $results = array_slice($results, 0, 20);
        foreach ($results as &$row) {
            unset($row['rank']);
        }

        return $results;
    }
}
