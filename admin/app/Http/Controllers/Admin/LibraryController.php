<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\CampaignDemographic;
use App\Models\PageBlock;
use App\Models\PageBlockRevision;
use App\Support\Campaigns;
use App\Support\Categories;
use App\Support\CurrentSite;
use App\Support\LibraryTopics;
use App\Support\Sichos;
use App\Support\SitePages;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Add and remove library topics, campaigns, and sub-campaigns, and set which demographic each campaign is for. HQ admin and HQ staff. */
class LibraryController extends Controller
{
    public function index()
    {
        $siteId = CurrentSite::id();
        $home = $this->block($siteId, 'home');
        $campaign = $this->block($siteId, 'campaign');
        $topics = $home ? LibraryTopics::topics($home->html) : null;
        $nodes = [];
        $bases = [];
        $categoryTrees = [];
        if ($home) {
            $bases['home'] = hash('sha256', $home->html);
        }
        if (is_array($topics)) {
            $seenCats = [];
            foreach ($topics as $topic) {
                $go = $topic['go'];
                if ($go === '' || isset($seenCats[$go])) {
                    continue;
                }
                $topicBlock = $this->block($siteId, $go);
                if (! $topicBlock) {
                    continue;
                }
                $seenCats[$go] = true;
                $bases[$go] = hash('sha256', $topicBlock->html);
                $categoryTrees[$go] = $this->categoryNodes($siteId, $go, $topicBlock->html, 0, $seenCats, $bases);
            }
        }
        if ($campaign && Campaigns::cards($campaign->html) !== null) {
            $bases['campaign'] = hash('sha256', $campaign->html);
            $seen = [];
            $nodes = $this->nodes($siteId, 'campaign', $campaign->html, 0, $seen, $bases, $this->demographicMap($siteId));
        }
        $sichosBlock = $this->block($siteId, Sichos::PAGE_KEY);
        $sichos = null;
        if ($sichosBlock) {
            $bases[Sichos::PAGE_KEY] = hash('sha256', $sichosBlock->html);
            $sichos = [];
            foreach (Sichos::entries($sichosBlock->html) as $i => $item) {
                $child = $item['go'] !== '' ? $this->block($siteId, $item['go']) : null;
                $page = $child?->page;
                $sichos[] = $item + [
                    'index' => $i,
                    'edit' => $child && $page ? route('admin.pages.block', [$page, $child]) : null,
                    'files' => $child && $page ? route('admin.pages.block.files', [$page, $child]) : null,
                ];
            }
        }

        return view('admin.library.index', [
            'topics' => $topics,
            'nodes' => $nodes,
            'bases' => $bases,
            'hasCampaign' => $campaign && Campaigns::cards($campaign->html) !== null,
            'categoryTrees' => $categoryTrees,
            'sichos' => $sichos,
        ]);
    }

