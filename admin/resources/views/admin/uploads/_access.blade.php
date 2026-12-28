{{-- Who can see an uploaded file, and when, for each role. Needs $perms (UploadController::formDefaults).
     Set $useOld to false when the last form sent was another one on the page. --}}
@php
    $roleNames = \App\Models\User::ROLES;
    $old = ($useOld ?? true) ? old('perm') : null;
    $val = function ($role, ...$path) use ($perms, $old) {
        $v = $old !== null ? ($old[$role] ?? []) : $perms[$role];
        foreach ($path as $p) { $v = is_array($v) ? ($v[$p] ?? null) : null; }
        return $v;
    };
    $isOn = fn ($role) => $role === 'hq_admin' || ($old !== null ? ! empty($old[$role]['on']) : $perms[$role]['on']);
@endphp

<div class="field">
    <label>Who can see it</label>
    <div class="acc">
        <div class="sched" data-sched>
            <div class="sched-tools">
                <span class="acc-l">Each role</span>
                <button type="button" class="sched-apply" data-apply>Apply to all roles</button>
            </div>
            @php $blank = \App\Support\DateWindow::fields(null, 'secular'); @endphp
            <div class="sched-source" data-apply-source>
                <span class="sched-check"></span>
                <span class="sched-role">Same dates</span>
                @foreach (['start' => 'From', 'end' => 'Until'] as $which => $wLabel)
                    @include('admin.files._when', [
                        'which' => $which,
                        'label' => $wLabel,
                        'fields' => $blank,
                        'secularType' => 'date',
                        'timeAlways' => true,
                        'names' => [
                            'kind' => 'apply['.$which.'][kind]',
                            'at' => 'apply['.$which.'][date]',
                            'hd' => 'apply['.$which.'][hd]',
                            'hm' => 'apply['.$which.'][hm]',
                            'hy' => 'apply['.$which.'][hy]',
                            'time' => 'apply['.$which.'][time]',
                        ],
                    ])
                @endforeach
            </div>
            @foreach ($roleNames as $role => $label)
                <div class="perm sched-row @if ($isOn($role)) on @endif" data-role="{{ $role }}" data-role-row>
                    <label class="sched-check">
                        <input type="checkbox" name="perm[{{ $role }}][on]" value="1" @checked($isOn($role)) @disabled($role === 'hq_admin') aria-label="{{ $label }}">
                        @if ($role === 'hq_admin')<input type="hidden" name="perm[{{ $role }}][on]" value="1">@endif
                    </label>
                    <span class="sched-role">{{ $label }}@if ($role === 'hq_admin')<span class="sched-note">Leave the dates empty to see it at any time</span>@endif</span>
                    <div class="perm-when">
                        @foreach (['start' => 'From', 'end' => 'Until'] as $which => $wLabel)
                            @include('admin.files._when', [
                                'which' => $which,
                                'label' => $wLabel,
                                'secularType' => 'date',
                                'timeAlways' => true,
                                'fields' => [
                                    'kind' => $val($role, $which, 'kind') ?: 'secular',
                                    'date' => $val($role, $which, 'date') ?? '',
                                    'secular' => '',
                                    'time' => $val($role, $which, 'time') ?? '',
                                    'hd' => $val($role, $which, 'hd'),
                                    'hm' => $val($role, $which, 'hm'),
                                    'hy' => $val($role, $which, 'hy'),
                                ],
                                'names' => [
                                    'kind' => 'perm['.$role.']['.$which.'][kind]',
                                    'at' => 'perm['.$role.']['.$which.'][date]',
                                    'hd' => 'perm['.$role.']['.$which.'][hd]',
                                    'hm' => 'perm['.$role.']['.$which.'][hm]',
                                    'hy' => 'perm['.$role.']['.$which.'][hy]',
                                    'time' => 'perm['.$role.']['.$which.'][time]',
                                ],
                            ])
                        @endforeach
                    </div>
                </div>
            @endforeach
        </div>
        <div class="hint">Roles that aren't checked can't see the file. A checked role with no dates can see it at any time. Each role can have its own From and Until.</div>
    </div>
</div>

@once
@push('head')
<style>
    .hint { color: #b5b5c3; font-size: 12px; margin-top: 6px; }
    @include('admin.files._access_css')
    .perm-when { display: contents; }
    .perm:not(.on) .perm-when { display: none; }
    .sched-row.perm { border-top: 1px solid #f3f4f7; }
</style>
@endpush

@push('scripts')
<script>
(function () {
    // --- who can see it: hide a role's dates until it is checked ---
    document.querySelectorAll('.perm').forEach(row => {
        const box = row.querySelector('input[type=checkbox]');
        if (!box || box.disabled) return;
        const show = () => row.classList.toggle('on', box.checked);
        box.addEventListener('change', show);
        show();
    });
})();
</script>
@endpush
@endonce
