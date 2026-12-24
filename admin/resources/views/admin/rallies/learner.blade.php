@extends('layouts.admin')

@section('title', ($learner->name ?: $learner->email).' | Rallies | Resources Admin')
@section('page-title', 'Rallies')

@section('content')
    <div class="card">
        <div class="card-head">
            <h2>{{ $learner->name ?: $learner->email }}</h2>
            <span class="sub">{{ $learner->email }} · {{ $learner->mashpia_role ?: \App\Models\User::roleLabel($learner->role) }}</span>
            <div class="right"><a class="btn light" href="{{ route('admin.rallies.progress') }}">Teacher progress</a></div>
        </div>
        <div class="card-body">
            <p style="margin:0 0 6px">{{ $progress['scheduled_learned'] }} of {{ $progress['scheduled_total'] }} scheduled weeks learned</p>
            <p style="margin:0">{{ $progress['total_learned'] }} of {{ $progress['total'] }} total rallies learned</p>
        </div>
    </div>

    @foreach ([
        'learned' => 'Learned',
        'this_week' => 'This week',
        'missed' => 'Missed',
        'not_scheduled' => 'Not scheduled yet',
    ] as $key => $label)
        <div class="card">
            <div class="card-head">
                <h2>{{ $label }}</h2>
                <span class="sub">{{ count($groups[$key]) }}</span>
            </div>
            <div class="card-body" style="padding-top:6px">
                <table class="tbl">
                    <thead>
                        <tr>
                            <th>Rally</th>
                            <th>Date</th>
                            <th>Year</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($groups[$key] as $rally)
                            <tr class="row">
                                <td class="primary" dir="rtl">{{ $rally->title }}</td>
                                <td dir="rtl">{{ $rally->hebrew_date }}</td>
                                <td dir="rtl">{{ $rally->hebrew_year }}</td>
                            </tr>
                        @empty
                            <tr><td class="empty" colspan="3">None.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    @endforeach
@endsection
