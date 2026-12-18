@extends('layouts.admin')

@section('title', ($rally->exists ? $rally->week_label : 'Add a rally').' | Resources Admin')
@section('page-title', $rally->exists ? $rally->week_label : 'Add a rally')

@section('content')
    @if ($errors->any())
        <div class="error">
            @foreach ($errors->all() as $error)
                <div>{{ $error }}</div>
            @endforeach
        </div>
    @endif

    <form method="POST" action="{{ $rally->exists ? route('admin.rallies.update', $rally) : route('admin.rallies.store') }}">
        @csrf
        @if ($rally->exists)
            @method('PUT')
        @endif

        <div class="card">
            <div class="card-head"><h2>{{ $rally->exists ? $rally->week_label : 'Add a rally' }}</h2></div>
            <div class="card-body">
                <div class="field">
                    <label for="week_label">Week</label>
                    <input id="week_label" type="text" name="week_label" value="{{ old('week_label', $rally->week_label) }}" required maxlength="120" style="width:min(100%, 420px)">
                </div>
                <div class="field">
                    <label for="parsha">Parsha</label>
                    <input id="parsha" type="text" name="parsha" dir="rtl" value="{{ old('parsha', $rally->parsha) }}" maxlength="200" style="width:min(100%, 420px)">
                </div>
                <div class="field">
                    <label for="hebrew_date">Hebrew date</label>
                    <input id="hebrew_date" type="text" name="hebrew_date" dir="rtl" value="{{ old('hebrew_date', $rally->hebrew_date) }}" maxlength="200" style="width:min(100%, 420px)">
                </div>
                <div class="field">
                    <label for="position">Order</label>
                    <input id="position" type="number" name="position" min="1" max="9999" value="{{ old('position', $rally->position) }}" style="width:120px">
                </div>
            </div>
        </div>

        <div class="card">
            <div class="card-head">
                <h2>Sichos</h2>
                <div class="right"><button type="button" class="btn light" id="add-sicha">Add a sicha</button></div>
            </div>
            <div class="card-body" id="sichos">
                @foreach ($sichos as $i => $sicha)
                    @include('admin.rallies._sicha', ['i' => $i, 'sicha' => $sicha])
                @endforeach
            </div>
        </div>

        <button type="submit" class="btn">Save</button>
        <a class="btn light" href="{{ route('admin.rallies') }}">Back</a>
    </form>

    <template id="sicha-blank">
        @include('admin.rallies._sicha', ['i' => '__i__', 'sicha' => ['title' => '', 'pages' => '', 'links' => [['label' => '', 'href' => '']]]])
    </template>
    <template id="link-blank">
        <div data-link style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:8px">
            <input type="text" data-label name="sichos[__i__][links][__j__][label]" placeholder="Name" maxlength="200" style="width:180px">
            <input type="url" data-href name="sichos[__i__][links][__j__][href]" placeholder="https://" maxlength="2000" style="flex:1;min-width:240px">
        </div>
    </template>

    <script>
        (function () {
            var list = document.getElementById('sichos');
            var sichaBlank = document.getElementById('sicha-blank');
            var linkBlank = document.getElementById('link-blank');
            document.getElementById('add-sicha').addEventListener('click', function () {
                var html = sichaBlank.innerHTML.replaceAll('__i__', String(list.querySelectorAll('.sicha').length));
                list.insertAdjacentHTML('beforeend', html);
            });
            list.addEventListener('click', function (event) {
                var button = event.target.closest('[data-add-link]');
                if (!button) return;
                var box = button.parentElement.querySelector('[data-links]');
                var html = linkBlank.innerHTML
                    .replaceAll('__i__', button.getAttribute('data-sicha'))
                    .replaceAll('__j__', String(box.querySelectorAll('[data-link]').length));
                box.insertAdjacentHTML('beforeend', html);
            });
        })();
    </script>
@endsection
