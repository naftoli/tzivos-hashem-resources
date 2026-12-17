@foreach ($nodes as $n)
    <div class="row" style="margin-left: {{ ($n['depth'] + 1) * 28 }}px">
        <div class="who">
            <b>{{ $n['name'] }}</b>
            @if ($n['desc'] !== '')<span class="desc">{{ $n['desc'] }}</span>@endif
        </div>
        @if ($n['files'])<a class="edit" href="{{ $n['files'] }}">Files</a>@endif
        @if ($n['edit'])<a class="edit" href="{{ $n['edit'] }}">Edit</a>@endif
        <form method="POST" action="{{ route('admin.library.categories.remove') }}" data-ask="Remove “{{ $n['name'] }}” and the subcategories added under it?" onsubmit="return confirm(this.dataset.ask)">
            @csrf
            @method('DELETE')
            <input type="hidden" name="parent" value="{{ $n['parent'] }}">
            <input type="hidden" name="index" value="{{ $n['index'] }}">
            <input type="hidden" name="base" value="{{ $bases[$n['parent']] ?? '' }}">
            <button type="submit" class="btn light">Remove</button>
        </form>
    </div>
    @if ($n['has_block'])
        <details style="margin-left: {{ ($n['depth'] + 1) * 28 }}px">
            <summary>Add a subcategory</summary>
            <form method="POST" action="{{ route('admin.library.categories.add') }}">
                @csrf
                <input type="hidden" name="parent" value="{{ $n['go'] }}">
                <input type="hidden" name="base" value="{{ $bases[$n['go']] ?? '' }}">
                <div><label>Name</label><input type="text" name="name" maxlength="120" required></div>
                <div><label>Line under the name</label><input type="text" name="description" maxlength="200" placeholder="Optional" size="28"></div>
                <button type="submit" class="btn">Add subcategory</button>
            </form>
        </details>
    @endif
    @if ($n['children'])
        @include('admin.library._categories', ['nodes' => $n['children'], 'bases' => $bases])
    @endif
@endforeach
