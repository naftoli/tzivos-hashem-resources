<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Rally;
use App\Models\RallyLearner;
use App\Support\IndividualRallies;
use App\Support\ParshaWeeks;
use App\Support\RallyProgress;
use App\Support\RallySchedule;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;

/** HQ admin and Rally manager: the rally of each week, past, current and upcoming, unused rallies, and each teacher's progress. */
class RallyController extends Controller
{
    /** Has an upcoming week. Only the admin tells these apart: the public site gets them as not scheduled. */
    private const SCHEDULED = 'scheduled';

    private const LEARNER_TABS = [
        RallyProgress::LEARNED,
        RallyProgress::MISSED,
        RallyProgress::THIS_WEEK,
        self::SCHEDULED,
        RallyProgress::NOT_SCHEDULED,
        'all',
    ];

    private const WEEK_TAKEN = 'That week already has a rally. Pick another week, or change or remove that rally first.';

    public function index()
    {
        $ready = $this->rallies();
        $rallies = $ready ?? collect();
        $thisWeek = ParshaWeeks::current();
        $byWeek = $rallies->whereNotNull('week_of')->keyBy('week_of');

        return view('admin.rallies.index', [
            'current' => $rallies->firstWhere('is_current', true),
            'upcoming' => $rallies->filter(fn (Rally $rally) => $rally->upcoming())->sortBy('week_of')->values(),
            'available' => $rallies->filter(fn (Rally $rally) => ! $rally->scheduled() && ! $rally->upcoming())->values(),
            // A rally used before rallies had weeks can be without one. It goes last.
            'past' => $rallies->filter(fn (Rally $rally) => $rally->scheduled() && $rally->week_of !== $thisWeek)->sortByDesc('week_of')->values(),
            'thisWeek' => $thisWeek,
            'byWeek' => $byWeek,
            'weeks' => RallySchedule::weeks(),
            // After a past week, the next one offered is the past week after it, so earlier weeks can be filled in a row
            'nextWeek' => RallySchedule::nextFree($byWeek->all(), session('week', $thisWeek)),
            'schemaNotice' => $ready === null ? 'The rally list is still being updated. Refresh in a moment, or run php artisan migrate --force.' : null,
        ]);
    }

    public function destroy(Rally $rally)
    {
        if (! IndividualRallies::ensureReady()) {
            return redirect()->route('admin.rallies')->with('status', 'The rally list is still being updated.');
        }
        $rally->refresh();
        if ($rally->scheduled() || $rally->upcoming()) {
            return redirect()->route('admin.rallies')->withErrors(['rally' => 'That rally has a week. Remove it from its week before deleting it.']);
        }
        $rally->delete();

        return redirect()->route('admin.rallies')->with('status', 'Removed.');
    }

    /** Give the current week to this rally. The rally that had it, if any, goes back to the available list. */
    public function current(Rally $rally)
    {
        if (! IndividualRallies::ensureReady()) {
            return redirect()->route('admin.rallies')->with('status', 'The rally list is still being updated.');
        }
        $rally->refresh();
        if ($rally->scheduled() && ! $rally->is_current) {
            return redirect()->route('admin.rallies')->withErrors(['rally' => 'That rally already has a week. Use Change week.']);
        }
        $week = ParshaWeeks::current();
        $replaced = DB::transaction(function () use ($rally, $week) {
            $replaced = Rally::query()->where('week_of', $week)->whereKeyNot($rally->id)->first();
            $replaced?->removeWeek();
            $rally->assignWeek($week);

            return $replaced;
        });

        return redirect()->route('admin.rallies')->with('status', 'Rally of the Week updated for '.ParshaWeeks::label($week).'.'
            .($replaced ? ' The rally that had this week is back under Available rallies.' : ''));
    }

    /** Take a rally off the current week or a past week. */
    public function restore(Rally $rally)
    {
        if (! IndividualRallies::ensureReady()) {
            return redirect()->route('admin.rallies')->with('status', 'The rally list is still being updated.');
        }
        $rally->refresh()->removeWeek();

        return redirect()->route('admin.rallies')->with('status', 'Removed from its week. The rally is back under Available rallies.');
    }

    /** Give a rally a past week, the current week or an upcoming week, or move it to another one. */
    public function schedule(Request $request, Rally $rally)
    {
        if (! IndividualRallies::ensureReady()) {
            return redirect()->route('admin.rallies')->withErrors(['rally' => 'The rally list is still being updated.']);
        }
        $request->validate([
            'week' => ['bail', 'required', 'string', Rule::in(RallySchedule::weeks()), Rule::unique('rallies', 'week_of')->ignore($rally->id)],
        ], [
            'week.required' => 'Pick a week.',
            'week.string' => 'Pick a week.',
            'week.in' => 'Pick a week from the list.',
            'week.unique' => self::WEEK_TAKEN,
        ]);
        $week = $request->input('week');
        try {
            $rally->refresh()->assignWeek($week);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['week' => self::WEEK_TAKEN]);
        }

        $done = match ($week <=> ParshaWeeks::current()) {
            -1 => 'Saved for ',
            0 => 'Rally of the Week updated for ',
            1 => 'Scheduled for ',
        };

        return redirect()->route('admin.rallies')->with('status', $done.ParshaWeeks::label($week).'.')->with('week', $week);
    }

    /** Take a rally off an upcoming week. An old screen cannot use this on a rally whose week has started since. */
    public function unschedule(Rally $rally)
    {
        if (! IndividualRallies::ensureReady()) {
            return redirect()->route('admin.rallies')->withErrors(['rally' => 'The rally list is still being updated.']);
        }
        $rally->refresh();
        if (! $rally->upcoming()) {
            return redirect()->route('admin.rallies')->withErrors(['rally' => 'That rally is not on the schedule.']);
        }
        $rally->removeWeek();

        return redirect()->route('admin.rallies')->with('status', 'Removed from the schedule.');
    }

    public function progress()
    {
        $rallies = $this->rallies() ?? collect();
        $learners = RallyProgress::learners();
        $rows = [];
        foreach ($learners as $learner) {
            $learnt = array_fill_keys($learner->checks()->pluck('rally_id')->all(), true);
            $groups = $this->groups($rallies, $learnt);
            $rows[] = [
                'learner' => $learner,
                'progress' => ['not_scheduled' => count($groups[RallyProgress::NOT_SCHEDULED])] + RallyProgress::summary($rallies, $learnt),
                'groups' => $groups,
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
            self::SCHEDULED => [],
            RallyProgress::NOT_SCHEDULED => [],
        ];
        foreach ($rallies as $rally) {
            $status = RallyProgress::status($rally, isset($learnt[$rally->id]));
            $groups[$status === RallyProgress::NOT_SCHEDULED && $rally->upcoming() ? self::SCHEDULED : $status][] = $rally;
        }
        usort($groups[self::SCHEDULED], fn (Rally $a, Rally $b) => $a->week_of <=> $b->week_of);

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
