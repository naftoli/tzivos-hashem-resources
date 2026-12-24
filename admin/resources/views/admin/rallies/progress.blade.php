@extends('layouts.admin')

@section('title', 'Rallies | Resources Admin')
@section('page-title', 'Rallies')

@section('content')
    <div class="card">
        <div class="card-head">
            <h2>Teacher progress</h2>
            <span class="sub">{{ count($rows) }} · {{ $scheduled }} scheduled · {{ $total }} rallies</span>
            <div class="right"><a class="btn light" href="{{ route('admin.rallies') }}">Rallies</a></div>
        </div>
        <div class="card-body" style="padding-top:6px">
            <table class="tbl">
                <thead>
                    <tr>
                        <th>Name</th>
                        <th>Email</th>
                        <th>Scheduled weeks done</th>
                        <th>Total rallies learned</th>
                        <th class="num">This week</th>
                        <th class="num">Missed</th>
                        <th class="num">Not scheduled yet</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($rows as $row)
                        @php($learner = $row['learner'])
                        @php($progress = $row['progress'])
                        <tr class="row">
                            <td class="primary"><a href="{{ route('admin.rallies.learner', $learner) }}">{{ $learner->name ?: $learner->email }}</a></td>
                            <td>{{ $learner->email }}</td>
                            <td>{{ $progress['scheduled_learned'] }} / {{ $progress['scheduled_total'] }}</td>
                            <td>{{ $progress['total_learned'] }} / {{ $progress['total'] }}</td>
                            <td class="num">{{ $progress['this_week'] }}</td>
                            <td class="num">{{ $progress['missed'] }}</td>
                            <td class="num">{{ $progress['not_scheduled'] }}</td>
                        </tr>
                    @empty
                        <tr><td class="empty" colspan="7">No teachers yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
@endsection
