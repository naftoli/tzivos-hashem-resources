@use('App\Support\ParshaWeeks')
@extends('layouts.admin')

@section('title', 'Rallies | Resources Admin')
@section('page-title', 'Rallies')

@push('head')
    <style>
        table.rally-admin td.date { white-space: nowrap; }
        table.rally-admin td.week { white-space: nowrap; }
        table.rally-admin td.week b { display: block; font-weight: 600; color: #181c32; }
        table.rally-admin td.week .pill { display: table; margin-top: 4px; }
        .rally-now .card-body p { margin: 0 0 8px; }
        .rally-now .buttons { display: flex; gap: 8px; margin-top: 14px; }
        dialog.plan { width: min(420px, calc(100vw - 24px)); padding: 22px 24px; border: 0; border-radius: 10px; box-shadow: 0 10px 40px rgba(24,28,50,.3); color: var(--ink); }
        dialog.plan::backdrop { background: rgba(24,28,50,.45); }
        dialog.plan h2 { margin: 0 0 12px; font-size: 15px; font-weight: 600; color: #181c32; }
        dialog.plan .title { margin: 0 0 16px; color: var(--blue); font-weight: 600; }
        dialog.plan select { width: 100%; }
        dialog.plan .hint { margin: 6px 0 18px; color: #7e8299; font-size: 12px; }
        dialog.plan .buttons { display: flex; gap: 8px; }
        @media (min-width: 901px) {
            table.rally-admin td.acts form, table.rally-admin td.acts > button { margin-left: 4px; }
        }
        @media (max-width: 1500px) and (min-width: 901px) {
            table.rally-admin.pick td.acts { white-space: normal; width: 275px; min-width: 275px; }
            table.rally-admin.pick td.acts .act { margin: 2px 0; }
        }
        @media (max-width: 900px) {
            table.rally-admin, table.rally-admin tbody { display: block; }
            table.rally-admin thead { display: none; }
            table.rally-admin tr { display: block; }
            table.rally-admin tr.row { display: flex; flex-wrap: wrap; gap: 4px 12px; padding: 14px 4px; border-bottom: 1px solid var(--line); direction: rtl; }
            table.rally-admin tr.row td { padding: 0; border: 0; background: none !important; }
            table.rally-admin td.empty { display: block; }
            table.rally-admin tr.row td.primary, table.rally-admin tr.row td.wide, table.rally-admin tr.row td.acts { flex: 0 0 100%; direction: ltr; text-align: left; white-space: normal; }
            table.rally-admin tr.row td.primary { direction: rtl; text-align: right; font-size: 14px; }
            table.rally-admin tr.row td.acts { display: flex; flex-wrap: wrap; gap: 8px; margin-top: 6px; }
            table.rally-admin td.acts .act { height: 40px; }
            .rally-now .act { height: 40px; }
            dialog.plan select { height: 46px; font-size: 16px; }
        }
    </style>
@endpush

@section('content')
    @if (session('status'))
        <div class="ok">{{ session('status') }}</div>
    @endif
    @if ($errors->any())
        <div class="error">{{ $errors->first() }}</div>
    @endif
    @if (! empty($schemaNotice))
        <div class="error">{{ $schemaNotice }}</div>
    @endif

    <div class="card rally-now">
        <div class="card-head">
            <h2>Rally of the Week</h2>
            <span class="sub">This week: {{ ParshaWeeks::label($thisWeek) }}</span>
            <div class="right">
                <a class="btn light" href="{{ route('admin.rallies.progress') }}">Teacher progress</a>
            </div>
        </div>
        <div class="card-body">
            @if ($current)
                <p class="primary" dir="rtl" style="font-size:20px;font-weight:700">{{ $current->title }}</p>
                <p dir="rtl">{{ $current->hebrew_date }} · {{ $current->hebrew_year }}</p>
                @if ($current->week_of)
                    <p>Week: {{ ParshaWeeks::label($current->week_of) }}</p>
                @endif
                @if ($current->week_of !== $thisWeek)
                    <p>No rally is set for this week yet. This one stays up until another rally takes over.</p>
                @endif
                <div>
                    @foreach (($current->links ?? []) as $link)
                        @if (! empty($link['href']))
                            <a href="{{ $link['href'] }}" target="_blank" rel="noopener noreferrer">{{ $link['label'] }}</a>@if (! $loop->last) · @endif
                        @else
                            <span>{{ $link['label'] ?? '' }}</span>@if (! $loop->last) · @endif
                        @endif
                    @endforeach
                </div>
                <div class="buttons">@include('admin.rallies._change_week', ['rally' => $current])</div>
            @else
                <p style="margin:0">No Rally of the Week is set. Pick one from Available rallies.</p>
            @endif
        </div>
    </div>

    <div class="card">
        <div class="card-head">
            <h2>Upcoming weeks</h2>
            <span class="sub">{{ $upcoming->count() }}</span>
        </div>
        <div class="card-body" style="padding-top:6px">
            @include('admin.rallies._weeks', ['rallies' => $upcoming, 'empty' => 'No rallies are scheduled.'])
        </div>
    </div>

    <div class="card">
        <div class="card-head">
            <h2>Available rallies</h2>
            <span class="sub">{{ $available->count() }} unused</span>
        </div>
        <div class="card-body" style="padding-top:6px">
            <table class="tbl rally-admin pick">
                <thead>
                    <tr>
                        <th>Rally</th>
                        <th>Date</th>
                        <th>Year</th>
                        <th>PDF links</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($available as $rally)
                        <tr class="row">
                            <td class="primary" dir="rtl">{{ $rally->title }}</td>
                            <td class="date" dir="rtl">{{ $rally->hebrew_date }}</td>
                            <td class="date" dir="rtl">{{ $rally->hebrew_year }}</td>
                            <td class="wide">
                                @foreach (($rally->links ?? []) as $link)
                                    @if (! empty($link['href']))
                                        <a href="{{ $link['href'] }}" target="_blank" rel="noopener noreferrer">{{ $link['label'] }}</a>@if (! $loop->last) · @endif
                                    @else
                                        <span>{{ $link['label'] ?? '' }}</span>@if (! $loop->last) · @endif
                                    @endif
                                @endforeach
                            </td>
                            <td class="acts">
                                <form method="POST" action="{{ route('admin.rallies.current', $rally) }}" style="display:inline" @if ($byWeek->has($thisWeek)) onsubmit="return confirm('This week already has a rally. Replace it? That rally goes back to Available rallies.')" @endif>
                                    @csrf
                                    <button type="submit" class="act text">Pick as Rally of the Week</button>
                                </form>
                                <button type="button" class="act text" data-plan="{{ $rally->id }}" data-action="{{ route('admin.rallies.schedule', $rally) }}" data-title="{{ $rally->title }}" data-week="{{ $nextWeek }}">Schedule Rally of the Week</button>
                                <form method="POST" action="{{ route('admin.rallies.destroy', $rally) }}" style="display:inline" onsubmit="return confirm('Delete this rally?')">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="act text">Delete</button>
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr><td class="empty" colspan="5">No unused rallies.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="card">
        <div class="card-head">
            <h2>Past weeks</h2>
            <span class="sub">{{ $past->count() }}</span>
        </div>
        <div class="card-body" style="padding-top:6px">
            @include('admin.rallies._weeks', ['rallies' => $past, 'empty' => 'No past week has a rally yet.'])
        </div>
    </div>

    <dialog class="plan" id="plan" aria-labelledby="plan-heading">
        <h2 id="plan-heading">Schedule Rally of the Week</h2>
        <p class="title" dir="rtl"></p>
        <form method="POST">
            @csrf
            @method('PUT')
            <input type="hidden" name="rally">
            <label for="plan-week">Week</label>
            <select id="plan-week" name="week" required>
                @foreach ([
                    'This week' => [$thisWeek],
                    'Upcoming weeks' => array_filter($weeks, fn ($week) => $week > $thisWeek),
                    'Past weeks' => array_reverse(array_filter($weeks, fn ($week) => $week < $thisWeek)),
                ] as $group => $list)
                    <optgroup label="{{ $group }}">
                        @foreach ($list as $week)
                            <option value="{{ $week }}" @if ($byWeek->has($week)) data-taken="{{ $byWeek[$week]->id }}" @endif>{{ ParshaWeeks::label($week) }}{{ $byWeek->has($week) ? ' (has a rally)' : '' }}</option>
                        @endforeach
                    </optgroup>
                @endforeach
            </select>
            <p class="hint" data-group="This week" hidden>This week. It becomes the Rally of the Week right away.</p>
            <p class="hint" data-group="Upcoming weeks" hidden>Upcoming. It becomes the Rally of the Week when this week starts, Sunday at 12:00 AM New York time.</p>
            <p class="hint" data-group="Past weeks" hidden>Past. It is saved as the rally of that week. The Rally of the Week does not change.</p>
            <div class="error" hidden></div>
            <div class="buttons">
                <button type="submit" class="btn">Save</button>
                <button type="button" class="btn light" data-close>Cancel</button>
            </div>
        </form>
    </dialog>
@endsection

@push('scripts')
<script>
// One week box for every rally: "Schedule Rally of the Week" and "Change week" fill it in and open it
(function () {
    var plan = document.getElementById('plan'), form = plan.querySelector('form'), error = plan.querySelector('.error'), weeks = form.elements.week;
    function explain() {
        var option = weeks.selectedOptions[0], group = option ? option.parentNode.label : '';
        plan.querySelectorAll('.hint').forEach(function (hint) { hint.hidden = hint.dataset.group !== group; });
    }
    function open(btn, week, message) {
        form.action = btn.dataset.action;
        form.elements.rally.value = btn.dataset.plan;
        // One rally per week: only the rally's own week can still be picked
        weeks.querySelectorAll('[data-taken]').forEach(function (option) { option.disabled = option.dataset.taken !== btn.dataset.plan; });
        weeks.value = week;
        explain();
        plan.querySelector('.title').textContent = btn.dataset.title;
        error.textContent = message;
        error.hidden = !message;
        plan.showModal();
    }
    document.querySelectorAll('[data-plan]').forEach(function (btn) {
        btn.addEventListener('click', function () { open(btn, btn.dataset.week, ''); });
    });
    weeks.addEventListener('change', explain);
    plan.querySelector('[data-close]').addEventListener('click', function () { plan.close(); });
    // The week was refused: open the same rally again with the reason
    var refused = @json($errors->has('week') ? ['rally' => (string) old('rally'), 'week' => old('week'), 'message' => $errors->first('week')] : null);
    var again = refused && document.querySelector('[data-plan="' + CSS.escape(refused.rally) + '"]');
    if (again) open(again, refused.week, refused.message);
})();
</script>
@endpush
