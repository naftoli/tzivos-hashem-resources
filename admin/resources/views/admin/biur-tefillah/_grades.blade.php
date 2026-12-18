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
                        <form method="POST" action="{{ route('admin.biur-tefillah.update', $g['slug']) }}" enctype="multipart/form-data" class="pdf-swap" @if ($g['file']) data-grade-swap @else data-grade-send @endif data-label="{{ $g['label'] }}">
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

<div class="swap-ask" id="gradeAsk" hidden>
    <div class="swap-box" role="dialog" aria-modal="true" aria-labelledby="gradeTitle">
        <h3 id="gradeTitle">Replace the PDF for this grade?</h3>
        <p id="gradeName"></p>
        <p id="gradeProgress" aria-live="polite" style="margin:-8px 0 14px" hidden></p>
        <div class="swap-btns">
            <button type="button" class="btn" id="gradeReplace">Replace</button>
            <button type="button" class="btn light" id="gradeCancel">Cancel</button>
        </div>
    </div>
</div>
<script>
(function () {
    // A grade that already has a PDF: ask before the new one takes its place. The old one is kept (Restore).
    // Adding a second PDF beside it is not offered: the site opens one file per grade.
    const ask = document.getElementById('gradeAsk');
    let form = null;
    function close() {
        ask.hidden = true;
        document.getElementById('gradeProgress').hidden = true;
        if (form) { form.querySelector('input[type=file]').value = ''; }
        form = null;
    }
    document.querySelectorAll('form[data-grade-swap] input[type=file]').forEach(inp => inp.addEventListener('change', () => {
        if (!inp.files.length) return;
        form = inp.closest('form');
        document.getElementById('gradeTitle').textContent = 'Replace the PDF for ' + form.dataset.label + '?';
        document.getElementById('gradeName').textContent = inp.files[0].name;
        ask.hidden = false;
    }));
    function go() {
        const f = form, out = document.getElementById('gradeProgress'), btns = ask.querySelectorAll('button');
        f.querySelector('input[name=mode]').value = 'replace';
        btns.forEach(b => b.disabled = true);
        out.hidden = false; out.style.color = '#5e6278'; out.textContent = 'Uploading… 0%';
        window.chunkedSend(f, p => { out.textContent = 'Uploading… ' + Math.round(p * 100) + '%'; }).catch(err => {
            btns.forEach(b => b.disabled = false);
            out.style.color = '#d1213d'; out.textContent = err.message;
        });
    }
    document.getElementById('gradeReplace').addEventListener('click', go);
    document.getElementById('gradeCancel').addEventListener('click', close);
    document.addEventListener('keydown', e => { if (e.key === 'Escape' && !ask.hidden && !document.getElementById('gradeCancel').disabled) close(); });

    // A grade with no PDF yet: the file is that grade's PDF, sent in small pieces.
    document.querySelectorAll('form[data-grade-send] input[type=file]').forEach(inp => inp.addEventListener('change', () => {
        if (!inp.files.length) return;
        const f = inp.closest('form'), out = f.querySelector('[data-progress]');
        out.hidden = false; out.style.color = '#5e6278'; out.textContent = 'Uploading… 0%';
        window.chunkedSend(f, p => { out.textContent = 'Uploading… ' + Math.round(p * 100) + '%'; }).catch(err => {
            out.style.color = '#d1213d'; out.textContent = err.message;
        });
    }));
})();
</script>
