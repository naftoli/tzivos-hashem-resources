<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Page;
use App\Models\PageBlock;
use App\Models\PageBlockRevision;
use App\Models\Upload;
use App\Support\AutoWeekFields;
use App\Support\Boxes;
use App\Support\Callout;
use App\Support\Categories;
use App\Support\CurrentSite;
use App\Support\HtmlGrid;
use App\Support\HtmlLayout;
use App\Support\HtmlMove;
use App\Support\HtmlText;
use App\Support\LibraryTopics;
use App\Support\LibraryTree;
use App\Support\PageCrumb;
use App\Support\PageSections;
use App\Support\RallyBoxes;
use App\Support\SiteApi;
use App\Support\SitePages;
use App\Support\StaffPages;
use App\Support\UploadFiles;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class PageController extends Controller
{
    public function index()
    {
        $site = CurrentSite::get();

        return view('admin.pages.index', [
            'site' => $site,
            'pages' => Page::where('site_id', $site->id)->orderBy('position')->withCount('blocks')->get(),
        ]);
    }

    public function show(Request $request, Page $page)
    {
        $q = trim((string) $request->query('q', ''));
        $blocks = $page->blocks()->get();
        if ($blocks->contains(fn (PageBlock $b) => StaffPages::is($b->block_key))) {
            $onSite = StaffPages::reachable($page->site_id);
            $blocks = $blocks->filter(fn (PageBlock $b) => StaffPages::visible($b->block_key, $onSite))->values();
        }
        if ($q !== '') {
            $blocks = $blocks->filter(fn (PageBlock $b) => stripos($b->block_key, $q) !== false
                || stripos((string) $b->heading(), $q) !== false)->values();
        }

        return view('admin.pages.show', [
            'page' => $page,
            'blocks' => $blocks,
            'q' => $q,
            'allPages' => Page::where('site_id', $page->site_id)->orderBy('position')->get(['slug']),
            'total' => $page->blocks()->count(),
        ]);
    }

    /** Search the words of every part (and part names/headings). */
    public function search(Request $request)
    {
        $q = trim((string) $request->query('q', ''));
        $results = [];
        $capped = false;
        if (mb_strlen($q) >= 2) {
            $like = '%'.$q.'%'; // wildcards typed by the user only widen the first pass; the word check below is exact
            $siteId = CurrentSite::id();
            $pages = Page::where('site_id', $siteId)->get()->keyBy('id');
            $order = $pages->pluck('position', 'id');
            $onSite = StaffPages::reachable($siteId);
            $ids = PageBlock::where('site_id', $siteId)->where(fn ($w) => $w->where('block_key', 'like', $like)->orWhere('html', 'like', $like))
                ->get(['id', 'page_id', 'block_key', 'position'])
                ->filter(fn ($r) => StaffPages::visible($r->block_key, $onSite))
                ->sortBy(fn ($r) => [$order[$r->page_id] ?? 0, $r->position])
                ->pluck('id');
            foreach ($ids->chunk(25) as $chunk) {
                foreach (PageBlock::whereIn('id', $chunk)->get()->sortBy(fn ($b) => $chunk->search($b->id)) as $b) {
                    $text = HtmlText::words($b->html);
                    $pos = mb_stripos($text, $q);
                    if ($pos === false && mb_stripos($b->block_key, $q) === false) {
                        continue; // only matched inside the code, not the words
                    }
                    $snippet = $pos === false ? '' : (($pos > 60 ? '…' : '').mb_substr($text, max(0, $pos - 60), mb_strlen($q) + 120).'…');
                    $results[] = ['page' => $pages[$b->page_id], 'id' => $b->id, 'key' => $b->block_key, 'heading' => $b->heading(), 'snippet' => $snippet];
                    unset($text);
                    if (count($results) >= 200) {
                        $capped = true;
                        break 2;
                    }
                }
            }
        }

        return view('admin.pages.search', compact('q', 'results', 'capped'));
    }

    public function edit(Page $page, PageBlock $block)
    {
        abort_unless($block->page_id === $page->id, 404);
        PageBlockRevision::purgeExpired();
        $aligned = Boxes::align($block->html);
        if ($aligned !== $block->html) {
            $block->update(['html' => $aligned]);
            $block->refresh();
        }
        $segments = HtmlText::segments($block->html);
        $groups = HtmlLayout::groups($block->html);
        $els = HtmlMove::elements($block->html);

        return view('admin.pages.edit', [
            'page' => $page,
            'block' => $block,
            'marked' => HtmlText::marked($block->html, $segments, $groups, $els),
            'elInfo' => HtmlMove::info($els),
            'groupSizes' => array_map(fn ($g) => count($g['items']), $groups),
            'texts' => array_column($segments, 'text'),
            'locked' => array_values(array_unique(array_merge(
                AutoWeekFields::segmentIndexes($block->html, $segments),
                PageCrumb::navSegmentIndexes($block->html, $segments),
            ))),
            'navLinks' => PageCrumb::editorLinks($block),
            'savedUndo' => $block->revisions()->stillUndoable()->count(),
            'base' => hash('sha256', $block->html),
            'rally' => RallyBoxes::boxes($block->html),
            'canHaveCallout' => Callout::availableOn($page) && Callout::canAdd($block->html),
            'callout' => Callout::availableOn($page) ? Callout::read($block->html) : null,
            'sections' => PageSections::list($block->html),
            'categories' => $this->categoryLinks($block),
            'hasCategoryGrid' => PageSections::hasCategories($block->html),
            'canAddBoxes' => Boxes::canAddOn($block),
            'boxLook' => Boxes::look($block->html),
            'isBox' => Boxes::isKey($block->block_key),
            'boxLinks' => Boxes::editorLinks($block),
            'boxTrail' => Boxes::trail($block),
            'boxFiles' => Boxes::isKey($block->block_key) ? $this->boxFiles($block) : [],
            'perms' => app(UploadController::class)->formDefaults(null),   // a new file in a box: who can see it
            'boxNotes' => Boxes::isKey($block->block_key) ? Boxes::notes($block->html) : '',
            'boxUploads' => Boxes::isKey($block->block_key) ? $this->boxUploads($block) : [],
            'boxAddUrl' => route('admin.pages.block.boxes.add', [$page, $block]),
            'boxUpdateUrl' => route('admin.pages.block.boxes.update', [$page, $block, 'box_keyplaceholder']),
            'boxDeleteUrl' => route('admin.pages.block.boxes.delete', [$page, $block, 'box_keyplaceholder']),
        ]);
    }

    public function storePage(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:200'],
        ]);
        if (HtmlGrid::typed($data['name']) === '') {
            return back()->withErrors(['name' => 'Type a name.'])->withInput();
        }
        $siteId = CurrentSite::id();
        $key = $this->freshKey($siteId, 'page_');
        try {
            $html = SitePages::shell($key, $data['name'], (string) ($data['description'] ?? ''));
        } catch (\InvalidArgumentException $e) {
            return back()->withErrors(['name' => $e->getMessage()])->withInput();
        }
        $page = null;
        $block = null;
        DB::transaction(function () use ($request, $siteId, $key, $html, $data, &$page, &$block) {
            $home = PageBlock::query()->where('site_id', $siteId)->where('block_key', 'home')->first();
            if ($home && LibraryTopics::topics($home->html) !== null) {
                $next = LibraryTopics::add($home->html, $data['name'], '', (string) ($data['description'] ?? ''), $key);
                if ($next !== $home->html) {
                    PageBlockRevision::record($home, $home->html, $request->user()->id);
                    $home->update(['html' => $next, 'edited_at' => now(), 'edited_by' => $request->user()->id]);
                }
            }
            $pos = (int) Page::where('site_id', $siteId)->max('position') + 1;
            $page = Page::create([
                'site_id' => $siteId,
                'slug' => $key,
                'position' => $pos,
                'source_json' => '{}',
                'source_sha256' => hash('sha256', '{}'),
            ]);
            $block = PageBlock::create([
                'site_id' => $siteId,
                'page_id' => $page->id,
                'block_key' => $key,
                'position' => 0,
                'html' => $html,
                'edited_at' => now(),
                'edited_by' => $request->user()->id,
            ]);
        });

        return redirect()->route('admin.pages.block', [$page, $block])->with('status', 'Page added.');
    }

    public function destroy(Request $request, Page $page)
    {
        if (! SitePages::is($page->slug)) {
            return back()->withErrors(['page' => 'This page was already on the site. It stays.']);
        }
        $key = $page->slug;
        DB::transaction(function () use ($request, $page, $key) {
            $home = PageBlock::query()->where('site_id', $page->site_id)->where('block_key', 'home')->first();
            if ($home) {
                $topics = LibraryTopics::topics($home->html) ?? [];
                foreach ($topics as $i => $topic) {
                    if ($topic['go'] !== $key) {
                        continue;
                    }
                    $next = LibraryTopics::remove($home->html, $i);
                    if ($next !== $home->html) {
                        PageBlockRevision::record($home, $home->html, $request->user()->id);
                        $home->update(['html' => $next, 'edited_at' => now(), 'edited_by' => $request->user()->id]);
                    }
                    break;
                }
            }
            $page->delete();
        });

        return redirect()->route('admin.pages')->with('status', 'Page removed.');
    }

    public function addSection(Request $request, Page $page, PageBlock $block)
    {
        abort_unless($block->page_id === $page->id, 404);
        $data = $request->validate([
            'kind' => ['required', 'string', 'in:text,files,cards'],
            'title' => ['required', 'string', 'max:120'],
            'body' => ['nullable', 'string', 'max:400'],
            'base' => ['required', 'string'],
        ]);
        if ($stale = $this->stale($block, $data['base'], 'sections')) {
            return $stale;
        }
        if (HtmlGrid::typed($data['title']) === '') {
            return back()->withErrors(['title' => 'Type a heading.'])->withInput();
        }
        try {
            $html = PageSections::add($block->html, $this->freshKey($block->site_id, 'sec_'), $data['kind'], $data['title'], (string) ($data['body'] ?? ''));
        } catch (\InvalidArgumentException $e) {
            return back()->withErrors(['sections' => $e->getMessage()])->withInput();
        }

        return $this->store($request, $page, $block, $html, false, 'Section added.');
    }

    public function removeSection(Request $request, Page $page, PageBlock $block, string $id)
    {
        abort_unless($block->page_id === $page->id, 404);
        $data = $request->validate(['base' => ['required', 'string']]);
        if ($stale = $this->stale($block, $data['base'], 'sections')) {
            return $stale;
        }
        try {
            $html = PageSections::remove($block->html, $id);
        } catch (\InvalidArgumentException $e) {
            return back()->withErrors(['sections' => $e->getMessage()]);
        }

        return $this->store($request, $page, $block, $html, false, 'Section removed.');
    }

    public function addCategory(Request $request, Page $page, PageBlock $block)
    {
        abort_unless($block->page_id === $page->id, 404);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:200'],
            'base' => ['required', 'string'],
        ]);
        if ($stale = $this->stale($block, $data['base'], 'sections')) {
            return $stale;
        }
        if (HtmlGrid::typed($data['name']) === '') {
            return back()->withErrors(['name' => 'Type a name.'])->withInput();
        }
        $key = $this->freshKey($block->site_id, 'cat_');
        $parentName = $block->heading() ?: 'Page';
        try {
            $html = Categories::add($block->html, $data['name'], (string) ($data['description'] ?? ''), $key);
            $child = Categories::childPage($key, $data['name'], (string) ($data['description'] ?? ''), $block->block_key, $parentName, $block->html);
        } catch (\InvalidArgumentException $e) {
            return back()->withErrors(['sections' => $e->getMessage()])->withInput();
        }
        $this->saveChild($request, $block, $html, $key, $child);

        return redirect()->route('admin.pages.block', [$page, $block])->with('status', 'Category added.');
    }

    public function removeCategory(Request $request, Page $page, PageBlock $block)
    {
        abort_unless($block->page_id === $page->id, 404);
        $data = $request->validate([
            'index' => ['required', 'integer', 'min:0'],
            'base' => ['required', 'string'],
        ]);
        if ($stale = $this->stale($block, $data['base'], 'sections')) {
            return $stale;
        }
        if (! isset(Categories::items($block->html)[$data['index']])) {
            return back()->withErrors(['sections' => 'That category was not found. Reload the page and try again.']);
        }
        try {
            $html = Categories::remove($block->html, (int) $data['index']);
        } catch (\InvalidArgumentException $e) {
            return back()->withErrors(['sections' => $e->getMessage()]);
        }

        return $this->store($request, $page, $block, $html, false, 'Category removed.');
    }

    /** Advanced: save the whole block's code as typed. */
    public function update(Request $request, Page $page, PageBlock $block)
    {
        abort_unless($block->page_id === $page->id, 404);
        $request->validate(['html' => ['present', 'nullable', 'string']]);

        // Browsers send textarea line breaks as \r\n; the site files use \n
        $html = str_replace("\r\n", "\n", (string) $request->input('html', ''));

        return $this->store($request, $page, $block, $html, true);
    }

    /** Friendly editor: change only the edited text pieces, moved items and nudged elements (all saved together). */
    public function updateText(Request $request, Page $page, PageBlock $block)
    {
        abort_unless($block->page_id === $page->id, 404);
        $request->validate(['changes' => ['required', 'string'], 'order' => ['nullable', 'string'], 'nudges' => ['nullable', 'string'], 'base' => ['required', 'string']]);

        if (! hash_equals(hash('sha256', $block->html), (string) $request->input('base'))) {
            return back()->withErrors(['changes' => 'This part was changed by someone else since you opened it. Nothing was saved. Reload the page and make your change again.']);
        }
        $changes = json_decode((string) $request->input('changes'), true);
        $orders = json_decode((string) $request->input('order', '{}'), true) ?? [];
        $nudges = json_decode((string) $request->input('nudges', '{}'), true) ?? [];
        if (! is_array($changes) || ! is_array($orders) || ! is_array($nudges)) {
            return back()->withErrors(['changes' => 'Nothing was saved (the changes could not be read).']);
        }
        $changes = AutoWeekFields::withoutLockedChanges($block->html, $changes);
        $changes = PageCrumb::withoutNavChanges($block->html, $changes);
        try {
            $html = HtmlText::apply($block->html, $changes, $orders, $nudges);
        } catch (\InvalidArgumentException $e) {
            return back()->withErrors(['changes' => 'Nothing was saved: '.$e->getMessage()]);
        }

        return $this->store($request, $page, $block, $html, false);
    }

    /** Undo the most recent saved change to this part, if it was made in the last 24 hours. */
    public function undo(Page $page, PageBlock $block)
    {
        abort_unless($block->page_id === $page->id, 404);
        PageBlockRevision::purgeExpired();
        $revision = $block->revisions()->stillUndoable()->orderByDesc('id')->first();
        if (! $revision) {
            return redirect()->route('admin.pages.block', [$page, $block])->with('status', 'Nothing to undo.');
        }
        $block->update(['html' => $revision->html, 'edited_at' => now(), 'edited_by' => request()->user()->id]);
        $revision->delete();
        Boxes::sync($block->fresh(), request()->user()->id);

        return redirect()->route('admin.pages.block', [$page, $block])->with('status', 'Undone.');
    }

    /** TH Rally page: add a new box (date, subtitle, Suggested on/off) at the end of the grid. */
    public function addRallyBox(Request $request, Page $page, PageBlock $block)
    {
        abort_unless($block->page_id === $page->id, 404);
        $data = $request->validate([
            'date' => ['required', 'string', 'max:120'],
            'subtitle' => ['required', 'string', 'max:200'],
            'suggested' => ['nullable', 'boolean'],
            'base' => ['required', 'string'],
        ]);
        if ($stale = $this->stale($block, $data['base'], 'rally')) {
            return $stale;
        }
        try {
            $html = RallyBoxes::add($block->html, $data['date'], $data['subtitle'], (bool) ($data['suggested'] ?? false));
        } catch (\InvalidArgumentException $e) {
            return back()->withErrors(['rally' => $e->getMessage()]);
        }

        return $this->store($request, $page, $block, $html, false, 'Box added.');
    }

    /** TH Rally page: delete one box (the form asks to confirm first). */
    public function deleteRallyBox(Request $request, Page $page, PageBlock $block, int $n)
    {
        abort_unless($block->page_id === $page->id, 404);
        $data = $request->validate(['base' => ['required', 'string']]);
        if ($stale = $this->stale($block, $data['base'], 'rally')) {
            return $stale;
        }
        try {
            $html = RallyBoxes::delete($block->html, $n);
        } catch (\InvalidArgumentException $e) {
            return back()->withErrors(['rally' => $e->getMessage()]);
        }

        return $this->store($request, $page, $block, $html, false, 'Box deleted.');
    }

    /** Campaign pages: add the yellow highlight box under the title, or change its words. */
    public function saveCallout(Request $request, Page $page, PageBlock $block)
    {
        abort_unless($block->page_id === $page->id && Callout::availableOn($page), 404);
        // Browsers send line breaks as \r\n but count each as one letter
        $request->merge(['callout_body' => str_replace("\r\n", "\n", (string) $request->input('callout_body'))]);
        $data = $request->validate([
            'callout_heading' => ['nullable', 'string', 'max:'.Callout::MAX_HEADING],
            'callout_body' => ['required', 'string', 'max:'.Callout::MAX_BODY],
            'base' => ['required', 'string'],
        ], [
            'callout_heading.max' => 'The heading of the highlight box can be up to '.Callout::MAX_HEADING.' letters.',
            'callout_body.required' => 'Type the words for the highlight box.',
            'callout_body.max' => 'The highlight box can hold up to '.Callout::MAX_BODY.' letters.',
        ]);
        if ($stale = $this->stale($block, $data['base'], 'callout')) {
            return $stale->withInput();
        }
        $had = Callout::read($block->html) !== null;
        try {
            $html = Callout::set($block->html, (string) ($data['callout_heading'] ?? ''), $data['callout_body']);
        } catch (\InvalidArgumentException $e) {
            return back()->withErrors(['callout' => $e->getMessage()])->withInput();
        }

        return $this->store($request, $page, $block, $html, false, $had ? 'Highlight box saved.' : 'Highlight box added.');
    }

    public function removeCallout(Request $request, Page $page, PageBlock $block)
    {
        abort_unless($block->page_id === $page->id && Callout::availableOn($page), 404);
        $data = $request->validate(['base' => ['required', 'string']]);
        if ($stale = $this->stale($block, $data['base'], 'callout')) {
            return $stale;
        }
        try {
            $html = Callout::remove($block->html);
        } catch (\InvalidArgumentException $e) {
            return back()->withErrors(['callout' => $e->getMessage()]);
        }

        return $this->store($request, $page, $block, $html, false, 'Highlight box removed.');
    }

    /** A new card at the end of this grid, and the page that card opens. */
    public function addBox(Request $request, Page $page, PageBlock $block)
    {
        abort_unless($block->page_id === $page->id, 404);
        $data = $request->validate(['base' => ['required', 'string']]);
        if ($stale = $this->stale($block, $data['base'], 'boxes')) {
            return $stale;
        }
        if (! Boxes::canAddOn($block)) {
            return back()->withErrors(['boxes' => 'This page has no place to add a box.']);
        }
        if (Boxes::depth($block) >= Boxes::MAX_DEPTH) {
            return back()->withErrors(['boxes' => 'This box is nested as far as it can go.']);
        }
        $key = $this->freshKey($block->site_id, 'box_');
        $above = 'Box';
        $name = 'New box';
        $under = 'Add a line';
        $parentName = $block->block_key === 'home' ? 'Resources' : Boxes::label($block);
        try {
            $html = Boxes::add($block->html, $key, $above, $name, $under);
            $child = Boxes::pageHtml($key, $above, $name, $under, $block->block_key, $parentName, $block->html);
        } catch (\InvalidArgumentException $e) {
            return back()->withErrors(['boxes' => $e->getMessage()]);
        }
        $this->saveChild($request, $block, $html, $key, $child);

        return redirect()->route('admin.pages.block', [$page, $block])->with('status', 'Box added.');
    }

    /** Accent color, or one step earlier or later in the grid. */
    public function updateBox(Request $request, Page $page, PageBlock $block, string $key)
    {
        abort_unless($block->page_id === $page->id, 404);
        $data = $request->validate([
            'base' => ['required', 'string'],
            'color' => ['nullable', 'string', 'in:'.implode(',', Boxes::COLORS)],
            'move' => ['nullable', 'in:earlier,later'],
        ]);
        if ($stale = $this->stale($block, $data['base'], 'boxes')) {
            return $stale;
        }
        try {
            if (($data['color'] ?? '') !== '') {
                $html = Boxes::recolor($block->html, $key, $data['color']);
            } elseif (($data['move'] ?? '') !== '') {
                $html = Boxes::move($block->html, $key, $data['move'] === 'earlier' ? -1 : 1);
            } else {
                return back()->withErrors(['boxes' => 'Nothing to change on that box.']);
            }
        } catch (\InvalidArgumentException $e) {
            return back()->withErrors(['boxes' => $e->getMessage()]);
        }

        return $this->store($request, $page, $block, $html, false, 'Box updated.');
    }

    public function deleteBox(Request $request, Page $page, PageBlock $block, string $key)
    {
        abort_unless($block->page_id === $page->id, 404);
        $data = $request->validate(['base' => ['required', 'string']]);
        if ($stale = $this->stale($block, $data['base'], 'boxes')) {
            return $stale;
        }
        try {
            $html = Boxes::remove($block->html, $key);
        } catch (\InvalidArgumentException $e) {
            return back()->withErrors(['boxes' => $e->getMessage()]);
        }

        return $this->store($request, $page, $block, $html, false, 'Box removed.');
    }

    /** Notes for this box. Blank clears them. */
    public function saveBoxNotes(Request $request, Page $page, PageBlock $block)
    {
        abort_unless($block->page_id === $page->id && Boxes::isKey($block->block_key), 404);
        $data = $request->validate([
            'notes' => ['nullable', 'string', 'max:2000'],
            'base' => ['required', 'string'],
        ]);
        if ($stale = $this->stale($block, $data['base'], 'boxes')) {
            return $stale;
        }
        try {
            $html = Boxes::setNotes($block->html, (string) ($data['notes'] ?? ''));
        } catch (\InvalidArgumentException $e) {
            return back()->withErrors(['boxes' => $e->getMessage()]);
        }

        return $this->store($request, $page, $block, $html, false, 'Notes saved.');
    }

    /**
     * Upload a file, or attach one already on the site, with a title and a line under it.
     * A new file gets the file type and "Who can see it" from the form. One already on the site keeps its own.
     */
    public function addBoxFile(Request $request, Page $page, PageBlock $block)
    {
        abort_unless($block->page_id === $page->id && Boxes::isKey($block->block_key), 404);
        $data = $request->validate([
            'title' => ['nullable', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:200'],
            'upload' => ['nullable', 'integer'],
            'file' => ['nullable', 'file', 'max:'.UploadFiles::MAX_KB],
            'base' => ['required', 'string'],
        ] + ($request->file('file') ? ['file_type' => UploadFiles::fileType()] : []), UploadFiles::fileTypeMessages());
        if ($stale = $this->stale($block, $data['base'], 'boxes')) {
            return $stale;
        }
        $upload = $request->file('file');
        $existing = null;
        if (! $upload) {
            if (! $request->filled('upload')) {
                return back()->withErrors(['file' => 'Choose a file, or pick one already on the site.'])->withInput();
            }
            $existing = Upload::query()
                ->where('site_id', $block->site_id)
                ->whereKey((int) $data['upload'])
                ->where('approval_status', Upload::APPROVAL_APPROVED)
                ->first();
            if ($existing === null) {
                return back()->withErrors(['upload' => 'That file is not on the site.'])->withInput();
            }
        }
        $rows = $upload ? app(UploadController::class)->permissionRows($request) : [];
        $stored = $existing;
        try {
            $html = DB::transaction(function () use ($request, $block, $upload, $stored, $data, $rows) {
                if ($upload) {
                    $stored = UploadFiles::keepOnBlock($upload, $block, $request->user(), $rows, $data['file_type']);
                }
                $name = pathinfo($stored->original_name, PATHINFO_FILENAME) ?: $stored->original_name;
                $title = HtmlGrid::clean((string) ($data['title'] ?? ''), 120);
                $description = HtmlGrid::clean((string) ($data['description'] ?? ''), 200);

                return Boxes::addFile($block->html, $stored->id, $title !== '' ? $title : $name, $description, SiteApi::file($stored->id), $stored);
            });
        } catch (\InvalidArgumentException $e) {
            return back()->withErrors(['boxes' => $e->getMessage()])->withInput();
        }

        return $this->store($request, $page, $block, $html, false, 'File added.');
    }

    /** Change the file type and who can see a file that is already in this box. The card's words stay as they are. */
    public function updateBoxFile(Request $request, Page $page, PageBlock $block, int $upload)
    {
        abort_unless($block->page_id === $page->id && Boxes::isKey($block->block_key), 404);
        abort_unless(in_array($upload, array_column(Boxes::files($block->html), 'id'), true), 404);
        $file = Upload::query()->where('site_id', $block->site_id)->findOrFail($upload);
        // Older uploads have no type yet: they may stay "Not set" until someone picks one
        $request->validate(['file_type' => UploadFiles::fileType($file->file_type !== null)], UploadFiles::fileTypeMessages());
        $rows = app(UploadController::class)->permissionRows($request);

        DB::transaction(function () use ($request, $file, $rows) {
            $file->update(['file_type' => $request->input('file_type') ?: null]);
            $file->permissions()->delete();
            $file->permissions()->createMany($rows);
        });

        return redirect()->route('admin.pages.block', [$page, $block])->with('status', "Saved {$file->original_name}.");
    }

    public function removeBoxFile(Request $request, Page $page, PageBlock $block, int $upload)
    {
        abort_unless($block->page_id === $page->id && Boxes::isKey($block->block_key), 404);
        $data = $request->validate(['base' => ['required', 'string']]);
        if ($stale = $this->stale($block, $data['base'], 'boxes')) {
            return $stale;
        }
        try {
            $html = Boxes::removeFile($block->html, $upload);
        } catch (\InvalidArgumentException $e) {
            return back()->withErrors(['boxes' => $e->getMessage()]);
        }
        $file = Upload::query()->where('site_id', $block->site_id)->whereKey($upload)->first();
        if ($file && (int) $file->page_block_id === (int) $block->id) {
            $file->update(['page_block_id' => null, 'page_key' => null]);
        }

        return $this->store($request, $page, $block, $html, false, 'File removed.');
    }

    private function store(Request $request, Page $page, PageBlock $block, string $html, bool $code, string $saved = 'Saved.')
    {
        $html = AutoWeekFields::preserve($block->html, $html);
        if (Callout::availableOn($page)) {
            $html = Callout::tidy($html);
        }
        if ($html !== $block->html) {
            PageBlockRevision::record($block, $block->html, $request->user()->id);
            $block->update(['html' => $html, 'edited_at' => now(), 'edited_by' => $request->user()->id]);
            Boxes::sync($block->fresh(), $request->user()->id);
            $msg = $saved;
        } else {
            $msg = 'No changes to save.';
        }

        return redirect()->route('admin.pages.block', [$page, $block] + ($code ? ['code' => 1] : []))->with('status', $msg);
    }

    /**
     * The files in this box, each with its upload (null when it was deleted) and the values for its "Who can see it" form.
     *
     * @return list<array{id:int, title:string, description:string, upload:?Upload, perms:array<string, mixed>}>
     */
    private function boxFiles(PageBlock $block): array
    {
        $files = Boxes::files($block->html);
        $uploads = Upload::with(['permissions', 'pageBlock.page'])
            ->where('site_id', $block->site_id)
            ->whereKey(array_column($files, 'id'))
            ->get()->keyBy('id');

        return array_map(function (array $file) use ($uploads) {
            $upload = $uploads->get($file['id']);

            return $file + ['upload' => $upload, 'perms' => $upload ? app(UploadController::class)->formDefaults($upload) : []];
        }, $files);
    }

    /** @return Collection<int, Upload> */
    private function boxUploads(PageBlock $block)
    {
        $taken = array_column(Boxes::files($block->html), 'id');

        return Upload::query()
            ->where('site_id', $block->site_id)
            ->where('approval_status', Upload::APPROVAL_APPROVED)
            ->when($taken !== [], fn ($q) => $q->whereNotIn('id', $taken))
            ->orderByDesc('id')
            ->limit(100)
            ->get(['id', 'original_name']);
    }

    /** @return array<int, array<string, mixed>> */
    private function categoryLinks(PageBlock $block): array
    {
        return LibraryTree::withLinks($block->site_id, Categories::items($block->html));
    }

    private function saveChild(Request $request, PageBlock $parent, string $html, string $key, string $pageHtml): void
    {
        $pos = (int) PageBlock::where('page_id', $parent->page_id)->max('position') + 1;
        DB::transaction(function () use ($request, $parent, $html, $key, $pageHtml, $pos) {
            if ($html !== $parent->html) {
                PageBlockRevision::record($parent, $parent->html, $request->user()->id);
                $parent->update(['html' => $html, 'edited_at' => now(), 'edited_by' => $request->user()->id]);
            }
            PageBlock::create([
                'site_id' => $parent->site_id,
                'page_id' => $parent->page_id,
                'block_key' => $key,
                'position' => $pos,
                'html' => $pageHtml,
                'edited_at' => now(),
                'edited_by' => $request->user()->id,
            ]);
        });
    }

    private function freshKey(int $siteId, string $prefix): string
    {
        for ($i = 0; $i < 5; $i++) {
            $key = $prefix.bin2hex(random_bytes(4));
            $blockTaken = PageBlock::where('site_id', $siteId)->where('block_key', $key)->exists();
            $pageTaken = Page::where('site_id', $siteId)->where('slug', $key)->exists();
            if (! $blockTaken && ! $pageTaken) {
                return $key;
            }
        }
        throw new \RuntimeException('Could not make a new page.');
    }

    private function stale(PageBlock $block, string $base, string $key)
    {
        if (! hash_equals(hash('sha256', $block->html), $base)) {
            return back()->withErrors([$key => 'This part was changed by someone else since you opened it. Nothing was changed. Reload the page and try again.']);
        }

        return null;
    }
}
