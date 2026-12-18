@extends('layouts.admin')

@section('title', 'Rallies | Resources Admin')
@section('page-title', 'Rallies')

@section('content')
    <div class="card">
        <div class="card-head">
            <h2>Progress</h2>
            <span class="sub">{{ $learners->count() }}</span>
            <div class="right"><a class="btn light" href="{{ route('admin.rallies') }}">Rallies</a></div>
        </div>
        <div class="card-body" style="padding-top:6px">
            <table class="tbl">
                <thead>
                    <tr>
                        <th>Name</th>
                        <th>Email</th>
                        <th>Role</th>
                        <th class="num">Learnt</th>
                        <th>Which</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($learners as $learner)
                        <tr class="row">
                            <td class="primary"><a href="{{ route('admin.rallies.learner', $learner) }}">{{ $learner->name ?: $learner->email }}</a></td>
                            <td>{{ $learner->email }}</td>
                            <td>{{ $learner->mashpia_role ?: \App\Models\User::roleLabel($learner->role) }}</td>
                            <td class="num">{{ $learner->checks_count }}</td>
                            <td>
                                @foreach ($learner->checks as $check)
                                    <div>{{ $check->rally->week_label }}</div>
                                @endforeach
                            </td>
                        </tr>
                    @empty
                        <tr><td class="empty" colspan="5">No one has checked a rally yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
@endsection
