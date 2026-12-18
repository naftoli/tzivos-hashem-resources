@extends('layouts.admin')

@section('title', 'Rallies | Resources Admin')
@section('page-title', 'Rallies')

@section('content')
    @if (session('status'))
        <div class="ok">{{ session('status') }}</div>
    @endif

    <div class="card">
        <div class="card-head">
            <h2>Rallies</h2>
            <span class="sub">{{ $rallies->count() }}</span>
            <div class="right">
                <a class="btn light" href="{{ route('admin.rallies.progress') }}">Progress</a>
                <a class="btn" href="{{ route('admin.rallies.create') }}">Add a rally</a>
            </div>
        </div>
        <div class="card-body" style="padding-top:6px">
            <table class="tbl">
                <thead>
                    <tr>
                        <th>Week</th>
                        <th>Parsha</th>
                        <th>Date</th>
                        <th class="num">Sichos</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($rallies as $rally)
                        <tr class="row">
                            <td class="primary"><a href="{{ route('admin.rallies.edit', $rally) }}">{{ $rally->week_label }}</a></td>
                            <td dir="rtl">{{ $rally->parsha }}</td>
                            <td dir="rtl">{{ $rally->hebrew_date }}</td>
                            <td class="num">{{ $rally->sichos_count }}</td>
                            <td class="acts">
                                @if ($rally->is_current)
                                    <span class="pill orange">Rally of the Week</span>
                                @else
                                    <form method="POST" action="{{ route('admin.rallies.current', $rally) }}" style="display:inline">
                                        @csrf
                                        <button type="submit" class="act text">Set as Rally of the Week</button>
                                    </form>
                                @endif
                                <a class="act text" href="{{ route('admin.rallies.edit', $rally) }}">Edit</a>
                                <form method="POST" action="{{ route('admin.rallies.destroy', $rally) }}" style="display:inline" onsubmit="return confirm('Remove this rally?')">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="act text">Remove</button>
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr><td class="empty" colspan="5">No rallies.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
@endsection
