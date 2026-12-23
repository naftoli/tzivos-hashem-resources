@extends('layouts.admin')

@section('title', 'Rallies | Resources Admin')
@section('page-title', 'Rallies')

@section('content')
    @if (session('status'))
        <div class="ok">{{ session('status') }}</div>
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
                <p style="margin:0 0 8px">Week {{ $current->used_week }}@if ($current->used_at) · picked {{ $current->used_at->timezone(config('app.timezone'))->format('j M Y') }}@endif</p>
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
            <h2>Available rallies</h2>
            <span class="sub">{{ $available->count() }} unused</span>
        </div>
        <div class="card-body" style="padding-top:6px">
            <table class="tbl">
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
                            <td dir="rtl">{{ $rally->hebrew_date }}</td>
                            <td dir="rtl">{{ $rally->hebrew_year }}</td>
                            <td>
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
            <table class="tbl">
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
                            <td dir="rtl">{{ $rally->hebrew_date }}</td>
                            <td dir="rtl">{{ $rally->hebrew_year }}</td>
                            <td>
                                @if ($rally->is_current)
                                    <span class="pill orange">Rally of the Week</span>
                                @endif
                                Week {{ $rally->used_week }}
                                @if ($rally->used_at)
                                    · {{ $rally->used_at->timezone(config('app.timezone'))->format('j M Y') }}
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
@endsection
