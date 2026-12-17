{{-- HQ admin is always ticked. $name is roles[] or download_roles[]. $picked null means every level. --}}
<label class="chip"><input type="checkbox" checked disabled> HQ admin</label>
@foreach ($levels as $role => $label)
    <label class="chip"><input type="checkbox" name="{{ $name }}" value="{{ $role }}" @checked($picked === null || in_array($role, $picked, true))> {{ $label }}</label>
@endforeach
