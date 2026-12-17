{{-- Who can see / who can download / when. Needs $rule (or null), $levels, $download (bool). Inside a <form>. --}}
<div class="acc">
    <div class="acc-grid">
        <div class="acc-group">
            <span class="acc-l">Who can see</span>
            <div class="acc-opts">
                @include('admin.files._levels', ['name' => 'roles[]', 'picked' => (! $rule || $rule->roles === null) ? null : $rule->roles])
            </div>
        </div>
        @if ($download)
            <div class="acc-group">
                <span class="acc-l">Who can download</span>
                <div class="acc-opts">
                    @include('admin.files._levels', ['name' => 'download_roles[]', 'picked' => (! $rule || $rule->download_roles === null) ? null : $rule->download_roles])
                </div>
            </div>
        @endif
        <div class="acc-group">
            <span class="acc-l">When</span>
            <div class="acc-when">
                @include('admin.files._when', ['which' => 'starts', 'label' => 'From', 'rule' => $rule])
                @include('admin.files._when', ['which' => 'ends', 'label' => 'Until', 'rule' => $rule])
            </div>
        </div>
    </div>
    <div class="acc-foot"><button class="btn acc-save" type="submit">Save</button></div>
</div>
