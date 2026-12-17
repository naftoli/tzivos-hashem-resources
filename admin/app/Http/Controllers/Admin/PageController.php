<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Page;
use App\Models\PageBlock;
use App\Models\PageBlockRevision;
use App\Support\AutoWeekFields;
use App\Support\CurrentSite;
use App\Support\HtmlLayout;
use App\Support\HtmlMove;
use App\Support\HtmlText;
use App\Support\RallyBoxes;
use App\Support\StaffPages;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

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
        $blocks = $this->visibleBlocks($page);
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
        [$results, $capped] = mb_strlen($q) >= 2 ? $this->searchResults($q) : [[], false];

        return view('admin.pages.search', compact('q', 'results', 'capped'));
    }

    public function edit(Page $page, PageBlock $block)
    {
        abort_unless($block->page_id === $page->id, 404);
        PageBlockRevision::purgeExpired();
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
            'locked' => AutoWeekFields::segmentIndexes($block->html, $segments),
            'savedUndo' => $block->revisions()->stillUndoable()->count(),
            'base' => hash('sha256', $block->html),
            'rally' => RallyBoxes::boxes($block->html),
        ]);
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

        if (! $this->matchesBase($block, (string) $request->input('base'))) {
            return back()->withErrors(['changes' => 'This part was changed by someone else since you opened it. Nothing was saved. Reload the page and make your change again.']);
        }
        $changes = json_decode((string) $request->input('changes'), true);
        $orders = json_decode((string) $request->input('order', '{}'), true) ?? [];
        $nudges = json_decode((string) $request->input('nudges', '{}'), true) ?? [];
        if (! is_array($changes) || ! is_array($orders) || ! is_array($nudges)) {
            return back()->withErrors(['changes' => 'Nothing was saved (the changes could not be read).']);
        }
        $changes = AutoWeekFields::withoutLockedChanges($block->html, $changes);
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

        return $this->changeRally($request, $page, $block, $data['base'], function () use ($block, $data) {
            return RallyBoxes::add($block->html, $data['date'], $data['subtitle'], (bool) ($data['suggested'] ?? false));
        }, 'Box added.');
    }

    /** TH Rally page: delete one box (the form asks to confirm first). */
    public function deleteRallyBox(Request $request, Page $page, PageBlock $block, int $n)
    {
        abort_unless($block->page_id === $page->id, 404);
        $data = $request->validate(['base' => ['required', 'string']]);

        return $this->changeRally($request, $page, $block, $data['base'], function () use ($block, $n) {
            return RallyBoxes::delete($block->html, $n);
        }, 'Box deleted.');
    }

    private function changeRally(Request $request, Page $page, PageBlock $block, string $base, callable $change, string $saved)
    {
        if (! $this->matchesBase($block, $base)) {
            return back()->withErrors(['rally' => 'This part was changed by someone else since you opened it. Nothing was changed. Reload the page and try again.']);
        }
        try {
            $html = $change();
        } catch (\InvalidArgumentException $e) {
            return back()->withErrors(['rally' => $e->getMessage()]);
        }

        return $this->store($request, $page, $block, $html, false, $saved);
    }

    private function matchesBase(PageBlock $block, string $base): bool
    {
        return hash_equals(hash('sha256', $block->html), $base);
    }

    private function visibleBlocks(Page $page)
    {
        $blocks = $page->blocks()->get();
        if (! $blocks->contains(fn (PageBlock $b) => StaffPages::is($b->block_key))) {
            return $blocks;
        }
        $onSite = StaffPages::reachable($page->site_id);

        return $blocks->filter(fn (PageBlock $b) => StaffPages::visible($b->block_key, $onSite))->values();
    }

    /**
     * @return array{0: list<array<string, mixed>>, 1: bool}
     */
    private function searchResults(string $q): array
    {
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
        $results = [];
        foreach ($ids->chunk(25) as $chunk) {
            foreach (PageBlock::whereIn('id', $chunk)->get()->sortBy(fn ($b) => $chunk->search($b->id)) as $block) {
                $hit = $this->searchHit($block, $q, $pages);
                if ($hit === null) {
                    continue;
                }
                $results[] = $hit;
                if (count($results) >= 200) {
                    return [$results, true];
                }
            }
        }

        return [$results, false];
    }

    /** @param Collection<int, Page> $pages */
    private function searchHit(PageBlock $block, string $q, $pages): ?array
    {
        $text = HtmlText::words($block->html);
        $pos = mb_stripos($text, $q);
        if ($pos === false && mb_stripos($block->block_key, $q) === false) {
            return null; // only matched inside the code, not the words
        }
        $snippet = $pos === false ? '' : (($pos > 60 ? '…' : '').mb_substr($text, max(0, $pos - 60), mb_strlen($q) + 120).'…');

        return ['page' => $pages[$block->page_id], 'id' => $block->id, 'key' => $block->block_key, 'heading' => $block->heading(), 'snippet' => $snippet];
    }

    private function store(Request $request, Page $page, PageBlock $block, string $html, bool $code, string $saved = 'Saved.')
    {
        $html = AutoWeekFields::preserve($block->html, $html);
        if ($html !== $block->html) {
            PageBlockRevision::record($block, $block->html, $request->user()->id);
            $block->update(['html' => $html, 'edited_at' => now(), 'edited_by' => $request->user()->id]);
            $msg = $saved;
        } else {
            $msg = 'No changes to save.';
        }

        return redirect()->route('admin.pages.block', [$page, $block] + ($code ? ['code' => 1] : []))->with('status', $msg);
    }
}
