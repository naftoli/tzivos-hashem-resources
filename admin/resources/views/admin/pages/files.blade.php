@extends('layouts.admin')

@section('title', 'Files | ' . $block->block_key . ' | ' . ucfirst($page->slug) . ' | Resources Admin')
@section('page-title', 'Site pages')

@push('head')
    <style>
        .crumbs { color: #b5b5c3; font-weight: 500; margin-bottom: 14px; }
        .crumbs a { color: #7e8299; }
        .meta { color: #b5b5c3; font-size: 12px; font-weight: 500; }
        .fthumb { width: 72px; height: 72px; object-fit: cover; border-radius: 6px; border: 1px solid var(--line); display: block; }
        .fname { font-weight: 600; color: #181c32; }
        .fpath { color: #7e8299; font-size: 12px; word-break: break-all; }
        @include('admin.files._access_css')
        tr.removed td { opacity: .55; }
        tr.removed td.acts, tr.removed td.st { opacity: 1; }
        .act.red { background: #ffe2e5; color: #d1213d; width: auto; padding: 0 10px; font: inherit; font-size: 12px; font-weight: 600; border: 0; cursor: pointer; }
        .pdf-swap { display: inline-block; margin: 0 6px 0 0; }
        .pdf-swap input[type=file] { display: none; }
        .pdf-swap label.act { display: inline-flex; align-items: center; height: 28px; border-radius: 6px; cursor: pointer; }
        .swap-ask { position: fixed; inset: 0; z-index: 300; background: rgba(30, 30, 45, .55); display: flex; align-items: center; justify-content: center; padding: 20px; }
        .swap-ask[hidden] { display: none; }
        .swap-box { background: #fff; border-radius: 12px; padding: 22px 24px; max-width: 460px; width: 100%; box-shadow: 0 20px 50px rgba(0,0,0,.25); }
        .swap-box h3 { margin: 0 0 6px; font-size: 16px; }
        .swap-box p { margin: 0 0 16px; color: #5e6278; word-break: break-all; }
        .swap-btns { display: flex; flex-wrap: wrap; gap: 8px; }
        .act.blue-text { background: #e1f0ff; color: var(--blue); width: auto; padding: 0 10px; font: inherit; font-size: 12px; font-weight: 600; border: 0; cursor: pointer; }
    </style>
@endpush

@section('content')
    <div class="crumbs"><a href="{{ route('admin.pages') }}">Site pages</a> › <a href="{{ route('admin.pages.show', $page) }}">{{ ucfirst($page->slug) }}</a> › <a href="{{ route('admin.pages.block', [$page, $block]) }}">{{ $block->block_key }}</a> › Files</div>

    @if (session('status'))
        <div class="ok">{{ session('status') }}</div>
    @endif
    @if ($errors->any())
        <div class="error">{{ $errors->first() }}</div>
    @endif

    <div class="card">
        <div class="card-head">
            <div>
                <h2>Files on {{ ucfirst($page->slug) }} / {{ $block->block_key }}</h2>
                <div class="meta">{{ $block->heading() }}</div>
            </div>
            <div class="right"><a class="btn light" href="{{ route('admin.pages.block', [$page, $block]) }}">Back to the page</a></div>
        </div>
        <div class="card-body" style="padding-top:6px">
            <form method="POST" action="{{ route('admin.pages.block.files.store', [$page, $block]) }}" enctype="multipart/form-data" id="addFiles" style="max-width:640px;margin:10px 0 22px">
                @csrf
                <div class="field">
                    <label for="file_type">File type</label>
                    <select id="file_type" name="file_type" required style="width:320px;max-width:100%">
                        <option value="" disabled @selected(old('file_type', '') === '')>Choose a type…</option>
                        @foreach (\App\Models\Upload::TYPES as $t => $tLabel)
                            <option value="{{ $t }}" @selected(old('file_type') === $t)>{{ $tLabel }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="field">
                    <label for="addFilesInput">Files</label>
                    <input id="addFilesInput" type="file" name="files[]" multiple required>
                </div>
                <button type="submit" class="btn" id="addFilesGo">Upload</button>
                <span id="addFilesProgress" aria-live="polite" style="margin-left:12px;color:#5e6278"></span>
            </form>

            @if ($files !== [] || $uploads->isEmpty())
            <table class="tbl">
                <thead><tr><th></th><th>File</th><th>Who can see it, and when</th><th>Status</th><th class="num"></th></tr></thead>
                <tbody>
                @forelse ($files as $f)
                    @php $rule = $f['rule']; $removed = $rule && $rule->removed; @endphp
                    <tr class="row @if ($removed) removed @endif">
                        <td style="width:80px">
                            @if ($f['thumb'])<img class="fthumb" src="{{ $f['thumb'] }}" alt="" loading="lazy">@endif
                        </td>
                        <td>
                            <div class="fname">{{ $f['label'] !== '' ? $f['label'] : basename($f['path']) }}</div>
                            <div class="fpath">{{ $f['kind'] === 'image' ? 'Picture' : $f['path'] }}</div>
                        </td>
                        <td>
                            <form method="POST" action="{{ route('admin.pages.block.files.update', [$page, $block]) }}" >
                                @csrf
                                @method('PUT')
                                <input type="hidden" name="ref" value="{{ $f['ref'] }}">
                                @include('admin.files._access', ['rule' => $rule, 'levels' => $levels, 'download' => ! empty($f['download'])])
                            </form>
                        </td>
                        <td class="st">
                            @if ($removed)<span class="pill red">Removed</span>@else<span class="pill">On the site</span>@endif
                            @if ($rule && ! $removed)
                                <div class="fpath" style="margin-top:4px">Own setting</div>
                                <form method="POST" action="{{ route('admin.pages.block.files.clear', [$page, $block]) }}" style="margin:4px 0 0">
                                    @csrf
                                    @method('DELETE')
                                    <input type="hidden" name="ref" value="{{ $f['ref'] }}">
                                    <button class="act blue-text" type="submit">Clear this setting</button>
                                </form>
                            @endif
                        </td>
                        <td class="acts">
                            @if ($removed)
                                <form method="POST" action="{{ route('admin.pages.block.files.restore', [$page, $block]) }}" style="margin:0">
                                    @csrf
                                    <input type="hidden" name="ref" value="{{ $f['ref'] }}">
                                    <button class="act blue-text" type="submit">Restore</button>
                                </form>
                            @else
                                @if ($f['kind'] === 'image')
                                    <form method="POST" action="{{ route('admin.pages.block.files.replace', [$page, $block]) }}" enctype="multipart/form-data" class="pdf-swap" data-swap data-kind="picture">
                                        @csrf
                                        <input type="hidden" name="ref" value="{{ $f['ref'] }}">
                                        <input type="hidden" name="mode" value="">
                                        <label class="act blue-text">Upload new picture<input type="file" name="image" accept="image/jpeg,image/png,image/gif,image/webp,.jpg,.jpeg,.png,.gif,.webp"></label>
                                    </form>
                                @elseif ($f['kind'] === 'file' && preg_match('/\.pdf$/i', $f['path']))
                                    <form method="POST" action="{{ route('admin.pages.block.files.replace', [$page, $block]) }}" enctype="multipart/form-data" class="pdf-swap" data-swap>
                                        @csrf
                                        <input type="hidden" name="ref" value="{{ $f['ref'] }}">
                                        <input type="hidden" name="mode" value="">
                                        <label class="act blue-text">Upload new PDF<input type="file" name="pdf" accept="application/pdf,.pdf"></label>
                                    </form>
                                @endif
                                <form method="POST" action="{{ route('admin.pages.block.files.remove', [$page, $block]) }}" style="margin:0">
                                    @csrf
                                    <input type="hidden" name="ref" value="{{ $f['ref'] }}">
                                    <button class="act red" type="submit">Remove</button>
                                </form>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="empty">This part has no files.</td></tr>
                @endforelse
                </tbody>
            </table>
            @endif

            @if ($uploads->isNotEmpty())
                <h3 style="margin:26px 0 8px">Uploaded files for this part</h3>
                <table class="tbl">
                    <thead><tr><th>File</th><th class="num"></th></tr></thead>
                    <tbody>
                    @foreach ($uploads as $u)
                        <tr class="row">
                            <td class="primary">{{ $u->original_name }}</td>
                            <td class="acts">
                                @if (preg_match('/\.pdf$/i', $u->original_name))
                                    <form method="POST" action="{{ route('admin.pages.block.files.replace', [$page, $block]) }}" enctype="multipart/form-data" class="pdf-swap" data-swap>
                                        @csrf
                                        <input type="hidden" name="upload" value="{{ $u->id }}">
                                        <input type="hidden" name="mode" value="">
                                        <label class="act blue-text">Upload new PDF<input type="file" name="pdf" accept="application/pdf,.pdf"></label>
                                    </form>
                                @elseif (preg_match('/\.(jpe?g|png|gif|webp)$/i', $u->original_name))
                                    <form method="POST" action="{{ route('admin.pages.block.files.replace', [$page, $block]) }}" enctype="multipart/form-data" class="pdf-swap" data-swap data-kind="picture">
                                        @csrf
                                        <input type="hidden" name="upload" value="{{ $u->id }}">
                                        <input type="hidden" name="mode" value="">
                                        <label class="act blue-text">Upload new picture<input type="file" name="image" accept="image/jpeg,image/png,image/gif,image/webp,.jpg,.jpeg,.png,.gif,.webp"></label>
                                    </form>
                                @endif
                                <a class="act blue-text" href="{{ route('admin.uploads.edit', $u) }}">Edit</a>
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            @endif
        </div>
    </div>

    <div class="swap-ask" id="swapAsk" hidden>
        <div class="swap-box" role="dialog" aria-modal="true" aria-labelledby="swapTitle">
            <h3 id="swapTitle">Replace the existing PDF, or add the new one beside it?</h3>
            <p id="swapName"></p>
            <p id="swapProgress" aria-live="polite" style="margin:-8px 0 14px" hidden></p>
            <div class="swap-btns">
                <button type="button" class="btn" id="swapReplace">Replace</button>
                <button type="button" class="btn light" id="swapAdd">Add beside it</button>
                <button type="button" class="btn light" id="swapCancel">Cancel</button>
            </div>
        </div>
    </div>
    <script>
    (function () {
        // A new PDF or picture was chosen for an existing one: ask whether it replaces it or goes beside it
        const ask = document.getElementById('swapAsk');
        let form = null;
        function close() { ask.hidden = true; document.getElementById('swapProgress').hidden = true; if (form) { form.querySelector('input[type=file]').value = ''; } form = null; }
        document.querySelectorAll('form[data-swap] input[type=file]').forEach(inp => inp.addEventListener('change', () => {
            if (!inp.files.length) return;
            form = inp.closest('form');
            document.getElementById('swapName').textContent = inp.files[0].name;
            document.getElementById('swapTitle').textContent = form.dataset.kind === 'picture'
                ? 'Replace the existing picture, or add the new one beside it?'
                : 'Replace the existing PDF, or add the new one beside it?';
            ask.hidden = false;
        }));
        // the PDF goes in small pieces (no request over the server's size limit), then the choice is saved
        function go(mode) {
            const f = form, out = document.getElementById('swapProgress'), btns = ask.querySelectorAll('button');
            f.querySelector('input[name=mode]').value = mode;
            btns.forEach(b => b.disabled = true);
            out.hidden = false; out.style.color = '#5e6278'; out.textContent = 'Uploading… 0%';
            window.chunkedSend(f, p => { out.textContent = 'Uploading… ' + Math.round(p * 100) + '%'; }).catch(err => {
                btns.forEach(b => b.disabled = false);
                out.style.color = '#d1213d'; out.textContent = err.message;
            });
        }
        document.getElementById('swapReplace').addEventListener('click', () => go('replace'));
        document.getElementById('swapAdd').addEventListener('click', () => go('add'));
        document.getElementById('swapCancel').addEventListener('click', close);
        document.addEventListener('keydown', e => { if (e.key === 'Escape' && !ask.hidden && !document.getElementById('swapCancel').disabled) close(); });
    })();
    (function () {
        var form = document.getElementById('addFiles'), go = document.getElementById('addFilesGo'), out = document.getElementById('addFilesProgress');
        form.addEventListener('submit', function (e) {
            e.preventDefault();
            go.disabled = true; out.style.color = '#5e6278'; out.textContent = 'Uploading… 0%';
            window.chunkedSend(form, function (f) { out.textContent = 'Uploading… ' + Math.round(f * 100) + '%'; }).catch(function (err) {
                go.disabled = false; out.style.color = '#d1213d'; out.textContent = err.message;
            });
        });
    })();
    </script>
@include('admin._chunked')
@endsection
