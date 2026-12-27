@extends('layouts.admin')

@section('title', 'Rallies | Resources Admin')
@section('page-title', 'Rallies')

@push('head')
    <style>
        table.rally-admin td.date { white-space: nowrap; }
        table.rally-admin td.live { white-space: nowrap; font-weight: 600; color: #181c32; }
        dialog.plan { width: min(420px, calc(100vw - 24px)); padding: 22px 24px; border: 0; border-radius: 10px; box-shadow: 0 10px 40px rgba(24,28,50,.3); color: var(--ink); }
        dialog.plan::backdrop { background: rgba(24,28,50,.45); }
        dialog.plan h2 { margin: 0 0 12px; font-size: 15px; font-weight: 600; color: #181c32; }
        dialog.plan .title { margin: 0 0 16px; color: var(--blue); font-weight: 600; }
        dialog.plan .input { width: 100%; }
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
            dialog.plan .input { font-size: 16px; }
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

    <div class="card">
        <div class="card-head">
            <h2>Rally of the Week</h2>
            <div class="right">
                <a class="btn light" href="{{ route('admin.rallies.progress') }}">Teacher progress</a>
            </div>
        </div>
        <div class="card-body">
            @if ($current)
                <p class="primary" dir="rtl" style="font-size:20px;font-weight:700;margin:0 0 6px">{{ $current->title }}</p>
                <p dir="rtl" style="margin:0 0 8px">{{ $current->hebrew_date }} · {{ $current->hebrew_year }}</p>
                <p style="margin:0 0 8px">Week {{ $current->used_week }}@if ($current->used_at) · picked {{ $current->used_at->timezone(config('admin.timezone'))->format('j M Y') }}@endif</p>
                <div>
                    @foreach (($current->links ?? []) as $link)
                        @if (! empty($link['href']))
                            <a href="{{ $link['href'] }}" target="_blank" rel="noopener noreferrer">{{ $link['label'] }}</a>@if (! $loop->last) · @endif
                        @else
                            <span>{{ $link['label'] ?? '' }}</span>@if (! $loop->last) · @endif
                        @endif
                    @endforeach
                </div>
            @else
                <p style="margin:0">No Rally of the Week is set. Pick one from the unused list.</p>
            @endif
        </div>
    </div>

    <div class="card">
        <div class="card-head">
            <h2>Scheduled rallies</h2>
            <span class="sub">{{ $upcoming->count() }}</span>
        </div>
        <div class="card-body" style="padding-top:6px">
            <table class="tbl rally-admin">
                <thead>
                    <tr>
                        <th>Starts</th>
                        <th>Rally</th>
                        <th>Date</th>
                        <th>Year</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($upcoming as $rally)
                        <tr class="row">
                            <td class="live wide">{{ $rally->goesLiveLabel() }}</td>
                            <td class="primary" dir="rtl">{{ $rally->title }}</td>
                            <td class="date" dir="rtl">{{ $rally->hebrew_date }}</td>
                            <td class="date" dir="rtl">{{ $rally->hebrew_year }}</td>
                            <td class="acts">
                                <button type="button" class="act text" data-plan="{{ $rally->id }}" data-action="{{ route('admin.rallies.schedule', $rally) }}" data-title="{{ $rally->title }}" data-date="{{ $rally->goes_live_on }}">Change date</button>
                                <form method="POST" action="{{ route('admin.rallies.unschedule', $rally) }}" style="display:inline" onsubmit="return confirm('Remove this rally from the schedule?')">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="act text">Remove</button>
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr><td class="empty" colspan="5">No rallies are scheduled.</td></tr>
                    @endforelse
                </tbody>
            </table>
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
                                <form method="POST" action="{{ route('admin.rallies.current', $rally) }}" style="display:inline">
                                    @csrf
                                    <button type="submit" class="act text">Pick as Rally of the Week</button>
                                </form>
                                <button type="button" class="act text" data-plan="{{ $rally->id }}" data-action="{{ route('admin.rallies.schedule', $rally) }}" data-title="{{ $rally->title }}" data-date="{{ $nextDate }}">Schedule Rally of the Week</button>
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
            <h2>Already used</h2>
            <span class="sub">{{ $used->count() }}</span>
        </div>
        <div class="card-body" style="padding-top:6px">
            <table class="tbl rally-admin">
                <thead>
                    <tr>
                        <th>Rally</th>
                        <th>Date</th>
                        <th>Year</th>
                        <th>Used</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($used as $rally)
                        <tr class="row">
                            <td class="primary" dir="rtl">{{ $rally->title }}</td>
                            <td class="date" dir="rtl">{{ $rally->hebrew_date }}</td>
                            <td class="date" dir="rtl">{{ $rally->hebrew_year }}</td>
                            <td class="wide">
                                @if ($rally->is_current)
                                    <span class="pill orange">Rally of the Week</span>
                                @endif
                                Week {{ $rally->used_week }}
                                @if ($rally->used_at)
                                    · {{ $rally->used_at->timezone(config('admin.timezone'))->format('j M Y') }}
                                @endif
                            </td>
                            <td class="acts">
                                <form method="POST" action="{{ route('admin.rallies.restore', $rally) }}" style="display:inline" onsubmit="return confirm('Restore this rally to the unused list?')">
                                    @csrf
                                    <button type="submit" class="act text">Restore</button>
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr><td class="empty" colspan="5">No rallies have been used yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <dialog class="plan" id="plan" aria-labelledby="plan-heading">
        <h2 id="plan-heading">Schedule Rally of the Week</h2>
        <p class="title" dir="rtl"></p>
        <form method="POST">
            @csrf
            @method('PUT')
            <input type="hidden" name="rally">
            <label for="plan-date">Date</label>
            <input class="input" type="date" id="plan-date" name="date" min="{{ $tomorrow }}" required>
            <p class="hint">It becomes the Rally of the Week when this date starts, New York time.</p>
            <div class="error" hidden></div>
            <div class="buttons">
                <button type="submit" class="btn">Schedule</button>
                <button type="button" class="btn light" data-close>Cancel</button>
            </div>
        </form>
    </dialog>
@endsection

@push('scripts')
<script>
// One date box for every rally: "Schedule Rally of the Week" and "Change date" fill it in and open it
(function () {
    var plan = document.getElementById('plan'), form = plan.querySelector('form'), error = plan.querySelector('.error');
    function open(btn, date, message) {
        form.action = btn.dataset.action;
        form.elements.rally.value = btn.dataset.plan;
        form.elements.date.value = date;
        plan.querySelector('.title').textContent = btn.dataset.title;
        error.textContent = message;
        error.hidden = !message;
        plan.showModal();
    }
    document.querySelectorAll('[data-plan]').forEach(function (btn) {
        btn.addEventListener('click', function () { open(btn, btn.dataset.date, ''); });
    });
    plan.querySelector('[data-close]').addEventListener('click', function () { plan.close(); });
    // The date was refused: open the same rally again with the reason
    var refused = @json($errors->has('date') ? ['rally' => (string) old('rally'), 'date' => (string) old('date'), 'message' => $errors->first('date')] : null);
    var again = refused && document.querySelector('[data-plan="' + CSS.escape(refused.rally) + '"]');
    if (again) open(again, refused.date, refused.message);
})();
</script>
@endpush
