{{-- One list of rallies: $rallies --}}
@once
    @push('head')
        <style>
            table.tbl.rally-list th { text-align: right; }
            table.tbl.rally-list td:not(:first-child), table.tbl.rally-list th:not(:first-child) { width: 18%; }
            @media (max-width: 640px) {
                table.tbl.rally-list, table.tbl.rally-list tbody { display: block; }
                table.tbl.rally-list thead { display: none; }
                table.tbl.rally-list tr.row { display: flex; flex-wrap: wrap; gap: 2px 10px; direction: rtl; padding: 10px 8px; border-bottom: 1px solid var(--line); }
                table.tbl.rally-list tr.row:nth-child(even) { background: #f9fafc; }
                table.tbl.rally-list tr.row td { width: auto; padding: 0; border: 0; background: none; }
                table.tbl.rally-list tr.row td.primary { flex: 0 0 100%; }
                table.tbl.rally-list tr.row td:not(.primary) { color: #7e8299; font-size: 12px; }
            }
        </style>
    @endpush
@endonce
@if (count($rallies))
    <table class="tbl rally-list">
        <thead>
            <tr>
                <th>Rally</th>
                <th>Date</th>
                <th>Year</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($rallies as $rally)
                <tr class="row">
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
