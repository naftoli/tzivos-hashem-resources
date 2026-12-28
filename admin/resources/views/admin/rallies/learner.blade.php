@extends('layouts.admin')

@section('title', ($learner->name ?: $learner->email).' | Rallies | Resources Admin')
@section('page-title', 'Rallies')

@push('head')
    <style>
        .rally-group { margin: 26px 0 4px; font-size: 14px; font-weight: 600; color: #181c32; }
        .rally-group:first-child { margin-top: 12px; }
        .rally-group span { color: var(--muted); font-size: 12px; font-weight: 500; margin-left: 6px; }
        .rally-tabs { min-height: 64px; }
        @media (max-width: 900px) {
            .rally-tabs { min-height: 0; flex-wrap: wrap; gap: 4px 20px; }
            .rally-tabs a { min-height: 40px; }
        }
    </style>
@endpush

@php($labels = [
    'learned' => 'Learned',
    'missed' => 'Missed',
    'this_week' => 'This week',
    'scheduled' => 'Scheduled',
    'not_scheduled' => 'Not scheduled yet',
])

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

    <div class="card">
        <div class="card-head">
            <nav class="tabs rally-tabs" aria-label="Rallies to show">
                @foreach ($labels + ['all' => 'All'] as $key => $label)
                    <a href="{{ route('admin.rallies.learner', ['learner' => $learner, 'tab' => $key]) }}" @if ($tab === $key) class="on" aria-current="page" @endif>{{ $label }} ({{ $key === 'all' ? $progress['total'] : count($groups[$key]) }})</a>
                @endforeach
            </nav>
        </div>
        <div class="card-body" style="padding-top:6px">
            @if ($tab === 'all')
                @foreach ($labels as $key => $label)
                    <h3 class="rally-group">{{ $label }}<span>{{ count($groups[$key]) }}</span></h3>
                    @include('admin.rallies._list', ['rallies' => $groups[$key], 'weeks' => $key === 'scheduled'])
                @endforeach
            @else
                @include('admin.rallies._list', ['rallies' => $groups[$tab], 'weeks' => $tab === 'scheduled'])
            @endif
        </div>
    </div>
@endsection
