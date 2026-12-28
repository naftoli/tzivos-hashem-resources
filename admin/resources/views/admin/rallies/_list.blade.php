{{-- One list of rallies: $rallies, and $weeks (optional) to show the week of each --}}
@once
    @push('head')
        <style>
            table.tbl.rally-list th { text-align: right; }
            table.tbl.rally-list td:not(.primary), table.tbl.rally-list th:not(.rally) { width: 18%; }
            table.tbl.rally-list th.week, table.tbl.rally-list td.week { width: 25%; text-align: left; }
            table.tbl.rally-list td.week b { display: block; font-weight: 600; color: #181c32; }
            @media (max-width: 640px) {
                table.tbl.rally-list, table.tbl.rally-list tbody { display: block; }
                table.tbl.rally-list thead { display: none; }
                table.tbl.rally-list tr.row { display: flex; flex-wrap: wrap; gap: 2px 10px; direction: rtl; padding: 10px 8px; border-bottom: 1px solid var(--line); }
                table.tbl.rally-list tr.row:nth-child(even) { background: #f9fafc; }
                table.tbl.rally-list tr.row td { width: auto; padding: 0; border: 0; background: none; }
                table.tbl.rally-list tr.row td.primary { flex: 0 0 100%; }
                table.tbl.rally-list tr.row td:not(.primary) { color: #7e8299; font-size: 12px; }
                table.tbl.rally-list tr.row td.week { flex: 0 0 100%; direction: ltr; }
            }
        </style>
    @endpush
@endonce
@if (count($rallies))
    <table class="tbl rally-list">
        <thead>
            <tr>
                @if ($weeks ?? false)
                    <th class="week">Week</th>
                @endif
                <th class="rally">Rally</th>
                <th>Date</th>
                <th>Year</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($rallies as $rally)
                <tr class="row">
                    @if ($weeks ?? false)
                        <td class="week"><b>{{ \App\Support\ParshaWeeks::name($rally->week_of) }}</b> <span>{{ \App\Support\ParshaWeeks::dates($rally->week_of) }}</span></td>
                    @endif
                    <td class="primary" dir="rtl">{{ $rally->title }}</td>
                    <td dir="rtl">{{ $rally->hebrew_date }}</td>
                    <td dir="rtl">{{ $rally->hebrew_year }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
@else
    <div class="empty">None yet.</div>
@endif
