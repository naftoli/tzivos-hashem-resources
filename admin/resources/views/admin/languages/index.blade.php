@extends('layouts.admin')

@section('title', 'Languages | Resources Admin')
@section('page-title', 'Languages')

@section('content')
    @if (session('sheet_lines'))
        <div class="ok">
            <div>{{ session('status') }}</div>
            <ul style="margin:8px 0 0;padding-left:18px">
                @foreach (session('sheet_lines') as $line)
                    <li>{{ $line }}</li>
                @endforeach
            </ul>
        </div>
    @elseif (session('status'))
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
        <div class="card-head">
            <h2>Google Sheet</h2>
            @if ($googleSheetUrl)
                <div class="right">
                    <a class="btn light" href="{{ $googleSheetUrl }}" target="_blank" rel="noopener noreferrer">Open Google Sheet</a>
                </div>
            @endif
        </div>
        <div class="card-body">
            <p style="margin:0 0 14px">Use one Google Sheet for every language. Give each language its own tab, named after the language. Set sharing to 'Anyone with the link can view.'</p>
            <form method="POST" action="{{ route('admin.languages.google') }}" style="margin-bottom:16px">
                @csrf
                @method('PUT')
                <div class="field">
                    <label for="google_sheet_url">Google Sheet link</label>
                    <input id="google_sheet_url" type="url" name="google_sheet_url" value="{{ old('google_sheet_url', $googleSheetUrl) }}" placeholder="https://docs.google.com/spreadsheets/d/…" maxlength="2000" style="width:min(100%, 640px)" autocomplete="off">
                </div>
                <button type="submit" class="btn">Save link</button>
            </form>
            <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center">
                @if ($googleSheetUrl)
                    <form method="POST" action="{{ route('admin.languages.google.sync') }}" style="margin:0">
                        @csrf
                        <button type="submit" class="btn">Sync all languages</button>
                    </form>
                @endif
                <a class="btn light" href="{{ route('admin.languages.google.download') }}">Download master sheet (all languages)</a>
            </div>
            @unless ($googleSheetUrl)
                <p style="margin:14px 0 0">Save the link, then you can open the sheet and sync every language.</p>
            @endunless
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
