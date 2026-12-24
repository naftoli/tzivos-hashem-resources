@extends('layouts.admin')

@section('title', 'Rallies | Resources Admin')
@section('page-title', 'Rallies')

@php($columns = [
    'name' => 'Name',
    'email' => 'Email',
    'scheduled_learned' => 'Scheduled weeks done',
    'total_learned' => 'Total rallies learned',
    'this_week' => 'This week',
    'missed' => 'Missed',
    'not_scheduled' => 'Not scheduled yet',
])
@php($textColumns = ['name', 'email'])
@php($numColumns = ['this_week', 'missed', 'not_scheduled'])

@push('head')
    <style>
        /* the browser must not follow a teacher's row to its new place after a sort */
        table.progress { overflow-anchor: none; }
        table.progress > thead th { position: sticky; top: var(--topbar); z-index: 5; background: #fff; border-bottom: 0; box-shadow: inset 0 -1px 0 var(--line), 0 6px 8px -6px rgba(82,63,105,.18); white-space: normal; vertical-align: bottom; }
        table.progress > thead th[aria-sort] { padding: 0; }
        table.progress .sort { display: block; width: 100%; padding: 12px 10px; border: 0; background: none; color: #7e8299; font: inherit; letter-spacing: inherit; text-transform: inherit; text-align: left; cursor: pointer; }
        table.progress th.num .sort { text-align: right; }
        table.progress .sort span { white-space: nowrap; }
        table.progress .sort i { display: inline-block; width: 18px; margin-left: 5px; border-radius: 5px; line-height: 18px; text-align: center; background: #f3f6f9; font-size: 10px; font-style: normal; letter-spacing: 0; }
        table.progress .sort i::before { content: '⇅'; font-size: 12px; }
        table.progress .sort:hover, table.progress [aria-sort$=ending] .sort { color: var(--blue); }
        table.progress .sort:hover i { background: #e1f0ff; }
        table.progress [aria-sort$=ending] .sort i { background: var(--blue); color: #fff; }
        table.progress [aria-sort=ascending] .sort i::before { content: '▲'; font-size: inherit; }
        table.progress [aria-sort=descending] .sort i::before { content: '▼'; font-size: inherit; }
        .sort-bar { display: none; }
        table.progress > tbody:nth-of-type(even) > tr.row > td { background: #f9fafc; }
        table.progress .show { display: flex; gap: 8px; justify-content: flex-end; }
        table.progress .show svg { width: 12px; height: 12px; margin-left: 6px; transition: transform .15s; }
        table.progress .show [aria-expanded=true] { background: var(--blue); color: #fff; }
        table.progress .show [aria-expanded=true] svg { transform: rotate(180deg); }
        table.progress > tbody > tr.lists > td { padding: 6px 10px 18px; }
        table.progress .rally-panel h3 { margin: 10px; font-size: 13px; font-weight: 600; color: #181c32; }
        table.progress .rally-panel tr:last-child td { border-bottom: 0; }
        @media (min-width: 901px) and (max-width: 1240px) {
            table.progress .show { flex-direction: column; gap: 6px; }
            table.progress .show .act { justify-content: space-between; }
            table.progress > thead th:not([aria-sort]), table.progress .sort, table.progress > tbody > tr.row > td { padding-left: 6px; padding-right: 6px; }
            table.progress .sort span { white-space: normal; }
            table.progress > tbody > tr.row > td.primary { min-width: 120px; overflow-wrap: anywhere; }
            table.progress > tbody > tr.row > td.email { min-width: 145px; overflow-wrap: anywhere; }
        }
        @media (max-width: 900px) {
            /* overflow hidden or auto on a parent would stop the top bar and the sort bar from sticking */
            body, body.nav-open { overflow-x: clip; overflow-y: visible; }
            .progress-body { overflow: visible; padding-top: 0 !important; }
            .sort-bar { display: flex; align-items: center; gap: 8px; position: sticky; top: var(--topbar); z-index: 5; margin: 0 -12px; padding: 8px 12px; background: #fff; border-bottom: 1px solid var(--line); box-shadow: 0 6px 8px -6px rgba(82,63,105,.18); }
            .sort-bar label { position: absolute; top: 12px; left: 23px; margin: 0; color: #7e8299; font-size: 10.5px; line-height: 14px; pointer-events: none; }
            .sort-bar select { flex: 1 1 0; min-width: 0; height: 46px; padding: 14px 4px 0 10px; font-size: 16px; }
            .sort-bar button { flex: 0 0 auto; min-width: 100px; height: 46px; padding: 0 6px; font-size: 13px; }
            table.progress, table.progress > tbody { display: block; }
            table.progress > thead { display: none; }
            table.progress > tbody { padding: 14px 0; border-bottom: 1px solid var(--line); }
            table.progress > tbody:last-child { border-bottom: 0; }
            table.progress > tbody > tr.row { display: grid; grid-template-columns: repeat(6, minmax(0, 1fr)); gap: 10px 8px; }
            table.progress > tbody > tr.row > td { grid-column: span 2; padding: 0; border: 0; text-align: left; white-space: normal; background: none !important; }
            table.progress > tbody > tr.row > td.wide { grid-column: 1 / -1; overflow-wrap: anywhere; }
            table.progress > tbody > tr.row > td.half { grid-column: span 3; }
            table.progress > tbody > tr.row > td.primary { font-size: 15px; }
            table.progress > tbody > tr.row > td.email { margin-top: -8px; color: #7e8299; }
            table.progress > tbody > tr.row > td[data-label] { font-size: 14px; font-weight: 600; }
            table.progress > tbody > tr.row > td[data-label]::before { content: attr(data-label); display: block; color: #7e8299; font-size: 11.5px; font-weight: 500; }
            table.progress .show .act { flex: 1 1 0; height: 42px; font-size: 13px; }
            table.progress > tbody > tr.lists:not([hidden]), table.progress > tbody > tr.lists > td { display: block; }
            table.progress > tbody > tr.lists > td { padding: 8px 0 0; border: 0; }
            table.progress .rally-panel h3 { margin: 10px 8px 4px; }
        }
    </style>
@endpush

@section('content')
    <div class="card">
        <div class="card-head">
            <h2>Teacher progress</h2>
            <span class="sub">{{ count($rows) }} · {{ $scheduled }} scheduled · {{ $total }} rallies</span>
            <div class="right"><a class="btn light" href="{{ route('admin.rallies') }}">Rallies</a></div>
        </div>
        <div class="card-body progress-body" style="padding-top:6px">
            @if ($rows)
                <div class="sort-bar">
                    <label for="sort-by">Sort by</label>
                    <select id="sort-by">
                        @foreach ($columns as $key => $label)
                            <option value="{{ $key }}" @selected($key === 'name')>{{ $label }}</option>
                        @endforeach
                    </select>
                    <button type="button" class="act text">A–Z ▲</button>
                </div>
            @endif
            <table class="tbl progress">
                <thead>
                    <tr>
                        @foreach ($columns as $key => $label)
                            @php($lastWord = \Illuminate\Support\Str::afterLast($label, ' '))
                            <th scope="col" data-sort="{{ $key }}" data-type="{{ in_array($key, $textColumns, true) ? 'text' : 'number' }}" aria-sort="{{ $key === 'name' ? 'ascending' : 'none' }}" @class(['num' => in_array($key, $numColumns, true)])><button type="button" class="sort">{{ substr($label, 0, -strlen($lastWord)) }}<span>{{ $lastWord }}<i aria-hidden="true"></i></span></button></th>
                        @endforeach
                        <th scope="col" class="num">Show rallies</th>
                    </tr>
                </thead>
                @forelse ($rows as $row)
                    @php($learner = $row['learner'])
                    @php($progress = $row['progress'])
                    @php($lists = ['Learned' => $row['groups']['learned'], 'Missed' => $row['groups']['missed']])
                    @php($values = ['name' => $learner->name ?: $learner->email, 'email' => $learner->email] + $progress)
                    <tbody class="teacher" @foreach ($columns as $key => $label) data-{{ $key }}="{{ $values[$key] }}" @endforeach>
                        <tr class="row">
                            <td class="primary wide"><a href="{{ route('admin.rallies.learner', $learner) }}">{{ $values['name'] }}</a></td>
                            <td class="wide email">{{ $learner->email }}</td>
                            <td class="half" data-label="Scheduled weeks done">{{ $progress['scheduled_learned'] }} / {{ $progress['scheduled_total'] }}</td>
                            <td class="half" data-label="Total rallies learned">{{ $progress['total_learned'] }} / {{ $progress['total'] }}</td>
                            <td class="num" data-label="This week">{{ $progress['this_week'] }}</td>
                            <td class="num" data-label="Missed">{{ $progress['missed'] }}</td>
                            <td class="num" data-label="Not scheduled yet">{{ $progress['not_scheduled'] }}</td>
                            <td class="wide">
                                <div class="show">
                                    @foreach ($lists as $label => $rallies)
                                        <button type="button" class="act text" aria-expanded="false" aria-controls="rallies-{{ $learner->id }}-{{ strtolower($label) }}">{{ $label }} ({{ count($rallies) }})<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 9l6 6 6-6"/></svg></button>
                                    @endforeach
                                </div>
                            </td>
                        </tr>
                        <tr class="lists" hidden>
                            <td colspan="8">
                                @foreach ($lists as $label => $rallies)
                                    <div class="rally-panel" id="rallies-{{ $learner->id }}-{{ strtolower($label) }}" hidden>
                                        <h3>{{ $label }}</h3>
                                        @include('admin.rallies._list', ['rallies' => $rallies])
                                    </div>
                                @endforeach
                            </td>
                        </tr>
                    </tbody>
                @empty
                    <tbody><tr><td class="empty" colspan="8">No teachers yet.</td></tr></tbody>
                @endforelse
            </table>
        </div>
    </div>
@endsection

@push('scripts')
<script>
// Learned / Missed: one list open at a time per teacher; pressing the open one closes it
document.querySelectorAll('table.progress .show button').forEach(function (btn) {
    btn.addEventListener('click', function () {
        var open = btn.getAttribute('aria-expanded') !== 'true';
        btn.parentNode.querySelectorAll('button').forEach(function (b) {
            var on = open && b === btn;
            b.setAttribute('aria-expanded', on);
            document.getElementById(b.getAttribute('aria-controls')).hidden = !on;
        });
        btn.closest('tbody').querySelector('tr.lists').hidden = !open;
    });
});

// Sort by any column. Each teacher is one tbody, so their Learned / Missed lists move with them.
(function () {
    var table = document.querySelector('table.progress');
    var teachers = Array.from(table.querySelectorAll(':scope > tbody.teacher'));
    if (!teachers.length) return;
    var heads = Array.from(table.querySelectorAll('th[data-sort]'));
    var bar = document.querySelector('.sort-bar'), pick = bar.querySelector('select'), flip = bar.querySelector('button');
    var compare = new Intl.Collator('en', { sensitivity: 'base', numeric: true }).compare;
    var key, descending;

    function isText(k) { return table.querySelector('th[data-sort="' + k + '"]').dataset.type === 'text'; }
    function value(teacher, k) { return teacher.getAttribute('data-' + k); }

    function sort(k, desc) {
        key = k;
        descending = desc;
        var text = isText(k);
        teachers.sort(function (a, b) {
            var order = text ? compare(value(a, k), value(b, k)) : value(a, k) - value(b, k);
            return (desc ? -order : order) || compare(value(a, 'name'), value(b, 'name')) || compare(value(a, 'email'), value(b, 'email'));
        });
        table.append.apply(table, teachers);
        heads.forEach(function (th) {
            th.setAttribute('aria-sort', th.dataset.sort !== k ? 'none' : desc ? 'descending' : 'ascending');
        });
        pick.value = k;
        flip.textContent = (text ? (desc ? 'Z–A' : 'A–Z') : (desc ? 'Highest first' : 'Lowest first')) + (desc ? ' ▼' : ' ▲');
    }

    // Part-way down the list, go back up so the new first teacher shows right under the pinned row
    function showFirst() {
        var above = table.getBoundingClientRect().top - document.querySelector('.top').offsetHeight - bar.offsetHeight;
        if (above < 0) window.scrollBy(0, above);
    }

    // A new column starts at A–Z, or at the highest number
    function choose(k) {
        sort(k, k === key ? !descending : !isText(k));
        showFirst();
    }

    heads.forEach(function (th) {
        th.querySelector('button').addEventListener('click', function () { choose(th.dataset.sort); });
    });
    pick.addEventListener('change', function () { choose(pick.value); });
    flip.addEventListener('click', function () { choose(key); });
    sort('name', false);
})();
</script>
@endpush