    public function addTopic(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'above' => ['nullable', 'string', 'max:120'],
            'under' => ['nullable', 'string', 'max:200'],
            'base' => ['required', 'string', 'size:64'],
        ]);
        $name = trim(preg_replace('/\s+/u', ' ', strip_tags($data['name'])) ?? '');
        if ($name === '') {
            return back()->withErrors(['name' => 'Type a name.'])->withInput();
        }
        $home = $this->block(CurrentSite::id(), 'home');
        if (! $home) {
            return back()->withErrors(['library' => 'The library page is not in this site yet.']);
        }
        if ($stale = $this->stale($home, $data['base'])) {
            return $stale;
        }
        $key = $this->freshKey($home->site_id, 'topic_');
        try {
            $html = LibraryTopics::add($home->html, $data['name'], (string) ($data['above'] ?? ''), (string) ($data['under'] ?? ''), $key);
            $page = LibraryTopics::pageHtml($key, $data['name'], (string) ($data['under'] ?? ''));
        } catch (\InvalidArgumentException $e) {
            return back()->withErrors(['library' => $e->getMessage()])->withInput();
        }
        $this->save($request, $home, $html, $key, $page);

        return redirect()->route('admin.library')->with('status', 'Topic added.');
    }

    public function removeTopic(Request $request)
    {
        $data = $request->validate([
            'index' => ['required', 'integer', 'min:0'],
            'base' => ['required', 'string', 'size:64'],
        ]);
        $home = $this->block(CurrentSite::id(), 'home');
        if (! $home) {
            return back()->withErrors(['library' => 'The library page is not in this site yet.']);
        }
        if ($stale = $this->stale($home, $data['base'])) {
            return $stale;
        }
        $topics = LibraryTopics::topics($home->html) ?? [];
        if (! isset($topics[$data['index']])) {
            return back()->withErrors(['library' => 'That topic was not found. Reload the page and try again.']);
        }
        try {
            $html = LibraryTopics::remove($home->html, (int) $data['index']);
        } catch (\InvalidArgumentException $e) {
            return back()->withErrors(['library' => $e->getMessage()]);
        }
        $this->save($request, $home, $html, null, null);

        return redirect()->route('admin.library')->with('status', 'Topic removed.');
    }

    public function addCampaign(Request $request)
    {
        $data = $request->validate([
            'parent' => ['required', 'string', 'max:100'],
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:200'],
            'base' => ['required', 'string', 'size:64'],
        ] + $this->demographicRules(), $this->demographicMessages());
        if ($closed = $this->demographicsClosed($data['demographics'] ?? [])) {
            return $closed;
        }
        $name = trim(preg_replace('/\s+/u', ' ', strip_tags($data['name'])) ?? '');
        if ($name === '') {
            return back()->withErrors(['name' => 'Type a name.'])->withInput();
        }
        $parent = $this->parentBlock($data['parent']);
        if (! $parent) {
            return back()->withErrors(['parent' => 'That place was not found.'])->withInput();
        }
        if ($stale = $this->stale($parent, $data['base'])) {
            return $stale;
        }
        $key = $this->freshKey($parent->site_id, 'camp_');
        $parentName = $parent->heading() ?: 'Campaign';
        try {
            $html = $data['parent'] === 'campaign'
                ? Campaigns::addCard($parent->html, $data['name'], (string) ($data['description'] ?? ''), $key)
                : Campaigns::addSub($parent->html, $data['name'], (string) ($data['description'] ?? ''), $key);
            $page = Campaigns::childPage($key, $data['name'], (string) ($data['description'] ?? ''), $data['parent'], $parentName, $parent->html);
        } catch (\InvalidArgumentException $e) {
            return back()->withErrors(['library' => $e->getMessage()])->withInput();
        }
        try {
            $ticks = CampaignDemographic::editable() ? ($data['demographics'] ?? []) : null;
            $this->save($request, $parent, $html, $key, $page, $ticks);
        } catch (\InvalidArgumentException $e) {
            return back()->withErrors(['demographics' => $e->getMessage()])->withInput();
        }

        return redirect()->route('admin.library')->with('status', $data['parent'] === 'campaign' ? 'Campaign added.' : 'Sub-campaign added.');
    }

    public function updateDemographics(Request $request)
    {
        if ($closed = $this->demographicsClosed(['closed'])) {
            return $closed;
        }
        $data = $request->validate([
            'parent' => ['required', 'string', 'max:100'],
            'go' => ['required', 'string', 'max:100', 'regex:/^[A-Za-z0-9_-]+$/'],
        ] + $this->demographicRules(), $this->demographicMessages());
        $parent = $this->parentBlock($data['parent']);
        if (! $parent) {
            return back()->withErrors(['library' => 'That campaign was not found. Reload the page and try again.']);
        }
        $items = $data['parent'] === 'campaign' ? (Campaigns::cards($parent->html) ?? []) : Campaigns::subs($parent->html);
        $found = false;
        foreach ($items as $item) {
            if ($item['go'] === $data['go']) {
                $found = true;
                break;
            }
        }
        if (! $found) {
            return back()->withErrors(['library' => 'That campaign was not found. Reload the page and try again.']);
        }
        try {
            CampaignDemographic::put($parent->site_id, $data['go'], $data['demographics'] ?? [], $request->user()->id);
        } catch (\InvalidArgumentException $e) {
            return back()->withErrors(['demographics' => $e->getMessage()]);
        }

        return redirect()->route('admin.library')->with('status', 'Saved.');
    }

    public function removeCampaign(Request $request)
    {
        $data = $request->validate([
            'parent' => ['required', 'string', 'max:100'],
            'index' => ['required', 'integer', 'min:0'],
            'base' => ['required', 'string', 'size:64'],
        ]);
        $parent = $this->parentBlock($data['parent']);
        if (! $parent) {
            return back()->withErrors(['library' => 'That campaign was not found. Reload the page and try again.']);
        }
        if ($stale = $this->stale($parent, $data['base'])) {
            return $stale;
        }
        $items = $data['parent'] === 'campaign' ? (Campaigns::cards($parent->html) ?? []) : Campaigns::subs($parent->html);
        if (! isset($items[$data['index']])) {
            return back()->withErrors(['library' => 'That campaign was not found. Reload the page and try again.']);
        }
        try {
            $html = $data['parent'] === 'campaign'
                ? Campaigns::removeCard($parent->html, (int) $data['index'])
                : Campaigns::removeSub($parent->html, (int) $data['index']);
        } catch (\InvalidArgumentException $e) {
            return back()->withErrors(['library' => $e->getMessage()]);
        }
        $this->save($request, $parent, $html, null, null);

        return redirect()->route('admin.library')->with('status', 'Removed.');
    }

    public function addCategory(Request $request)
    {
        $data = $request->validate([
            'parent' => ['required', 'string', 'max:100'],
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:200'],
            'base' => ['required', 'string', 'size:64'],
        ]);
        $name = trim(preg_replace('/\s+/u', ' ', strip_tags($data['name'])) ?? '');
        if ($name === '') {
            return back()->withErrors(['name' => 'Type a name.'])->withInput();
        }
        $parent = $this->categoryParent($data['parent']);
        if (! $parent) {
            return back()->withErrors(['parent' => 'That place was not found.'])->withInput();
        }
        if ($stale = $this->stale($parent, $data['base'])) {
            return $stale;
        }
        $key = $this->freshKey($parent->site_id, 'cat_');
        $parentName = $parent->heading() ?: 'Page';
        try {
            $html = Categories::add($parent->html, $data['name'], (string) ($data['description'] ?? ''), $key);
            $page = Categories::childPage($key, $data['name'], (string) ($data['description'] ?? ''), $data['parent'], $parentName, $parent->html);
        } catch (\InvalidArgumentException $e) {
            return back()->withErrors(['library' => $e->getMessage()])->withInput();
        }
        $this->save($request, $parent, $html, $key, $page);

        return redirect()->route('admin.library')->with('status', Categories::isStaffKey($data['parent']) ? 'Subcategory added.' : 'Category added.');
    }

    public function removeCategory(Request $request)
    {
        $data = $request->validate([
            'parent' => ['required', 'string', 'max:100'],
            'index' => ['required', 'integer', 'min:0'],
            'base' => ['required', 'string', 'size:64'],
        ]);
        $parent = $this->categoryParent($data['parent']);
        if (! $parent) {
            return back()->withErrors(['library' => 'That category was not found. Reload the page and try again.']);
        }
        if ($stale = $this->stale($parent, $data['base'])) {
            return $stale;
        }
        if (! isset(Categories::items($parent->html)[$data['index']])) {
            return back()->withErrors(['library' => 'That category was not found. Reload the page and try again.']);
        }
        try {
            $html = Categories::remove($parent->html, (int) $data['index']);
        } catch (\InvalidArgumentException $e) {
            return back()->withErrors(['library' => $e->getMessage()]);
        }
        $this->save($request, $parent, $html, null, null);

        return redirect()->route('admin.library')->with('status', 'Category removed.');
    }

    public function addSicha(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:200'],
            'base' => ['required', 'string', 'size:64'],
        ]);
        $name = trim(preg_replace('/\s+/u', ' ', strip_tags($data['name'])) ?? '');
        if ($name === '') {
            return back()->withErrors(['name' => 'Type a title.'])->withInput();
        }
        $parent = $this->block(CurrentSite::id(), Sichos::PAGE_KEY);
        if (! $parent) {
            return back()->withErrors(['library' => 'The Sichos page is not in this site yet.'])->withInput();
        }
        if ($stale = $this->stale($parent, $data['base'])) {
            return $stale;
        }
        $key = $this->freshKey($parent->site_id, 'sicha_');
        try {
            $html = Sichos::add($parent->html, $data['name'], (string) ($data['description'] ?? ''), $key);
            $page = Sichos::entryPage($key, $data['name'], (string) ($data['description'] ?? ''), $parent->html);
        } catch (\InvalidArgumentException $e) {
            return back()->withErrors(['library' => $e->getMessage()])->withInput();
        }
        $this->save($request, $parent, $html, $key, $page);

        return redirect()->route('admin.library')->with('status', 'Sicha added.');
    }

    public function removeSicha(Request $request)
    {
        $data = $request->validate([
            'index' => ['required', 'integer', 'min:0'],
            'base' => ['required', 'string', 'size:64'],
        ]);
        $parent = $this->block(CurrentSite::id(), Sichos::PAGE_KEY);
        if (! $parent) {
            return back()->withErrors(['library' => 'The Sichos page is not in this site yet.']);
        }
        if ($stale = $this->stale($parent, $data['base'])) {
            return $stale;
        }
        if (! isset(Sichos::entries($parent->html)[$data['index']])) {
            return back()->withErrors(['library' => 'That sicha was not found. Reload the page and try again.']);
        }
        try {
            $html = Sichos::remove($parent->html, (int) $data['index']);
        } catch (\InvalidArgumentException $e) {
            return back()->withErrors(['library' => $e->getMessage()]);
        }
        $this->save($request, $parent, $html, null, null);

        return redirect()->route('admin.library')->with('status', 'Sicha removed.');
    }

    private function block(int $siteId, string $key): ?PageBlock
    {
        return PageBlock::query()->where('site_id', $siteId)->where('block_key', $key)->first();
    }

    /** The Campaign page, or a campaign that can hold sub-campaigns. */
    private function parentBlock(string $key): ?PageBlock
    {
        if (! preg_match('/^[A-Za-z0-9_-]+$/', $key)) {
            return null;
        }
        $siteId = CurrentSite::id();
        $block = $this->block($siteId, $key);
        if (! $block) {
            return null;
        }
        if ($key === 'campaign') {
            return Campaigns::cards($block->html) !== null ? $block : null;
        }
        $campaign = $this->block($siteId, 'campaign');
        if (! $campaign) {
            return null;
        }
        $seen = [];
        $bases = [];
        $nodes = $this->nodes($siteId, 'campaign', $campaign->html, 0, $seen, $bases, $this->demographicMap($siteId));

        return $this->allowed($key, $nodes) ? $block : null;
    }

    /** @param array<int, array<string, mixed>> $nodes */
    private function allowed(string $key, array $nodes): bool
    {
        foreach ($nodes as $n) {
            if ($n['go'] === $key && $n['has_block']) {
                return true;
            }
            if ($this->allowed($key, $n['children'])) {
                return true;
            }
        }

        return false;
    }

    /** A library topic, a staff page, or a category already under one of those. */
    private function categoryParent(string $key): ?PageBlock
    {
        if (! preg_match('/^[A-Za-z0-9_-]+$/', $key)) {
            return null;
        }
        $siteId = CurrentSite::id();
        $block = $this->block($siteId, $key);
        if (! $block) {
            return null;
        }
        if (SitePages::is($key)) {
            return $block;
        }
        $home = $this->block($siteId, 'home');
        $topics = $home ? (LibraryTopics::topics($home->html) ?? []) : [];
        $seen = [];
        foreach ($topics as $topic) {
            if ($topic['go'] === $key) {
                return $block;
            }
        }
        foreach ($topics as $topic) {
            if ($topic['go'] === '' || isset($seen[$topic['go']])) {
                continue;
            }
            $parent = $this->block($siteId, $topic['go']);
            if (! $parent) {
                continue;
            }
            $seen[$topic['go']] = true;
            if ($this->categoryHas($siteId, $key, $parent->html, $seen, 0)) {
                return $block;
            }
        }
        foreach (PageBlock::query()->where('site_id', $siteId)->where('block_key', 'like', 'page_%')->get() as $page) {
            if (! SitePages::is($page->block_key) || isset($seen[$page->block_key])) {
                continue;
            }
            $seen[$page->block_key] = true;
            if ($page->block_key === $key || $this->categoryHas($siteId, $key, $page->html, $seen, 0)) {
                return $block;
            }
        }

        return null;
    }

    /** @param array<string, true> $seen */
    private function categoryHas(int $siteId, string $key, string $html, array &$seen, int $depth): bool
    {
        if ($depth > 40) {
            return false;
        }
        foreach (Categories::items($html) as $item) {
            if ($item['go'] === $key) {
                return true;
            }
            if ($item['go'] === '' || isset($seen[$item['go']])) {
                continue;
            }
            $seen[$item['go']] = true;
            $child = $this->block($siteId, $item['go']);
            if ($child && $this->categoryHas($siteId, $key, $child->html, $seen, $depth + 1)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<string, true>  $seen
     * @param  array<string, string>  $bases
     * @return array<int, array<string, mixed>>
     */
    private function categoryNodes(int $siteId, string $parentKey, string $html, int $depth, array &$seen, array &$bases): array
    {
        if ($depth > 40) {
            return [];
        }
        $out = [];
        foreach (Categories::items($html) as $i => $item) {
            $go = $item['go'];
            $block = null;
            $children = [];
            if ($go !== '' && ! isset($seen[$go])) {
                $seen[$go] = true;
                $block = $this->block($siteId, $go);
                if ($block) {
                    $bases[$go] = hash('sha256', $block->html);
                    $children = $this->categoryNodes($siteId, $go, $block->html, $depth + 1, $seen, $bases);
                }
            }
            $page = $block?->page;
            $out[] = [
                'name' => $item['name'] !== '' ? $item['name'] : $go,
                'desc' => $item['desc'],
                'go' => $go,
                'index' => $i,
                'depth' => $depth,
                'parent' => $parentKey,
                'staff' => Categories::isStaffKey($go),
                'has_block' => $block !== null,
                'edit' => $block && $page ? route('admin.pages.block', [$page, $block]) : null,
                'files' => $block && $page ? route('admin.pages.block.files', [$page, $block]) : null,
                'children' => $children,
            ];
        }

        return $out;
    }

    /**
     * @param  array<string, true>  $seen
     * @param  array<string, string>  $bases
     * @param  array<string, list<string>>  $demographics
     * @return array<int, array<string, mixed>>
     */
    private function nodes(int $siteId, string $parentKey, string $html, int $depth, array &$seen, array &$bases, array $demographics): array
    {
        if ($depth > 40) {
            return [];
        }
        $items = $parentKey === 'campaign' ? (Campaigns::cards($html) ?? []) : Campaigns::subs($html);
        $out = [];
        foreach ($items as $i => $item) {
            $go = $item['go'];
            $block = null;
            $children = [];
            if ($go !== '' && ! isset($seen[$go])) {
                $seen[$go] = true;
                $block = $this->block($siteId, $go);
                if ($block) {
                    $bases[$go] = hash('sha256', $block->html);
                    $children = $this->nodes($siteId, $go, $block->html, $depth + 1, $seen, $bases, $demographics);
                }
            }
            $page = $block?->page;
            $out[] = [
                'name' => $item['name'] !== '' ? $item['name'] : $go,
                'desc' => $item['desc'],
                'go' => $go,
                'index' => $i,
                'depth' => $depth,
                'parent' => $parentKey,
                'staff' => Campaigns::isStaffKey($go),
                'has_block' => $block !== null,
                'edit' => $block && $page ? route('admin.pages.block', [$page, $block]) : null,
                'demographics' => $go !== '' ? ($demographics[$go] ?? []) : [],
                'children' => $children,
            ];
        }

        return $out;
    }

    /** @param  list<string>|null  $demographics  Set for a new campaign. Null leaves ticks untouched (topics, removes). */
    private function save(Request $request, PageBlock $parent, string $html, ?string $key, ?string $pageHtml, ?array $demographics = null): void
    {
        $pos = (int) PageBlock::where('page_id', $parent->page_id)->max('position') + 1;
        DB::transaction(function () use ($request, $parent, $html, $key, $pageHtml, $pos, $demographics) {
            if ($html !== $parent->html) {
                PageBlockRevision::record($parent, $parent->html, $request->user()->id);
                $parent->update(['html' => $html, 'edited_at' => now(), 'edited_by' => $request->user()->id]);
            }
            if ($key !== null && $pageHtml !== null) {
                PageBlock::create([
                    'site_id' => $parent->site_id,
                    'page_id' => $parent->page_id,
                    'block_key' => $key,
                    'position' => $pos,
                    'html' => $pageHtml,
                    'edited_at' => now(),
                    'edited_by' => $request->user()->id,
                ]);
            }
            if ($key !== null && $demographics !== null) {
                CampaignDemographic::put($parent->site_id, $key, $demographics, $request->user()->id);
            }
        });
    }

    /** @return array<string, list<string>> */
    private function demographicMap(int $siteId): array
    {
        $out = [];
        foreach (CampaignDemographic::query()->where('site_id', $siteId)->get() as $row) {
            $out[$row->campaign_key] = $row->demographics;
        }

        return $out;
    }

    /**
     * While the choice is greyed out, any attempt to set ticks is refused.
     * An empty list is not a change (disabled boxes are not sent).
     *
     * @param  list<mixed>  $picked
     */
    private function demographicsClosed(array $picked)
    {
        if (CampaignDemographic::editable() || $picked === []) {
            return null;
        }

        return back()->withErrors(['demographics' => 'This cannot be changed right now.'])->withInput();
    }

    /** @return array<string, mixed> */
    private function demographicRules(): array
    {
        return [
            'demographics' => ['nullable', 'array', 'max:'.count(CampaignDemographic::CHOICES)],
            'demographics.*' => ['string', Rule::in(CampaignDemographic::CHOICES)],
        ];
    }

    /** @return array<string, string> */
    private function demographicMessages(): array
    {
        return [
            'demographics.array' => 'Choose a demographic from the list.',
            'demographics.max' => 'Choose a demographic from the list.',
            'demographics.*.string' => 'Choose a demographic from the list.',
            'demographics.*.in' => 'Choose a demographic from the list.',
        ];
    }

    private function freshKey(int $siteId, string $prefix): string
    {
        for ($i = 0; $i < 5; $i++) {
            $key = $prefix.bin2hex(random_bytes(4));
            if (! PageBlock::where('site_id', $siteId)->where('block_key', $key)->exists()) {
                return $key;
            }
        }
        throw new \RuntimeException('Could not make a new page.');
    }

    private function stale(PageBlock $block, string $base)
    {
        if (! hash_equals(hash('sha256', $block->html), $base)) {
            return back()->withErrors(['library' => 'This was changed by someone else since you opened it. Nothing was changed. Reload the page and try again.']);
        }

        return null;
    }
}
