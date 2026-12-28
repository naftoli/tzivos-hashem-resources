{{-- Rallies that have a week, one row each: $rallies, $empty (words when there are none) --}}
<table class="tbl rally-admin">
    <thead>
        <tr>
            <th>Week</th>
            <th>Rally</th>
            <th>Date</th>
            <th>Year</th>
            <th></th>
        </tr>
    </thead>
    <tbody>
        @forelse ($rallies as $rally)
            <tr class="row">
                <td class="week wide">
                    @if ($rally->week_of)
                        <b>{{ \App\Support\ParshaWeeks::name($rally->week_of) }}</b>
                        <span>{{ \App\Support\ParshaWeeks::dates($rally->week_of) }}</span>
                    @else
                        <span>No week set</span>
                    @endif
                    @if ($rally->is_current)
                        <span class="pill orange">Rally of the Week</span>
                    @endif
                </td>
                <td class="primary" dir="rtl">{{ $rally->title }}</td>
                <td class="date" dir="rtl">{{ $rally->hebrew_date }}</td>
                <td class="date" dir="rtl">{{ $rally->hebrew_year }}</td>
                <td class="acts">@include('admin.rallies._change_week')</td>
            </tr>
        @empty
            <tr><td class="empty" colspan="5">{{ $empty }}</td></tr>
        @endforelse
    </tbody>
</table>
