@extends('layouts.admin')

@section('title', 'Biur Tefillah | Resources Admin')
@section('page-title', 'Biur Tefillah')

@push('head')
    <style>
        .meta { color: #b5b5c3; font-size: 12px; font-weight: 500; }
        .fname { font-weight: 600; color: #181c32; }
        .fpath { color: #7e8299; font-size: 12px; word-break: break-all; }
        .pdf-swap { display: inline-block; margin: 0 6px 0 0; }
        .pdf-swap input[type=file] { display: none; }
        .pdf-swap label.act { display: inline-flex; align-items: center; height: 28px; border-radius: 6px; cursor: pointer; }
        .act.blue-text { background: #e1f0ff; color: var(--blue); width: auto; padding: 0 10px; font: inherit; font-size: 12px; font-weight: 600; border: 0; cursor: pointer; }
        .swap-ask { position: fixed; inset: 0; z-index: 300; background: rgba(30, 30, 45, .55); display: flex; align-items: center; justify-content: center; padding: 20px; }
        .swap-ask[hidden] { display: none; }
        .swap-box { background: #fff; border-radius: 12px; padding: 22px 24px; max-width: 460px; width: 100%; box-shadow: 0 20px 50px rgba(0,0,0,.25); }
        .swap-box h3 { margin: 0 0 6px; font-size: 16px; }
        .swap-box p { margin: 0 0 16px; color: #5e6278; word-break: break-all; }
        .swap-btns { display: flex; flex-wrap: wrap; gap: 8px; }
    </style>
@endpush

@section('content')
    @if (session('status'))
        <div class="ok">{{ session('status') }}</div>
    @endif
    @if ($errors->any())
        <div class="error">{{ $errors->first() }}</div>
    @endif

    <div class="card">
        <div class="card-head">
            <div>
                <h2>Biur Tefillah</h2>
                <div class="meta">One PDF for each grade. A new PDF replaces the one the site opens for that grade. The cover a school downloads is the first page of that PDF.</div>
            </div>
        </div>
        <div class="card-body" style="padding-top:6px">
            <table class="tbl">
                <thead><tr><th>Grade</th><th>Current file</th><th class="num"></th></tr></thead>
                <tbody>
                @foreach ($grades as $g)
                    <tr class="row">
                        <td class="primary">{{ $g['label'] }}</td>
                        <td>
                            @if ($g['file'])
                                <div class="fname"><a href="{{ route('admin.biur-tefillah.file', $g['slug']) }}" target="_blank" rel="noopener">{{ $g['file']['name'] }}</a></div>
                                <div class="fpath">{{ $g['file']['size'] }} · pirush-hamilos/{{ $g['slug'] }}.pdf</div>
                            @else
                                <span class="muted">No file yet</span>
                            @endif
                        </td>
                        <td class="acts">
                            <form method="POST" action="{{ route('admin.biur-tefillah.update', $g['slug']) }}" enctype="multipart/form-data" class="pdf-swap" @if ($g['file']) data-swap @else data-send @endif data-label="{{ $g['label'] }}">
                                @csrf
                                <input type="hidden" name="mode" value="">
                                <label class="act blue-text">{{ $g['file'] ? 'Upload new PDF' : 'Upload PDF' }}<input type="file" name="pdf" accept="application/pdf,.pdf"></label>
                                <span class="fpath" data-progress hidden></span>
                            </form>
                            @if ($g['previous'])
                                <form method="POST" action="{{ route('admin.biur-tefillah.restore', $g['slug']) }}" style="display:inline;margin:0">
                                    @csrf
                                    <button class="act blue-text" type="submit">Restore</button>
                                </form>
                            @endif
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    </div>

    <div class="swap-ask" id="swapAsk" hidden>
        <div class="swap-box" role="dialog" aria-modal="true" aria-labelledby="swapTitle">
            <h3 id="swapTitle">Replace the PDF for this grade?</h3>
            <p id="swapName"></p>
            <p id="swapProgress" aria-live="polite" style="margin:-8px 0 14px" hidden></p>
            <div class="swap-btns">
                <button type="button" class="btn" id="swapReplace">Replace</button>
                <button type="button" class="btn light" id="swapCancel">Cancel</button>
            </div>
        </div>
    </div>
    <script>
    (function () {
        // A grade that already has a PDF: ask before the new one takes its place. The old one is kept (Restore).
        const ask = document.getElementById('swapAsk');
        let form = null;
        function close() {
            ask.hidden = true;
            document.getElementById('swapProgress').hidden = true;
            if (form) { form.querySelector('input[type=file]').value = ''; }
            form = null;
        }
        document.querySelectorAll('form[data-swap] input[type=file]').forEach(inp => inp.addEventListener('change', () => {
            if (!inp.files.length) return;
            form = inp.closest('form');
            document.getElementById('swapTitle').textContent = 'Replace the PDF for ' + form.dataset.label + '?';
            document.getElementById('swapName').textContent = inp.files[0].name;
            ask.hidden = false;
        }));
        function go() {
            const f = form, out = document.getElementById('swapProgress'), btns = ask.querySelectorAll('button');
            f.querySelector('input[name=mode]').value = 'replace';
            btns.forEach(b => b.disabled = true);
            out.hidden = false; out.style.color = '#5e6278'; out.textContent = 'Uploading… 0%';
            window.chunkedSend(f, p => { out.textContent = 'Uploading… ' + Math.round(p * 100) + '%'; }).catch(err => {
                btns.forEach(b => b.disabled = false);
                out.style.color = '#d1213d'; out.textContent = err.message;
            });
        }
        document.getElementById('swapReplace').addEventListener('click', go);
        document.getElementById('swapCancel').addEventListener('click', close);
        document.addEventListener('keydown', e => { if (e.key === 'Escape' && !ask.hidden && !document.getElementById('swapCancel').disabled) close(); });

        // A grade with no PDF yet: the file is that grade's PDF, sent in small pieces.
        document.querySelectorAll('form[data-send] input[type=file]').forEach(inp => inp.addEventListener('change', () => {
            if (!inp.files.length) return;
            const f = inp.closest('form'), out = f.querySelector('[data-progress]');
            out.hidden = false; out.style.color = '#5e6278'; out.textContent = 'Uploading… 0%';
            window.chunkedSend(f, p => { out.textContent = 'Uploading… ' + Math.round(p * 100) + '%'; }).catch(err => {
                out.style.color = '#d1213d'; out.textContent = err.message;
            });
        }));
    })();
    </script>
@include('admin._chunked')
@endsection
