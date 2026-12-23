<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Rally;
use App\Models\RallyLearner;
use App\Support\RallyProgress;
use Illuminate\Http\Request;

/** HQ admin: Rally of the Week, unused and used rallies, and each teacher's progress. */
class RallyController extends Controller
{
    public function index()
    {
        $rallies = Rally::query()->orderBy('sort_key')->orderBy('id')->get();

        return view('admin.rallies.index', [
            'current' => $rallies->firstWhere('is_current', true),
            'available' => $rallies->filter(fn (Rally $rally) => ! $rally->scheduled())->values(),
            'used' => $rallies->filter(fn (Rally $rally) => $rally->scheduled())->sortByDesc('used_week')->values(),
        ]);
    }

    public function destroy(Rally $rally)
    {
        if ($rally->scheduled()) {
            return redirect()->route('admin.rallies')->with('status', 'Restore this rally before deleting it.');
        }
        $rally->delete();

        return redirect()->route('admin.rallies')->with('status', 'Removed.');
    }

    public function current(Rally $rally)
    {
        if ($rally->scheduled() && ! $rally->is_current) {
            return redirect()->route('admin.rallies')->with('status', 'That rally was already used. Restore it first.');
        }
        $rally->makeCurrent();

        return redirect()->route('admin.rallies')->with('status', 'Rally of the Week updated.');
    }

    public function restore(Rally $rally)
    {
        $rally->restoreUnused();

        return redirect()->route('admin.rallies')->with('status', 'Rally restored to the unused list.');
    }

    public function progress()
    {
        $rallies = Rally::query()->orderBy('sort_key')->orderBy('id')->get();
        $learners = RallyProgress::learners();
        $rows = [];
        foreach ($learners as $learner) {
            $learnt = array_fill_keys($learner->checks()->pluck('rally_id')->all(), true);
            $rows[] = [
                'learner' => $learner,
                'progress' => RallyProgress::summary($rallies, $learnt),
            ];
        }

        return view('admin.rallies.progress', [
            'rows' => $rows,
            'scheduled' => $rallies->filter(fn (Rally $rally) => $rally->scheduled())->count(),
            'total' => $rallies->count(),
        ]);
    }

    public function learner(RallyLearner $learner)
    {
        $rallies = Rally::query()->orderBy('sort_key')->orderBy('id')->get();
        $learnt = array_fill_keys($learner->checks()->pluck('rally_id')->all(), true);
        $groups = [
            'learned' => [],
            'missed' => [],
            'not_scheduled' => [],
        ];
        foreach ($rallies as $rally) {
            $groups[RallyProgress::status($rally, isset($learnt[$rally->id]))][] = $rally;
        }

        return view('admin.rallies.learner', [
            'learner' => $learner,
            'progress' => RallyProgress::summary($rallies, $learnt),
            'groups' => $groups,
        ]);
    }
}
