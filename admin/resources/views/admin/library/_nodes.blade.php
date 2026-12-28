@foreach ($nodes as $n)
    <div class="row" style="margin-left: {{ $n['depth'] * 28 }}px">
        <div class="who">
            <div class="name-line"><b>{{ $n['name'] }}</b>@if ($n['demographics'] !== [])<span class="picked">{{ implode(' · ', $n['demographics']) }}</span>@endif</div>
            @if ($n['desc'] !== '')<span class="desc">{{ $n['desc'] }}</span>@endif
            @if ($n['go'] !== '' && ! str_contains($n['go'], '?'))
                <form class="demo-form{{ \App\Models\CampaignDemographic::editable() ? '' : ' is-off' }}" method="POST" action="{{ route('admin.library.campaigns.demographics') }}">
                    @csrf
                    @method('PUT')
                    <input type="hidden" name="parent" value="{{ $n['parent'] }}">
                    <input type="hidden" name="go" value="{{ $n['go'] }}">
                    @include('admin.library._demographic_choice', ['selected' => $n['demographics']])
                    <button type="submit" class="btn light" @disabled(! \App\Models\CampaignDemographic::editable())>Save</button>
                </form>
            @endif
        </div>
        @if (! empty($n['pdfs']))<a class="edit" href="{{ $n['pdfs'] }}">Files</a>@endif
        @if ($n['edit'])<a class="edit" href="{{ $n['edit'] }}">Edit</a>@endif
        <form method="POST" action="{{ route('admin.library.campaigns.remove') }}" data-ask="{{ $n['staff'] ? 'Remove “'.$n['name'].'” and the sub-campaigns added under it?' : 'Remove “'.$n['name'].'” from this list? The page it opens stays.' }}" onsubmit="return confirm(this.dataset.ask)">
            @csrf
            @method('DELETE')
            <input type="hidden" name="parent" value="{{ $n['parent'] }}">
            <input type="hidden" name="index" value="{{ $n['index'] }}">
            <input type="hidden" name="base" value="{{ $bases[$n['parent']] ?? '' }}">
            <button type="submit" class="btn light">Remove</button>
        </form>
    </div>
    @if ($n['has_block'])
        <details style="margin-left: {{ $n['depth'] * 28 }}px">
            <summary>Add a sub-campaign</summary>
            <form method="POST" action="{{ route('admin.library.campaigns.add') }}">
                @csrf
                <input type="hidden" name="parent" value="{{ $n['go'] }}">
                <input type="hidden" name="base" value="{{ $bases[$n['go']] ?? '' }}">
                <div><label>Name</label><input type="text" name="name" maxlength="120" required></div>
                <div><label>Line under the name</label><input type="text" name="description" maxlength="200" placeholder="Optional" size="28"></div>
                @include('admin.library._demographic_choice', ['selected' => (! old('go') && old('parent') === $n['go']) ? (array) old('demographics', []) : []])
                <button type="submit" class="btn">Add sub-campaign</button>
            </form>
        </details>
    @endif
    @if ($n['children'])
        @include('admin.library._nodes', ['nodes' => $n['children'], 'bases' => $bases])
    @endif
@endforeach
