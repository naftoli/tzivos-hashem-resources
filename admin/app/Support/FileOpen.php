<?php

namespace App\Support;

use App\Models\PageBlock;
use App\Models\PageFileRule;
use App\Models\Upload;
use App\Services\PageFileLinker;
use Illuminate\Support\Collection;

/**
 * The same settings the page uses, checked again when the file itself is asked for,
 * so a hidden link or a missing Download button can't be worked around.
 */
class FileOpen
{
    public static function allows(PageFileLinker $links, Upload $upload, string $role, bool $download): bool
    {
        $uploads = ApprovedUploads::forSite($upload->site_id);
        $check = fn ($rule) => $download ? $rule->canDownload($role) : $rule->visibleToRole($role);
        $own = self::ownLinks($links, $upload, $uploads, $check);
        if ($own === null) {
            return false;
        }

        $scopes = FileScopes::load($upload->site_id);
        $part = $upload->page_key ? $scopes->forPart($upload->page_key) : null;
        if ($part && ! $check($part)) {
            return false;
        }

        return ! self::barRefuses($links, $upload, $uploads, $scopes, $own, $check);
    }

    /** Is this upload the PDF of a Hachayol bar? */
    public static function isBar(PageFileLinker $links, Upload $upload): bool
    {
        $uploads = ApprovedUploads::forSite($upload->site_id);
        foreach (self::barBlocks($upload->site_id) as $block) {
            foreach (PageFiles::bars($block->html) as $bar) {
                if (self::pointsAt($links, $bar['href'], $uploads, $upload)) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * May this person view the Hachayol bar PDF at this site path (like pdfs/666.pdf)?
     *
     * @return array{message: string, status: int}|null a refusal, or null when the file may be opened
     */
    public static function refuseBar(string $href, int $siteId, string $role): ?array
    {
        if (! PageFiles::isSitePath($href)) {
            return ['message' => 'Not a file on the site.', 'status' => 404];
        }

        $scopes = FileScopes::load($siteId);
        $found = false;
        foreach (self::barBlocks($siteId) as $block) {
            foreach (PageFiles::bars($block->html) as $bar) {
                if (html_entity_decode($bar['href'], ENT_QUOTES) !== $href) {
                    continue;
                }
                $found = true;
                if ($bar['issue'] !== null && $scopes->issueIsOff($bar['issue'])) {
                    return ['message' => "You don't have access to this file right now.", 'status' => 403];
                }
                $own = PageFileRule::where('page_block_id', $block->id)->where('ref', 'link:'.$bar['href'])->first();
                $rule = $own ?? ($bar['issue'] !== null ? $scopes->forIssue($bar['issue']) : null);
                if ($rule && ! $rule->visibleToRole($role)) {
                    return ['message' => "You don't have access to this file right now.", 'status' => 403];
                }
            }
        }
        if (! $found) {
            return ['message' => 'No Hachayol with that file.', 'status' => 404];
        }

        return null;
    }

    /** @return Collection<int, PageBlock> */
    private static function barBlocks(int $siteId): Collection
    {
        return PageBlock::where('site_id', $siteId)->where('html', 'like', '%class="hachayolbar"%')->get(['id', 'html']);
    }

    /**
     * Link rules on this site. Null means one of them refuses this open.
     * The map is the rules that belong to a single file, so a whole-issue rule does not also apply.
     *
     * @param  Collection<int, Upload>  $uploads
     * @return array<string, true>|null
     */
    private static function ownLinks(PageFileLinker $links, Upload $upload, Collection $uploads, callable $check): ?array
    {
        $rules = PageFileRule::query()
            ->where('ref', 'like', 'link:%')
            ->whereHas('pageBlock', fn ($q) => $q->where('site_id', $upload->site_id))
            ->get();
        $own = [];
        foreach ($rules as $rule) {
            $own[$rule->page_block_id.'|'.$rule->ref] = true;
            if (self::pointsAt($links, substr($rule->ref, 5), $uploads, $upload) && ! $check($rule)) {
                return null;
            }
        }

        return $own;
    }

    /**
     * @param  Collection<int, Upload>  $uploads
     * @param  array<string, true>  $own
     */
    private static function barRefuses(PageFileLinker $links, Upload $upload, Collection $uploads, FileScopes $scopes, array $own, callable $check): bool
    {
        foreach (self::barBlocks($upload->site_id) as $block) {
            foreach (PageFiles::bars($block->html) as $bar) {
                if ($bar['issue'] === null) {
                    continue;
                }
                if ($scopes->issueIsOff($bar['issue'])) {
                    if (self::pointsAt($links, $bar['href'], $uploads, $upload)) {
                        return true;
                    }

                    continue;
                }
                if (isset($own[$block->id.'|link:'.$bar['href']])) {
                    continue;
                }
                $rule = $scopes->forIssue($bar['issue']);
                if (! $rule) {
                    continue;
                }
                if (self::pointsAt($links, $bar['href'], $uploads, $upload) && ! $check($rule)) {
                    return true;
                }
            }
        }

        return false;
    }

    /** @param  Collection<int, Upload>  $uploads */
    private static function pointsAt(PageFileLinker $links, string $href, Collection $uploads, Upload $upload): bool
    {
        $hit = $links->uploadFor($href, $uploads);

        return $hit && $hit->id === $upload->id;
    }
}
