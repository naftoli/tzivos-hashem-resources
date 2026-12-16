{{-- From or Until: a secular date and time, or a Hebrew date and a time. Needs $which (starts|ends), $label, $rule (or null). --}}
@php
    $fields = \App\Support\AccessForm::when($rule ?? null, $which);
    $months = \App\Support\HebrewDate::MONTHS;
    $kind = $fields['kind'];
@endphp
<div class="when" data-when="{{ $which }}">
    <span class="when-label">{{ $label }}</span>
    <span class="kind">
        <label><input type="radio" name="{{ $which }}_kind" value="secular" @checked($kind !== 'hebrew')> Secular date</label>
        <label><input type="radio" name="{{ $which }}_kind" value="hebrew" @checked($kind === 'hebrew')> Hebrew date</label>
    </span>
    <span class="secular">
        <input type="datetime-local" name="{{ $which }}_at" value="{{ $fields['secular'] }}">
    </span>
    <span class="hebrew">
        <select name="{{ $which }}_hd" class="hd" aria-label="Hebrew day">
            <option value="">Day</option>
            @for ($d = 1; $d <= 30; $d++)
                <option value="{{ $d }}" @selected((int) $fields['hd'] === $d)>{{ $d }}</option>
            @endfor
        </select>
        <select name="{{ $which }}_hm" class="hm" aria-label="Hebrew month">
            <option value="">Month</option>
            @foreach ($months as $n => $mName)
                <option value="{{ $n }}" @selected((int) $fields['hm'] === $n)>{{ $n === 7 ? 'Adar / Adar II' : $mName }}</option>
            @endforeach
        </select>
        <input type="number" name="{{ $which }}_hy" class="hy" value="{{ $fields['hy'] }}" placeholder="Year (5787)" min="5600" max="6000" aria-label="Hebrew year">
        <span class="heb-out"></span>
    </span>
    <span class="heb-time">
        <input type="time" name="{{ $which }}_time" value="{{ $fields['time'] }}" aria-label="{{ $label }} time">
        <span class="hint">New York time</span>
    </span>
</div>
@once
    @push('scripts')
        <script>
        (function () {
            // Same preview as Upload files: the secular date a Hebrew day, month and year falls on.
            const url = @json(route('admin.uploads.hebrew'));
            document.querySelectorAll('[data-when]').forEach(w => {
                const outH = w.querySelector('.heb-out');
                const conv = () => {
                    const hebrew = w.querySelector('input[value=hebrew]').checked;
                    const d = w.querySelector('.hd').value, m = w.querySelector('.hm').value, y = w.querySelector('.hy').value;
                    if (!hebrew || !d || !m || !y) { outH.textContent = ''; outH.className = 'heb-out'; return; }
                    fetch(url + '?d=' + d + '&m=' + m + '&y=' + y, { headers: { Accept: 'application/json' } }).then(r => r.json()).then(j => {
                        outH.className = 'heb-out' + (j.ok ? '' : ' bad');
                        outH.textContent = j.ok ? '= ' + j.label : j.message;
                    }).catch(() => {});
                };
                w.querySelectorAll('input[type=radio], .hd, .hm, .hy').forEach(el => el.addEventListener('change', conv));
                conv();
            });
        })();
        </script>
    @endpush
@endonce
