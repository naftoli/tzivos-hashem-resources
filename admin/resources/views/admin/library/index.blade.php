@extends('layouts.admin')

@section('title', 'Library | Resources Admin')
@section('page-title', 'Library')

@push('head')
    <style>
        .lib { background: #fff; border: 1px solid var(--line); border-radius: 8px; padding: 14px 16px; margin-bottom: 16px; }
        .lib h3 { margin: 0 0 6px; font-size: 15px; }
        .lib .note { color: #7e8299; font-size: 13px; margin: 0 0 12px; }
        .lib .row { display: flex; gap: 12px; align-items: flex-start; padding: 8px 0; border-top: 1px solid var(--line); }
        .lib .row .who { flex: 1; min-width: 0; }
        .lib .row .who b { display: block; }
        .lib .name-line { display: flex; flex-wrap: wrap; gap: 6px 8px; align-items: baseline; }
        .lib .row .who .name-line b { display: inline; }
        .lib .picked { color: #3f4254; font-size: 13px; font-weight: 600; }
        .lib .row .desc { color: #7e8299; font-size: 13px; }
        .lib .row form { margin: 0; }
        .lib .demo-form { margin-top: 6px; }
        .lib fieldset.demos { border: 0; margin: 0; padding: 0; min-width: 0; }
        .lib fieldset.demos legend { font-size: 12px; color: #7e8299; padding: 0; margin: 0 0 4px; }
        .lib fieldset.demos label { display: inline-flex; align-items: center; gap: 4px; margin: 0 12px 4px 0; font-size: 13px; font-weight: 500; color: #3f4254; }
        .lib .demo-form .btn { height: 32px; margin-top: 2px; }
        .lib .add { display: flex; flex-wrap: wrap; gap: 10px; align-items: end; border-top: 1px solid var(--line); padding-top: 12px; margin-top: 4px; }
        .lib .add label, .lib details label { display: block; font-size: 12px; color: #7e8299; margin-bottom: 4px; }
        .lib .add fieldset.demos, .lib details fieldset.demos { flex: 1 0 100%; }
        .lib .add fieldset.demos label, .lib details fieldset.demos label { display: inline-flex; align-items: center; gap: 4px; margin: 0 12px 4px 0; font-size: 13px; font-weight: 500; color: #3f4254; }
        .lib fieldset.demos.is-off,
        .lib fieldset.demos.is-off legend,
        .lib fieldset.demos.is-off label { color: #b5b5c3; cursor: default; }
        .lib fieldset.demos.is-off input { accent-color: #b5b5c3; }
        .lib .demo-form.is-off .btn,
        .lib .demo-form.is-off .btn:hover,
        .lib .demo-form.is-off .btn:disabled { background: #ebedf3; color: #b5b5c3; cursor: default; }
        .lib input[type=text] { height: 38px; padding: 0 10px; border: 1px solid #e4e6ef; border-radius: 6px; font: inherit; }
        .lib details { margin: 6px 0 2px 28px; }
        .lib details form { display: flex; flex-wrap: wrap; gap: 10px; align-items: end; margin-top: 8px; }
        .lib summary { cursor: pointer; color: #3699ff; font-size: 13px; font-weight: 600; }
        .lib .edit { font-size: 12px; font-weight: 600; margin-right: 8px; }
        @media (max-width: 700px) {
            .lib { padding: 12px; }
            .lib details { margin-left: 0; }
            .lib .row { flex-wrap: wrap; }
            .lib .add > div, .lib details form > div { flex: 1 1 100%; min-width: 0; max-width: 100%; }
            .lib input[type=text] { width: 100%; max-width: 100%; }
        }
    </style>
@endpush

@section('content')
    @if (session('status'))
        <div class="ok">{{ session('status') }}</div>
    @endif
    @if ($errors->any())
        <div class="error">{{ $errors->first() }}</div>
    @endif

    <div class="lib" id="topics">
        <h3>The library</h3>
        <p class="note">These cards are on The library page. Type a name to add one. Remove takes a card off the page. A card that was already there keeps its page. A card you add here comes off the site.</p>
        @if ($topics === null)
            <p class="note">The library page is not in this site yet.</p>
        @else
            @foreach ($topics as $i => $topic)
                <div class="row">
                    <div class="who">
                        <b>{{ $topic['name'] }}</b>
                        @if ($topic['above'] !== '' || $topic['under'] !== '')
                            <span class="desc">{{ $topic['above'] }}@if ($topic['above'] !== '' && $topic['under'] !== '') · @endif{{ $topic['under'] }}</span>
                        @endif
                    </div>
                    <form method="POST" action="{{ route('admin.library.topics.remove') }}" data-ask="{{ $topic['go'] && \App\Support\LibraryTopics::isStaffKey($topic['go']) ? 'Remove “'.$topic['name'].'” from The library?' : 'Remove “'.$topic['name'].'” from The library? The page it opens stays.' }}" onsubmit="return confirm(this.dataset.ask)">
                        @csrf
                        @method('DELETE')
                        <input type="hidden" name="index" value="{{ $i }}">
                        <input type="hidden" name="base" value="{{ $bases['home'] }}">
                        <button type="submit" class="btn light">Remove</button>
                    </form>
                </div>
                @if ($topic['go'] !== '' && isset($bases[$topic['go']]))
                    @include('admin.library._categories', ['nodes' => $categoryTrees[$topic['go']] ?? [], 'bases' => $bases])
                    <details>
                        <summary>Add a category</summary>
                        <form method="POST" action="{{ route('admin.library.categories.add') }}">
                            @csrf
                            <input type="hidden" name="parent" value="{{ $topic['go'] }}">
                            <input type="hidden" name="base" value="{{ $bases[$topic['go']] }}">
                            <div><label>Name</label><input type="text" name="name" maxlength="120" required></div>
                            <div><label>Line under the name</label><input type="text" name="description" maxlength="200" placeholder="Optional" size="28"></div>
                            <button type="submit" class="btn">Add category</button>
                        </form>
                    </details>
                @endif
            @endforeach
            <form class="add" method="POST" action="{{ route('admin.library.topics.add') }}">
                @csrf
                <input type="hidden" name="base" value="{{ $bases['home'] }}">
                <div><label for="topicName">Name</label><input type="text" id="topicName" name="name" maxlength="120" required value="{{ old('name') }}"></div>
                <div><label for="topicAbove">Line above</label><input type="text" id="topicAbove" name="above" maxlength="120" value="{{ old('above') }}" placeholder="Optional"></div>
                <div><label for="topicUnder">Line under</label><input type="text" id="topicUnder" name="under" maxlength="200" value="{{ old('under') }}" placeholder="Optional"></div>
                <button type="submit" class="btn">Add topic</button>
            </form>
        @endif
    </div>

    <div class="lib" id="campaigns">
        <h3>Campaigns</h3>
        <p class="note">Add a campaign on the Campaign page, or a sub-campaign under any campaign. You can add another under that, and keep going. Remove takes it off the page. One that was already there keeps its page. One you add here comes off the site, and so does anything added under it.</p>
        @if (! $hasCampaign)
            <p class="note">The Campaign page is not in this site yet.</p>
        @else
            @include('admin.library._nodes', ['nodes' => $nodes, 'bases' => $bases])
            <form class="add" method="POST" action="{{ route('admin.library.campaigns.add') }}">
                @csrf
                <input type="hidden" name="base" value="{{ $bases['campaign'] }}">
                <input type="hidden" name="parent" value="campaign">
                <div><label for="campaignName">Name</label><input type="text" id="campaignName" name="name" maxlength="120" required value="{{ old('name') }}"></div>
                <div><label for="campaignDesc">Line under the name</label><input type="text" id="campaignDesc" name="description" maxlength="200" value="{{ old('description') }}" placeholder="Optional" size="36"></div>
                @include('admin.library._demographic_choice', ['selected' => (! old('go') && old('parent') === 'campaign') ? (array) old('demographics', []) : []])
                <button type="submit" class="btn">Add campaign</button>
            </form>
        @endif
    </div>

    <div class="lib" id="sichos">
        <h3>Sichos</h3>
        <p class="note">These are items under Hiskashrus · Sichos. Add one for a parsha, or any other sicha. Each one has a title, an optional line under it, and its own files. Remove takes it off the Sichos page.</p>
        @if ($sichos === null)
            <p class="note">The Sichos page is not in this site yet.</p>
        @else
            @foreach ($sichos as $entry)
                <div class="row">
                    <div class="who">
                        <b>{{ $entry['name'] }}</b>
                        @if ($entry['desc'] !== '')<span class="desc">{{ $entry['desc'] }}</span>@endif
                    </div>
                    @if ($entry['files'])<a class="edit" href="{{ $entry['files'] }}">Files</a>@endif
                    @if ($entry['edit'])<a class="edit" href="{{ $entry['edit'] }}">Edit</a>@endif
                    <form method="POST" action="{{ route('admin.library.sichos.remove') }}" data-ask="Remove “{{ $entry['name'] }}” from Sichos?" onsubmit="return confirm(this.dataset.ask)">
                        @csrf
                        @method('DELETE')
                        <input type="hidden" name="index" value="{{ $entry['index'] }}">
                        <input type="hidden" name="base" value="{{ $bases['hkT4'] ?? '' }}">
                        <button type="submit" class="btn light">Remove</button>
                    </form>
                </div>
            @endforeach
            <form class="add" method="POST" action="{{ route('admin.library.sichos.add') }}">
                @csrf
                <input type="hidden" name="base" value="{{ $bases['hkT4'] ?? '' }}">
                <div><label for="sichaName">Title</label><input type="text" id="sichaName" name="name" maxlength="120" required value="{{ old('name') }}"></div>
                <div><label for="sichaDesc">Line under the title</label><input type="text" id="sichaDesc" name="description" maxlength="200" value="{{ old('description') }}" placeholder="Optional" size="36"></div>
                <button type="submit" class="btn">Add sicha</button>
            </form>
        @endif
    </div>
@endsection
