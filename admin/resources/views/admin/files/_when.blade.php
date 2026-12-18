{{-- From or Until: a secular date and time, or a Hebrew date and a time.
     Needs $which (starts|ends, or start|end) and $label.
     Files pass $role and $namePrefix ("windows[hq_staff]"). Uploads pass $names and $secularType "date".
     $fields may be passed in; otherwise they are read from $rule for $role. --}}
@php
    $namePrefix = $namePrefix ?? '';
    $secularType = $secularType ?? 'datetime-local';
    $timeAlways = $timeAlways ?? false;
    $names = $names ?? null;
    $fname = function (string $key) use ($names, $namePrefix, $which) {
        if (is_array($names) && isset($names[$key])) {
            return $names[$key];
        }
        $suffix = $which.'_'.$key;

        return $namePrefix === '' ? $suffix : $namePrefix.'['.$suffix.']';
    };
    if (! isset($fields)) {
        $fields = ($role ?? '') !== ''
            ? \App\Support\AccessForm::roleWhen($rule ?? null, $role, $which)
            : \App\Support\AccessForm::when($rule ?? null, $which === 'start' ? 'starts' : ($which === 'end' ? 'ends' : $which));
    }
    $months = \App\Support\HebrewDate::MONTHS;
    $kind = $fields['kind'] ?? 'secular';
    $secularValue = $secularType === 'date' ? ($fields['date'] ?? '') : ($fields['secular'] ?? '');
@endphp
<div class="when" data-when="{{ $which }}">
    <span class="when-label">{{ $label }}</span>
    <span class="kind">
        <label><input type="radio" name="{{ $fname('kind') }}" value="secular" @checked($kind !== 'hebrew')> Regular date</label>
        <label><input type="radio" name="{{ $fname('kind') }}" value="hebrew" @checked($kind === 'hebrew')> Hebrew date</label>
    </span>
    <span class="secular">
        <input type="{{ $secularType }}" name="{{ $fname('at') }}" value="{{ $secularValue }}">
    </span>
    <span class="hebrew">
        <select name="{{ $fname('hd') }}" class="hd" aria-label="Hebrew day">
            <option value="">Day</option>
            @for ($d = 1; $d <= 30; $d++)
                <option value="{{ $d }}" @selected((int) ($fields['hd'] ?? 0) === $d)>{{ $d }}</option>
            @endfor
        </select>
        <select name="{{ $fname('hm') }}" class="hm" aria-label="Hebrew month">
            <option value="">Month</option>
            @foreach ($months as $n => $mName)
                <option value="{{ $n }}" @selected((int) ($fields['hm'] ?? 0) === $n)>{{ $n === 7 ? 'Adar / Adar II' : $mName }}</option>
            @endforeach
        </select>
        <input type="number" name="{{ $fname('hy') }}" class="hy" value="{{ $fields['hy'] ?? '' }}" placeholder="Year (5787)" min="5600" max="6000" aria-label="Hebrew year">
        <span class="heb-out"></span>
    </span>
    <span class="heb-time @if ($timeAlways) always @endif">
        <input type="time" name="{{ $fname('time') }}" value="{{ $fields['time'] ?? '' }}" aria-label="{{ $label }} time">
        <span class="hint">New York time</span>
    </span>
</div>
@once
    @push('scripts')
        <script>
        (function () {
            const url = @json(route('admin.uploads.hebrew'));
            function copyWhen(src, dest) {
                ['secular', 'hebrew'].forEach(kind => {
                    const from = src.querySelector('input[value="' + kind + '"]');
                    const to = dest.querySelector('input[value="' + kind + '"]');
                    if (from && to) to.checked = from.checked;
                });
                ['input[type="datetime-local"]', 'input[type="date"]', 'input[type="time"]', 'select.hd', 'select.hm', 'input.hy'].forEach(sel => {
                    const a = src.querySelector(sel), b = dest.querySelector(sel);
                    if (a && b) b.value = a.value;
                });
                dest.querySelectorAll('input, select').forEach(el => el.dispatchEvent(new Event('change', { bubbles: true })));
            }
            document.querySelectorAll('[data-when]').forEach(w => {
                const outH = w.querySelector('.heb-out');
                if (!outH) return;
                const conv = () => {
                    const hebrew = w.querySelector('input[value="hebrew"]');
                    const d = w.querySelector('.hd').value, m = w.querySelector('.hm').value, y = w.querySelector('.hy').value;
                    if (!hebrew || !hebrew.checked || !d || !m || !y) { outH.textContent = ''; outH.className = 'heb-out'; return; }
                    fetch(url + '?d=' + d + '&m=' + m + '&y=' + y, { headers: { Accept: 'application/json' } }).then(r => r.json()).then(j => {
                        outH.className = 'heb-out' + (j.ok ? '' : ' bad');
                        outH.textContent = j.ok ? '= ' + j.label : j.message;
                    }).catch(() => {});
                };
                w.querySelectorAll('input[type=radio], .hd, .hm, .hy').forEach(el => el.addEventListener('change', conv));
                conv();
            });
            document.querySelectorAll('[data-sched]').forEach(sched => {
                const root = sched.closest('form') || sched.parentElement;
                const btn = root.querySelector('[data-apply]');
                const source = root.querySelector('[data-apply-source]');
                if (!btn || !source || btn.dataset.bound) return;
                btn.dataset.bound = '1';
                btn.addEventListener('click', () => {
                    sched.querySelectorAll('[data-role-row]').forEach(row => {
                        source.querySelectorAll('[data-when]').forEach(src => {
                            const dest = row.querySelector('[data-when="' + src.getAttribute('data-when') + '"]');
                            if (dest) copyWhen(src, dest);
                        });
                    });
                });
            });
        })();
        </script>
    @endpush
@endonce
