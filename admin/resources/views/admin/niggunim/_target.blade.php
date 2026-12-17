<input type="hidden" name="year" value="{{ $selected }}">
<input type="hidden" name="block" value="{{ $niggun['key'] }}">
@if ($file['kind'] === 'upload')
    <input type="hidden" name="upload" value="{{ $file['upload_id'] }}">
@else
    <input type="hidden" name="ref" value="{{ $file['ref'] }}">
@endif
