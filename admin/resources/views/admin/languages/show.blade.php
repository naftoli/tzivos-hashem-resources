@extends('layouts.admin')

@section('title', $language->name . ' | Languages | Resources Admin')
@section('page-title', 'Languages')

@section('content')
    <div style="color:#b5b5c3;font-weight:500;margin-bottom:14px"><a href="{{ route('admin.languages') }}" style="color:#7e8299">Languages</a> › {{ $language->name }}</div>
    @if (session('status'))
        <div class="ok">{{ session('status') }}</div>
    @endif
    @if ($errors->any())
        <div class="error">{{ $errors->first() }}</div>
    @endif
    @if ($missing > 0)
        <div class="error">English words on the site changed for {{ $language->name }}. Sync the Google Sheet again, or download a new sheet, so the new words can be translated.</div>
    @endif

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
            @if ($googleSheetUrl)
                <p style="margin:0 0 14px">Sync {{ $language->name }} from its tab on the shared Google Sheet. Leave the tab name blank to match a tab named {{ $tabHint }}.</p>
                <form method="POST" action="{{ route('admin.languages.google.sync-one', $language) }}" style="max-width:720px">
                    @csrf
                    <div class="field">
                        <label for="google_sheet_tab">Tab name</label>
                        <input id="google_sheet_tab" type="text" name="google_sheet_tab" value="{{ old('google_sheet_tab', $language->google_sheet_tab) }}" placeholder="{{ $language->name }}" maxlength="100" autocomplete="off" style="width:min(100%, 360px)">
                    </div>
                    <button type="submit" class="btn">Sync from Google Sheet</button>
                </form>
            @else
                <p style="margin:0">Add the Google Sheet link on the <a href="{{ route('admin.languages') }}">Languages page</a>, then you can sync {{ $language->name }} from its tab.</p>
            @endif
        </div>
    </div>

    <div class="card">
        <div class="card-head">
            <h2>Or use an Excel file</h2>
            <div class="right">
                <a class="btn light" href="{{ route('admin.languages.sheet', $language) }}">Download the sheet</a>
            </div>
        </div>
        <div class="card-body">
            <p style="margin:0 0 14px">Download the sheet, fill in the translation column, then upload that Excel file here. You can also add translated files on this screen.</p>
            <form method="POST" action="{{ route('admin.languages.upload', $language) }}" enctype="multipart/form-data" style="max-width:720px">
                @csrf
                <div class="field">
                    <label for="sheet">Filled-in sheet</label>
                    <input id="sheet" type="file" name="sheet" accept=".xlsx,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet">
                </div>
                <div class="field">
                    <label for="files">Translated files</label>
                    <input id="files" type="file" name="files[]" multiple>
                </div>
                <button type="submit" class="btn">Upload</button>
            </form>
        </div>
    </div>

    <div class="card">
        <div class="card-head"><h2>Files in {{ $language->name }}</h2><span class="sub">{{ $files->count() }} files</span></div>
        <div class="card-body" style="padding-top:6px">
            <table class="tbl">
                <thead>
                    <tr><th>File</th><th>Detected</th><th>Language</th></tr>
                </thead>
                <tbody>
                @forelse ($files as $upload)
                    <tr class="row">
                        <td class="primary" style="word-break:break-all">{{ $upload->original_name }}</td>
                        <td>{{ $upload->detected_language ?: 'Not set' }}</td>
                        <td>
                            <form method="POST" action="{{ route('admin.languages.files.update', [$language, $upload]) }}" style="display:flex;gap:8px;align-items:center;margin:0">
                                @csrf
                                @method('PUT')
                                <select name="language_label" aria-label="Language for {{ $upload->original_name }}" style="min-width:180px">
                                    <option value="" @selected($upload->language_label === null || $upload->language_label === '')>Not set</option>
                                    @foreach ($choices as $choice)
                                        <option value="{{ $choice }}" @selected($upload->language_label === $choice)>{{ $choice }}</option>
                                    @endforeach
                                </select>
                                <button type="submit" class="btn light">Save</button>
                            </form>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="3" class="empty">No files for {{ $language->name }} yet.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>
@endsection
