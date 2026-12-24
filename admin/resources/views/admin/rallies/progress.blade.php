@extends('layouts.admin')

@section('title', 'Rallies | Resources Admin')
@section('page-title', 'Rallies')

@push('head')
    <style>
        table.progress > thead th { white-space: normal; vertical-align: bottom; }
        table.progress > tbody:nth-of-type(even) > tr.row > td { background: #f9fafc; }
        table.progress .show { display: flex; gap: 8px; justify-content: flex-end; }
        table.progress .show svg { width: 12px; height: 12px; margin-left: 6px; transition: transform .15s; }
        table.progress .show [aria-expanded=true] { background: var(--blue); color: #fff; }
        table.progress .show [aria-expanded=true] svg { transform: rotate(180deg); }
        table.progress > tbody > tr.lists > td { padding: 6px 10px 18px; }
        table.progress .rally-panel h3 { margin: 10px; font-size: 13px; font-weight: 600; color: #181c32; }
        table.progress .rally-panel tr:last-child td { border-bottom: 0; }
        @media (min-width: 901px) and (max-width: 1200px) {
            table.progress .show { flex-direction: column; gap: 6px; }
            table.progress .show .act { justify-content: space-between; }
            table.progress > thead th, table.progress > tbody > tr.row > td { padding-left: 6px; padding-right: 6px; }
            table.progress > tbody > tr.row > td.email { min-width: 145px; overflow-wrap: anywhere; }
        }
        @media (max-width: 900px) {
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
        <div class="card-body" style="padding-top:6px">
            <table class="tbl progress">
                <thead>
                    <tr>
                        <th>Name</th>
                        <th>Email</th>
                        <th>Scheduled weeks done</th>
                        <th>Total rallies learned</th>
                        <th class="num">This week</th>
                        <th class="num">Missed</th>
                        <th class="num">Not scheduled yet</th>
                        <th class="num">Show rallies</th>
                    </tr>
                </thead>
                @forelse ($rows as $row)
                    @php($learner = $row['learner'])
                    @php($progress = $row['progress'])
                    @php($lists = ['Learned' => $row['groups']['learned'], 'Missed' => $row['groups']['missed']])
                    <tbody>
                        <tr class="row">
                            <td class="primary wide"><a href="{{ route('admin.rallies.learner', $learner) }}">{{ $learner->name ?: $learner->email }}</a></td>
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
</script>
@endpush
