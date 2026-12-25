<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Rally;
use App\Models\RallyLearner;
use App\Support\IndividualRallies;
use App\Support\RallyProgress;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Throwable;

/** HQ admin and Rally manager: Rally of the Week, unused and used rallies, and each teacher's progress. */
class RallyController extends Controller
{
    private const LEARNER_TABS = [
        RallyProgress::LEARNED,
        RallyProgress::MISSED,
        RallyProgress::THIS_WEEK,
        RallyProgress::NOT_SCHEDULED,
        'all',
    ];

    public function index()
    {
        $rallies = $this->rallies();
        if ($rallies === null) {
            return view('admin.rallies.index', [
                'current' => null,
                'available' => collect(),
                'used' => collect(),
                'schemaNotice' => 'The rally list is still being updated. Refresh in a moment, or run php artisan migrate --force.',
            ]);
        }

        return view('admin.rallies.index', [
            'current' => $rallies->firstWhere('is_current', true),
            'available' => $rallies->filter(fn (Rally $rally) => ! $rally->scheduled())->values(),
            'used' => $rallies->filter(fn (Rally $rally) => $rally->scheduled())->sortByDesc('used_week')->values(),
            'schemaNotice' => null,
        ]);
    }

    public function destroy(Rally $rally)
    {
        if (! IndividualRallies::ensureReady()) {
            return redirect()->route('admin.rallies')->with('status', 'The rally list is still being updated.');
        }
        if ($rally->scheduled()) {
            return redirect()->route('admin.rallies')->with('status', 'Restore this rally before deleting it.');
        }
        $rally->delete();

        return redirect()->route('admin.rallies')->with('status', 'Removed.');
    }

    public function current(Rally $rally)
    {
        if (! IndividualRallies::ensureReady()) {
            return redirect()->route('admin.rallies')->with('status', 'The rally list is still being updated.');
        }
        if ($rally->scheduled() && ! $rally->is_current) {
            return redirect()->route('admin.rallies')->with('status', 'That rally was already used. Restore it first.');
        }
        $rally->makeCurrent();

        return redirect()->route('admin.rallies')->with('status', 'Rally of the Week updated.');
    }

    public function restore(Rally $rally)
    {
        if (! IndividualRallies::ensureReady()) {
            return redirect()->route('admin.rallies')->with('status', 'The rally list is still being updated.');
        }
        $rally->restoreUnused();

        return redirect()->route('admin.rallies')->with('status', 'Rally restored to the unused list.');
    }

    public function progress()
    {
        $rallies = $this->rallies() ?? collect();
        $learners = RallyProgress::learners();
        $rows = [];
        foreach ($learners as $learner) {
            $learnt = array_fill_keys($learner->checks()->pluck('rally_id')->all(), true);
            $rows[] = [
                'learner' => $learner,
                'progress' => RallyProgress::summary($rallies, $learnt),
                'groups' => $this->groups($rallies, $learnt),
            ];
        }

        return view('admin.rallies.progress', [
            'rows' => $rows,
            'scheduled' => $rallies->filter(fn (Rally $rally) => $rally->scheduled())->count(),
            'total' => $rallies->count(),
        ]);
    }

    public function learner(Request $request, RallyLearner $learner)
    {
        $rallies = $this->rallies() ?? collect();
        $learnt = array_fill_keys($learner->checks()->pluck('rally_id')->all(), true);
        $tab = $request->query('tab');
        if (! in_array($tab, self::LEARNER_TABS, true)) {
            $tab = RallyProgress::LEARNED;
        }

        return view('admin.rallies.learner', [
            'learner' => $learner,
            'progress' => RallyProgress::summary($rallies, $learnt),
            'groups' => $this->groups($rallies, $learnt),
            'tab' => $tab,
        ]);
    }

    /**
     * @param  Collection<int, Rally>  $rallies
     * @param  array<int, true>  $learnt
     * @return array<string, list<Rally>>
     */
    private function groups(Collection $rallies, array $learnt): array
    {
        $groups = [
            RallyProgress::LEARNED => [],
            RallyProgress::MISSED => [],
            RallyProgress::THIS_WEEK => [],
            RallyProgress::NOT_SCHEDULED => [],
        ];
        foreach ($rallies as $rally) {
            $groups[RallyProgress::status($rally, isset($learnt[$rally->id]))][] = $rally;
        }

        return $groups;
    }

    /** @return Collection<int, Rally>|null */
    private function rallies(): ?Collection
    {
        if (! IndividualRallies::ensureReady()) {
            return null;
        }
        try {
            return Rally::query()->orderBy('sort_key')->orderBy('id')->get();
        } catch (Throwable $e) {
            report($e);

            return null;
        }
    }
}
