{{-- Choose weeks of a feature: who can see and when, for the selected weeks (or for one week). Same setting as "Features in this Hachayol" (one feature in one week).
     Needs $levels, $back. --}}
<div class="wk-bulk" data-bulk="{{ $feature }}">
    <div class="wk-bulk-head">
        <span class="sw-panel-title">Who can see, and when</span>
        <span class="wk-count" data-bulk-count>No weeks selected</span>
        <label class="wk-all"><input type="checkbox" data-bulk-all aria-label="All weeks"> All weeks</label>
    </div>
    <form method="POST" action="{{ route('admin.files.update') }}" class="acc" data-bulk-form>
        @csrf
        @method('PUT')
        <input type="hidden" name="scope" value="part">
        <input type="hidden" name="back" value="{{ $back }}">
        <span data-bulk-keys></span>
        @include('admin.files._access', ['rule' => null, 'levels' => $levels, 'download' => false, 'saveLabel' => 'Apply to selected weeks'])
    </form>
</div>
