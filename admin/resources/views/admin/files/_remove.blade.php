{{-- Remove (or Restore) one box from the site. Needs $action, $restore, $removed, $name, and $fields (hidden inputs).
     For a feature, pass $closable = true: Close (hide it, keep its files) / Reopen, and Delete files (only its files, the feature stays). --}}
@php $closable = $closable ?? false; @endphp
<form method="POST" action="{{ $removed ? $restore : $action }}" class="fx-rm-form"
      @unless ($removed) data-confirm="{{ $closable ? 'Close '.$name.'? It is hidden on the site for everyone until you reopen it. Its files are kept.' : 'Remove '.$name.' from the site? It will be gone for everyone until you restore it.' }}" @endunless>
    @csrf
    @foreach ($fields as $n => $v)
        <input type="hidden" name="{{ $n }}" value="{{ $v }}">
    @endforeach
    @if ($removed)
        <button type="submit" class="fx-rm restore">{{ $closable ? 'Reopen' : 'Restore' }}</button>
    @else
        <button type="submit" class="fx-rm"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 7h16M10 11v6M14 11v6M6 7l1 12a2 2 0 0 0 2 2h6a2 2 0 0 0 2-2l1-12M9 7V4h6v3"/></svg>{{ $closable ? 'Close' : 'Remove' }}</button>
    @endif
</form>
@if ($closable)
    <form method="POST" action="{{ route('admin.files.delete-files') }}" class="fx-rm-form"
          data-confirm="Delete only the files of {{ $name }}? The feature stays on the site. Uploaded files can be restored from Deleted on Upload files.">
        @csrf
        @foreach ($fields as $n => $v)
            <input type="hidden" name="{{ $n }}" value="{{ $v }}">
        @endforeach
        <button type="submit" class="fx-rm">Delete files</button>
    </form>
@endif
