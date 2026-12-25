{{-- Each level that can see an uploaded file, and when. Needs $upload. Green = can see it now. Orange = not yet, or no longer. --}}
@foreach (\App\Models\User::ROLES as $role => $label)
    @php $p = $upload->permissions->firstWhere('role', $role); @endphp
    @if ($p)
        <div style="margin:2px 0"><span class="pill {{ $p->isOpen() ? '' : 'orange' }}">{{ $label }}</span> <span style="font-size:11.5px">{{ $p->summary() }}</span></div>
    @endif
@endforeach
