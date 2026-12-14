{{-- Choose weeks of a feature: who can see and when, for the ticked weeks (or for one week). Same setting as "Features in this Hachayol" (one feature in one week).
     Needs $levels, $back. --}}
<div class="wk-bulk" data-bulk="{{ $feature }}">
    <div class="wk-bulk-head">
        <span class="sw-panel-title">Who can see and when · ticked weeks</span>
        <span class="wk-count" data-bulk-count>No weeks ticked</span>
        <label class="chip wk-all"><input type="checkbox" data-bulk-all> All weeks</label>
    </div>
    <form method="POST" action="{{ route('admin.files.update') }}" class="acc" data-bulk-form>
        @csrf
        @method('PUT')
        <input type="hidden" name="scope" value="part">
        <input type="hidden" name="back" value="{{ $back }}">
        <span data-bulk-keys></span>
        <div class="acc-grid">
            <div class="acc-group">
                <span class="acc-l">Who can see</span>
                <div class="acc-opts">
                    <label class="chip"><input type="checkbox" checked disabled> HQ admin</label>
                    @foreach ($levels as $role => $label)
                        <label class="chip"><input type="checkbox" name="roles[]" value="{{ $role }}" checked> {{ $label }}</label>
                    @endforeach
                </div>
            </div>
            <div class="acc-group">
                <span class="acc-l">When</span>
                <div class="acc-when">
                    <label class="date"><span>From</span> <input type="datetime-local" name="starts_at" value=""></label>
                    <label class="date"><span>Until</span> <input type="datetime-local" name="ends_at" value=""></label>
                </div>
            </div>
        </div>
        <div class="acc-foot"><button class="btn acc-save" type="submit" disabled>Save for ticked weeks</button></div>
    </form>
</div>
