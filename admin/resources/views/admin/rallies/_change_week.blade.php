{{-- Change week and Remove, for a $rally that has a week --}}
<button type="button" class="act text" data-plan="{{ $rally->id }}" data-action="{{ route('admin.rallies.schedule', $rally) }}" data-title="{{ $rally->title }}" data-week="{{ $rally->week_of }}">Change week</button>
<form method="POST" action="{{ route($rally->upcoming() ? 'admin.rallies.unschedule' : 'admin.rallies.restore', $rally) }}" style="display:inline" onsubmit="return confirm('Remove this rally from its week? It goes back to Available rallies.')">
    @csrf
    @if ($rally->upcoming())
        @method('DELETE')
    @endif
    <button type="submit" class="act text">Remove</button>
</form>
