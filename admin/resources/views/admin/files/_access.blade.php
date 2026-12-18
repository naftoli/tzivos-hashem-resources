{{-- Who can see / who can download / when. Needs $rule (or null), $levels, $download (bool). Inside a <form>.
     Each role has its own From and Until. HQ admin stays checked. --}}
@php
    $roles = \App\Models\User::ROLES;
    $blank = \App\Support\DateWindow::fields(null, 'secular');
@endphp
<div class="acc">
    <div class="sched" data-sched>
        <div class="sched-tools">
            <span class="acc-l">Who can see, and when</span>
            <button type="button" class="sched-apply" data-apply>Apply to all roles</button>
        </div>
        <div class="sched-source" data-apply-source>
            <span class="sched-check"></span>
            <span class="sched-role">Same dates</span>
            @include('admin.files._when', ['which' => 'starts', 'label' => 'From', 'namePrefix' => 'apply', 'role' => '', 'rule' => null, 'fields' => $blank])
            @include('admin.files._when', ['which' => 'ends', 'label' => 'Until', 'namePrefix' => 'apply', 'role' => '', 'rule' => null, 'fields' => $blank])
        </div>
        <div class="sched-head" aria-hidden="true"><span></span><span>Role</span><span>From</span><span>Until</span></div>
        @foreach ($roles as $role => $label)
            @php
                $on = $role === 'hq_admin' || ! $rule || $rule->roles === null || in_array($role, $rule->roles ?? [], true);
            @endphp
            <div class="sched-row" data-role-row="{{ $role }}">
                <label class="sched-check">
                    @if ($role === 'hq_admin')
                        <input type="checkbox" checked disabled aria-label="{{ $label }}">
                        <input type="hidden" name="windows[{{ $role }}][on]" value="1">
                    @else
                        <input type="checkbox" name="windows[{{ $role }}][on]" value="1" @checked($on) aria-label="{{ $label }}">
                    @endif
                </label>
                <span class="sched-role">{{ $label }}@if ($role === 'hq_admin')<span class="sched-note">Always included</span>@endif</span>
                @include('admin.files._when', ['which' => 'starts', 'label' => 'From', 'role' => $role, 'rule' => $rule, 'namePrefix' => 'windows['.$role.']'])
                @include('admin.files._when', ['which' => 'ends', 'label' => 'Until', 'role' => $role, 'rule' => $rule, 'namePrefix' => 'windows['.$role.']'])
            </div>
        @endforeach
    </div>
    <p class="sched-hint">A checked role with no dates can see this at any time. Set From, Until, or both when that role should see it only inside those dates. Apply to all roles copies the dates above onto every role.</p>
    @if ($download)
        <div class="acc-group">
            <span class="acc-l">Who can download</span>
            <div class="acc-opts">
                @include('admin.files._levels', ['name' => 'download_roles[]', 'picked' => (! $rule || $rule->download_roles === null) ? null : $rule->download_roles])
            </div>
        </div>
    @endif
    <div class="acc-foot"><button class="btn acc-save" type="submit">{{ $saveLabel ?? 'Save' }}</button></div>
</div>
