<fieldset class="sicha" style="border:1px solid var(--line);border-radius:8px;padding:14px 16px;margin:0 0 16px">
    <div class="field">
        <label>Title</label>
        <input type="text" name="sichos[{{ $i }}][title]" dir="rtl" value="{{ $sicha['title'] ?? '' }}" maxlength="500" style="width:100%">
    </div>
    <div class="field">
        <label>Pages</label>
        <input type="number" name="sichos[{{ $i }}][pages]" min="0" max="999" value="{{ $sicha['pages'] ?? '' }}" style="width:120px">
    </div>
    <div data-links>
        @foreach (($sicha['links'] ?? []) as $j => $link)
            <div data-link style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:8px">
                <input type="text" name="sichos[{{ $i }}][links][{{ $j }}][label]" value="{{ $link['label'] ?? '' }}" placeholder="Name" maxlength="200" style="width:180px" dir="auto">
                <input type="url" name="sichos[{{ $i }}][links][{{ $j }}][href]" value="{{ $link['href'] ?? '' }}" placeholder="https://" maxlength="2000" style="flex:1;min-width:240px">
            </div>
        @endforeach
        <div data-link style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:8px">
            <input type="text" name="sichos[{{ $i }}][links][{{ count($sicha['links'] ?? []) }}][label]" placeholder="Name" maxlength="200" style="width:180px" dir="auto">
            <input type="url" name="sichos[{{ $i }}][links][{{ count($sicha['links'] ?? []) }}][href]" placeholder="https://" maxlength="2000" style="flex:1;min-width:240px">
        </div>
    </div>
    <button type="button" class="btn light" data-add-link data-sicha="{{ $i }}">Add a link</button>
</fieldset>
