@extends('layouts.admin')

@section('title', ($learner->name ?: $learner->email).' | Rallies | Resources Admin')
@section('page-title', 'Rallies')

@section('content')
    <div class="card">
        <div class="card-head">
            <h2>{{ $learner->name ?: $learner->email }}</h2>
            <span class="sub">{{ $learner->email }} · {{ $learner->mashpia_role ?: \App\Models\User::roleLabel($learner->role) }} · {{ $learner->checks_count }} learnt</span>
            <div class="right"><a class="btn light" href="{{ route('admin.rallies.progress') }}">Progress</a></div>
        </div>
        <div class="card-body" style="padding-top:6px">
            <table class="tbl">
                <thead>
                    <tr>
                        <th>Week</th>
                        <th>Parsha</th>
                        <th>Date</th>
                        <th>Learnt</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($rallies as $rally)
                        <tr class="row">
                            <td>{{ $rally->week_label }}</td>
                            <td dir="rtl">{{ $rally->parsha }}</td>
                            <td dir="rtl">{{ $rally->hebrew_date }}</td>
                            <td>{{ isset($learnt[$rally->id]) ? 'Learnt' : 'Not learnt' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
@endsection
