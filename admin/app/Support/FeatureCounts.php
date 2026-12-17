<?php

namespace App\Support;

use App\Models\PageBlock;

/**
 * The Parsha list says how many features each week has ("8 features").
 * Count what this person really sees on that week's page now
 * (Full, the week, each feature's switch, Choose weeks, Remove, who can see):
 * "0 available" when none.
 * A week with no Hachayol yet stays blank; one added later gets its count too.
 */
class FeatureCounts
{
    public static function apply(string $html, int $siteId, string $role, FileScopes $scopes): string
    {
        $pattern = '/(<button class="sc[^"]*" data-go="(dp[A-Za-z0-9]+)"><b>.*?<\/b><span>)(\d+ (?:features?|available)|)(<\/span>)/s';
        if (! preg_match_all($pattern, $html, $all)) {
            return $html;
        }
        $blocks = PageBlock::with('fileRules')->where('site_id', $siteId)->whereIn('block_key', array_unique($all[2]))->get()->keyBy('block_key');

        return preg_replace_callback($pattern, function ($m) use ($blocks, $role, $scopes) {
            $b = $blocks[$m[2]] ?? null;
            $n = 0;
            if ($b && ! $scopes->partIsRemoved($b->block_key)) {
                $page = PageFiles::apply($b->html, $b->fileRules, $role, $scopes, $b->block_key);
                $n = preg_match_all('/<button class="card[\s"]/', $page);
            }

            if ($m[3] === '' && $n === 0) {
                return $m[0];
            }

            return $m[1].($n === 0 ? '0 available' : $n.' '.($n === 1 ? 'feature' : 'features')).$m[4];
        }, $html) ?? $html;
    }
}
