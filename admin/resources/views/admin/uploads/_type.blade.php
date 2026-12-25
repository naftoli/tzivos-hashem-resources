{{-- File type. Needs $upload (null for a new file). Set $useOld to false when the last form sent was another one on the page. --}}
@php
    $typeId = $typeId ?? 'file_type';
    $curType = ($useOld ?? true) ? old('file_type', $upload->file_type ?? '') : ($upload->file_type ?? '');
@endphp
<div class="field">
    <label for="{{ $typeId }}">File type</label>
    <select id="{{ $typeId }}" name="file_type" style="width:320px;max-width:100%" @if (! $upload || $upload->file_type !== null) required @endif>
        @if (! $upload)
            <option value="" disabled @selected($curType === '')>Choose a type…</option>
        @elseif ($upload->file_type === null)
            <option value="" @selected($curType === '')>Not set</option>
        @endif
        @foreach (\App\Models\Upload::TYPES as $t => $tLabel)
            <option value="{{ $t }}" @selected($curType === $t)>{{ $tLabel }}</option>
        @endforeach
    </select>
</div>
