@extends('layouts.admin')

@section('title', 'Languages | Resources Admin')
@section('page-title', 'Languages')

@section('content')
    @if (session('status'))
        <div class="ok">{{ session('status') }}</div>
    @endif
    @if ($errors->any())
        <div class="error">{{ $errors->first() }}</div>
    @endif

    <div class="card">
        <div class="card-head"><h2>Add a language</h2></div>
        <div class="card-body">
            <p style="margin:0 0 14px">English stays the language the site uses until a visitor picks another one. Type a language to add it. You can add more later.</p>
            <form method="POST" action="{{ route('admin.languages.store') }}" style="display:flex;gap:8px;align-items:end;flex-wrap:wrap">
                @csrf
                <div class="field" style="margin:0">
                    <label for="name">Language name</label>
                    <input id="name" type="text" name="name" value="{{ old('name') }}" required maxlength="80" style="width:280px" autocomplete="off">
                </div>
                <button type="submit" class="btn">Add a language</button>
            </form>
        </div>
    </div>

    <div class="card">
        <div class="card-head"><h2>Languages</h2><span class="sub">{{ $languages->count() }} added</span></div>
        <div class="card-body" style="padding-top:6px">
            <table class="tbl">
                <thead>
                    <tr><th>Language</th><th></th></tr>
                </thead>
                <tbody>
                @forelse ($languages as $language)
                    <tr class="row">
                        <td class="primary"><a href="{{ route('admin.languages.show', $language) }}">{{ $language->name }}</a></td>
                        <td class="acts"><a class="act text" href="{{ route('admin.languages.show', $language) }}">Open</a></td>
                    </tr>
                @empty
                    <tr><td colspan="2" class="empty">No languages yet. English is the one the site uses.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>
@endsection
