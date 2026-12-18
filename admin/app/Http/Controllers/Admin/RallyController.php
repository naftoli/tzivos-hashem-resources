<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Rally;
use App\Models\RallyLearner;
use App\Models\RallySicha;
use Illuminate\Http\Request;

/** HQ admin: which rally is current, the list itself, and who has learnt what. */
class RallyController extends Controller
{
    public function index()
    {
        return view('admin.rallies.index', [
            'rallies' => Rally::query()->withCount('sichos')->orderBy('position')->orderBy('id')->get(),
        ]);
    }

    public function create()
    {
        return view('admin.rallies.form', [
            'rally' => new Rally,
            'sichos' => $this->formSichos(null),
        ]);
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $rally = Rally::create([
            'position' => $data['position'] ?? ((int) Rally::query()->max('position') + 1),
            'week_label' => $data['week_label'],
            'parsha' => $data['parsha'] ?? null,
            'hebrew_date' => $data['hebrew_date'] ?? null,
        ]);
        $this->syncSichos($rally, $data['sichos']);

        return redirect()->route('admin.rallies')->with('status', 'Saved.');
    }

    public function edit(Rally $rally)
    {
        return view('admin.rallies.form', [
            'rally' => $rally,
            'sichos' => $this->formSichos($rally),
        ]);
    }

    public function update(Request $request, Rally $rally)
    {
        $data = $this->validated($request);
        $rally->update([
            'position' => $data['position'] ?? $rally->position,
            'week_label' => $data['week_label'],
            'parsha' => $data['parsha'] ?? null,
            'hebrew_date' => $data['hebrew_date'] ?? null,
        ]);
        $this->syncSichos($rally, $data['sichos']);

        return redirect()->route('admin.rallies')->with('status', 'Saved.');
    }

    public function destroy(Rally $rally)
    {
        $rally->delete();

        return redirect()->route('admin.rallies')->with('status', 'Removed.');
    }

    public function current(Rally $rally)
    {
        $rally->makeCurrent();

        return redirect()->route('admin.rallies')->with('status', 'Rally of the Week updated.');
    }

    public function progress()
    {
        $learners = RallyLearner::query()
            ->with(['checks.rally'])
            ->withCount('checks')
            ->orderBy('name')
            ->orderBy('email')
            ->get();
        foreach ($learners as $learner) {
            $learner->setRelation(
                'checks',
                $learner->checks->sortBy(fn ($check) => $check->rally->position ?? 0)->values(),
            );
        }

        return view('admin.rallies.progress', ['learners' => $learners]);
    }

    public function learner(RallyLearner $learner)
    {
        $learner->loadCount('checks');

        return view('admin.rallies.learner', [
            'learner' => $learner,
            'rallies' => Rally::query()->orderBy('position')->orderBy('id')->get(),
            'learnt' => array_fill_keys($learner->checks()->pluck('rally_id')->all(), true),
        ]);
    }

    /** @return array<string, mixed> */
    private function validated(Request $request): array
    {
        $sichos = [];
        foreach ($request->input('sichos', []) as $sicha) {
            if (! is_array($sicha)) {
                continue;
            }
            $links = [];
            foreach ($sicha['links'] ?? [] as $link) {
                if (! is_array($link)) {
                    continue;
                }
                $label = trim((string) ($link['label'] ?? ''));
                $href = trim((string) ($link['href'] ?? ''));
                if ($label === '' && $href === '') {
                    continue;
                }
                $links[] = ['label' => $label, 'href' => $href === '' ? null : $href];
            }
            $title = trim((string) ($sicha['title'] ?? ''));
            $pages = $sicha['pages'] ?? null;
            $pages = is_string($pages) ? trim($pages) : $pages;
            if ($title === '' && ($pages === null || $pages === '') && $links === []) {
                continue;
            }
            $sichos[] = [
                'title' => $title,
                'pages' => $pages === '' ? null : $pages,
                'links' => $links,
            ];
        }
        $request->merge(['sichos' => $sichos]);

        return $request->validate([
            'week_label' => ['required', 'string', 'max:120'],
            'parsha' => ['nullable', 'string', 'max:200'],
            'hebrew_date' => ['nullable', 'string', 'max:200'],
            'position' => ['nullable', 'integer', 'min:1', 'max:9999'],
            'sichos' => ['array'],
            'sichos.*.title' => ['required', 'string', 'max:500'],
            'sichos.*.pages' => ['nullable', 'integer', 'min:0', 'max:999'],
            'sichos.*.links' => ['array'],
            'sichos.*.links.*.label' => ['required', 'string', 'max:200'],
            'sichos.*.links.*.href' => ['nullable', 'string', 'max:2000', 'regex:/^https?:\\/\\//i'],
        ], [], [
            'week_label' => 'week',
            'hebrew_date' => 'Hebrew date',
            'sichos.*.title' => 'sicha title',
            'sichos.*.pages' => 'pages',
            'sichos.*.links.*.label' => 'link name',
            'sichos.*.links.*.href' => 'link',
        ]);
    }

    /** @param  list<array<string, mixed>>  $sichos */
    private function syncSichos(Rally $rally, array $sichos): void
    {
        $rally->sichos()->delete();
        foreach (array_values($sichos) as $i => $sicha) {
            $rally->sichos()->create([
                'position' => $i + 1,
                'title' => $sicha['title'],
                'pages' => $sicha['pages'] ?? null,
                'links' => array_values(array_map(fn ($link) => [
                    'label' => $link['label'],
                    'href' => ($link['href'] ?? '') !== '' ? $link['href'] : null,
                ], $sicha['links'] ?? [])),
            ]);
        }
    }

    /** @return list<array{title: string, pages: mixed, links: list<array{label: string, href: ?string}>}> */
    private function formSichos(?Rally $rally): array
    {
        $old = old('sichos');
        if (is_array($old)) {
            return $old;
        }
        if (! $rally || ! $rally->exists) {
            return [[
                'title' => '',
                'pages' => '',
                'links' => [['label' => '', 'href' => '']],
            ]];
        }

        return $rally->sichos->map(fn (RallySicha $sicha) => [
            'title' => $sicha->title,
            'pages' => $sicha->pages,
            'links' => $sicha->links ?: [['label' => '', 'href' => '']],
        ])->all();
    }
}
