{{-- Mass Upload › many files: a folder is sorted into issues and features, then checked before it is saved.
     "Send all of these to one page" keeps the older way (every file on the one page chosen here). Needs $perms and $massPages. --}}
@php $massBatch = \Illuminate\Support\Str::random(16); @endphp
@push('head')
<style>
    .bf-drop { position: relative; display: flex; flex-direction: column; align-items: center; gap: 10px; padding: 24px; border: 2px dashed #c9d7ea; border-radius: 14px; background: #f7fafe; text-align: center; }
    .bf-drop.is-over { border-color: var(--blue); background: #e8f3ff; }
    .bf-drop h3 { margin: 0; font-size: 15px; font-weight: 600; color: #181c32; }
    .bf-drop p { margin: 0; color: #7e8299; font-size: 12.5px; }
    .bf-pick { display: flex; flex-wrap: wrap; justify-content: center; gap: 10px; }
    .bf-pick label { cursor: pointer; }
    .bf-pick input { position: absolute; width: 1px; height: 1px; opacity: 0; pointer-events: none; }
    .bf-list { margin: 12px 0 0; font-size: 13px; color: #5e6278; display: flex; align-items: center; gap: 10px; flex-wrap: wrap; }
    .bf-bar { height: 4px; border-radius: 4px; background: #eef1f6; margin-top: 10px; overflow: hidden; }
    .bf-bar span { display: block; height: 100%; width: 0; background: var(--blue); transition: width .2s; }
    .bf-note { margin-top: 10px; font-size: 13px; color: #5e6278; }
    .bf-note.bad { color: #d1213d; }
    .bf [hidden] { display: none !important; }
    .bf-one { display: flex; align-items: center; gap: 8px; margin: 0 0 14px; font-weight: 600; color: #3f4254; cursor: pointer; }
    .bf-one input { margin: 0; }
    .bf-actions { display: flex; gap: 10px; align-items: center; flex-wrap: wrap; }
    .bf-table { width: 100%; border-collapse: collapse; margin-top: 14px; font-size: 13px; }
    .bf-table th { text-align: left; font-size: 11px; letter-spacing: .04em; text-transform: uppercase; color: #a1a5b7; padding: 8px 10px; border-bottom: 1px solid var(--line); }
    .bf-table td { padding: 8px 10px; border-bottom: 1px solid #f1f2f6; vertical-align: middle; }
    .bf-table input, .bf-table select { height: 34px; width: 100%; box-sizing: border-box; }
    .bf-table .nm { font-weight: 600; color: #181c32; word-break: break-word; }
    .bf-table .sub { display: block; color: #a1a5b7; font-weight: 500; font-size: 11.5px; }
    .bf-issue { width: 90px; }
</style>
@endpush

<div class="card bf" id="bf" data-sort="{{ route('admin.hachayols.files.sort') }}" data-publish="{{ route('admin.hachayols.files.publish', $massBatch) }}" data-discard="{{ route('admin.hachayols.files.discard', $massBatch) }}" data-batch="{{ $massBatch }}">
    <div class="card-head"><h2>Many files</h2></div>
    <div class="card-body">
        <p style="margin:0 0 16px;color:#5e6278;font-size:13px;line-height:1.6;max-width:760px">Add a folder or many files. Each file is placed on its Hachayol issue and feature. Nothing is saved until you check the list.</p>
        <form method="POST" action="{{ route('admin.uploads.store') }}" enctype="multipart/form-data" id="bfForm" style="max-width:900px">
            @csrf
            <label class="bf-one"><input type="checkbox" id="bfOne"> Send all of these to one page</label>
            @include('admin.uploads._fields', ['upload' => null])
            <div class="field">
                <label>Files</label>
                <div class="bf-drop" id="bfDrop">
                    <h3>Drop files or a folder here</h3>
                    <p>Any kind of file. A folder brings everything inside it.</p>
                    <div class="bf-pick">
                        <label class="btn light">Choose files<input type="file" id="bfFiles" multiple></label>
                        <label class="btn light">Choose a folder<input type="file" id="bfFolder" webkitdirectory></label>
                    </div>
                </div>
                <div class="bf-list" id="bfList" hidden><span id="bfCount"></span><button type="button" class="act blue-text" id="bfClear">Clear list</button></div>
                <div class="bf-bar" id="bfBar" hidden><span></span></div>
                <div id="bfPreview" hidden>
                    <table class="bf-table">
                        <thead><tr><th>File</th><th>Issue</th><th>Where it goes</th><th></th></tr></thead>
                        <tbody id="bfRows"></tbody>
                    </table>
                </div>
                <div class="bf-note" id="bfNote" aria-live="polite"></div>
            </div>
            <div class="bf-actions">
                <button type="button" class="btn" id="bfGo" disabled>Sort</button>
                <button type="button" class="btn" id="bfSave" hidden>Save</button>
            </div>
        </form>
    </div>
</div>

@push('scripts')
<script>
(function () {
    var root = document.getElementById('bf');
    var form = document.getElementById('bfForm');
    if (!root || !form) return;
    var queue = [], busy = false, placed = [];
    var CHUNK = 10;
    var PAGES = @json($massPages ?? []);
    var note = document.getElementById('bfNote'), bar = document.getElementById('bfBar'), go = document.getElementById('bfGo'), save = document.getElementById('bfSave');
    var one = document.getElementById('bfOne');
    var pageField = document.getElementById('page_url').closest('.field');
    var pageInput = document.getElementById('page_url');

    function oneMode() { return one.checked; }
    function applyMode() {
        var single = oneMode();
        pageField.hidden = !single;
        pageInput.required = single;
        go.textContent = single ? 'Upload' : 'Sort';
        if (single) { document.getElementById('bfPreview').hidden = true; save.hidden = true; }
        else if (placed.length) { document.getElementById('bfPreview').hidden = false; save.hidden = false; }
        draw();
    }
    one.addEventListener('change', applyMode);

    function size(n) { return n > 1048576 ? (n / 1048576).toFixed(1) + ' MB' : Math.max(1, Math.round(n / 1024)) + ' KB'; }
    function pathOf(f) { return f.relPath || f.webkitRelativePath || f.name; }
    function draw() {
        var total = queue.reduce(function (a, f) { return a + f.size; }, 0);
        document.getElementById('bfList').hidden = !queue.length && !placed.length;
        document.getElementById('bfCount').textContent = (queue.length + placed.length) + ' file(s)' + (total ? ' · ' + size(total) : '');
        go.disabled = busy || !queue.length;
        go.hidden = !oneMode() && !queue.length && placed.length > 0;
    }
    function add(files) {
        Array.prototype.forEach.call(files, function (f) {
            if (f.name === '.DS_Store' || f.name === 'Thumbs.db') return;
            var path = pathOf(f);
            if (queue.some(function (q) { return pathOf(q) === path && q.size === f.size && q.lastModified === f.lastModified; })) return;
            queue.push(f);
        });
        queue.sort(function (a, b) { return pathOf(a).localeCompare(pathOf(b), undefined, { numeric: true }); });
        note.textContent = ''; note.className = 'bf-note';
        draw();
    }
    ['bfFiles', 'bfFolder'].forEach(function (id) {
        var input = document.getElementById(id);
        input.addEventListener('change', function () { add(input.files); input.value = ''; });
    });
    document.getElementById('bfClear').addEventListener('click', function () {
        if (busy) return;
        queue = []; placed = [];
        document.getElementById('bfRows').innerHTML = '';
        document.getElementById('bfPreview').hidden = true;
        save.hidden = true;
        note.textContent = '';
        draw();
        fetch(root.dataset.discard, { method: 'DELETE', headers: { 'X-CSRF-TOKEN': form.querySelector('[name=_token]').value, Accept: 'application/json' } }).catch(function () {});
    });

    var drop = document.getElementById('bfDrop');
    function walk(entry, path) {
        return new Promise(function (done) {
            if (entry.isFile) {
                entry.file(function (f) { f.relPath = (path || '') + f.name; done([f]); }, function () { done([]); });
            } else if (entry.isDirectory) {
                var reader = entry.createReader(), all = [];
                (function more() {
                    reader.readEntries(function (list) {
                        if (!list.length) { Promise.all(all.map(function (e) { return walk(e, (path || '') + entry.name + '/'); })).then(function (r) { done([].concat.apply([], r)); }); }
                        else { all = all.concat(Array.prototype.slice.call(list)); more(); }
                    }, function () { done([]); });
                })();
            } else done([]);
        });
    }
    ['dragenter', 'dragover'].forEach(function (t) { drop.addEventListener(t, function (e) { e.preventDefault(); e.stopPropagation(); drop.classList.add('is-over'); }); });
    drop.addEventListener('dragleave', function (e) { if (!drop.contains(e.relatedTarget)) drop.classList.remove('is-over'); });
    drop.addEventListener('drop', function (e) {
        e.preventDefault(); e.stopPropagation(); drop.classList.remove('is-over');
        var items = e.dataTransfer.items;
        if (items && items.length && items[0].webkitGetAsEntry) {
            var entries = Array.prototype.map.call(items, function (it) { return it.webkitGetAsEntry(); }).filter(Boolean);
            Promise.all(entries.map(function (en) { return walk(en, ''); })).then(function (r) { add([].concat.apply([], r)); });
        } else { add(e.dataTransfer.files); }
    });

    function sendChunk(files, onBytes) {
        return new Promise(async function (done) {
            var ids = [];
            try {
                for (var i = 0; i < files.length; i++) { ids.push(await window.chunkedUpload(files[i], onBytes)); }
            } catch (err) { done({ ok: false, message: err.message }); return; }
            var fd = new FormData(form);
            ids.forEach(function (id) { fd.append('chunked[files][]', id); });
            var x = new XMLHttpRequest();
            x.open('POST', form.action);
            x.setRequestHeader('Accept', 'application/json');
            x.onload = function () {
                var r = {};
                try { r = JSON.parse(x.responseText); } catch (e) {}
                if (x.status === 200 && r.ok) { done({ ok: true, saved: r.saved, message: r.message }); return; }
                var msg = r.message || 'Could not upload (' + x.status + ').';
                if (r.errors) { msg = Object.values(r.errors)[0][0]; }
                done({ ok: false, message: msg });
            };
            x.onerror = function () { done({ ok: false, message: 'The upload stopped. Check the connection and try again.' }); };
            x.send(fd);
        });
    }

    function paint(tr) {
        tr.querySelector('.bf-unsure').hidden = tr.querySelector('select').value !== '';
    }
    function addRow(r) {
        placed.push(r);
        var tr = document.createElement('tr');
        tr.dataset.id = r.id;
        tr.dataset.feature = r.feature || '';
        var name = document.createElement('td');
        var b = document.createElement('div'); b.className = 'nm'; b.textContent = r.path;
        name.appendChild(b);
        if (r.feature_label) { var sub = document.createElement('span'); sub.className = 'sub'; sub.textContent = r.feature_label; name.appendChild(sub); }
        var issue = document.createElement('td'); issue.className = 'bf-issue';
        var issueIn = document.createElement('input'); issueIn.type = 'text'; issueIn.value = r.issue || ''; issueIn.setAttribute('aria-label', 'Issue for ' + r.path); issueIn.inputMode = 'numeric';
        issue.appendChild(issueIn);
        var where = document.createElement('td');
        var sel = document.createElement('select'); sel.setAttribute('aria-label', 'Where ' + r.path + ' goes');
        var blank = document.createElement('option'); blank.value = ''; blank.textContent = 'Not sure'; sel.appendChild(blank);
        PAGES.forEach(function (p) {
            var o = document.createElement('option'); o.value = p.key; o.textContent = p.label; sel.appendChild(o);
        });
        if (r.sure && r.page_key) sel.value = r.page_key;
        where.appendChild(sel);
        var mark = document.createElement('td');
        var pill = document.createElement('span'); pill.className = 'pill orange bf-unsure'; pill.textContent = 'Not sure'; mark.appendChild(pill);
        tr.append(name, issue, where, mark);
        document.getElementById('bfRows').appendChild(tr);
        issueIn.addEventListener('input', function () {
            var feature = tr.dataset.feature, n = issueIn.value.trim();
            if (/^\d{3,4}$/.test(n) && feature) {
                var key = 'i' + n + feature;
                if (sel.querySelector('option[value="' + key + '"]')) sel.value = key;
            }
            paint(tr);
        });
        sel.addEventListener('change', function () {
            var m = /^i\d{3,4}([a-z]+)$/.exec(sel.value);
            if (m) tr.dataset.feature = m[1];
            paint(tr);
        });
        paint(tr);
        document.getElementById('bfPreview').hidden = false;
        save.hidden = oneMode();
    }

    function postSort(id, path) {
        return new Promise(function (done) {
            var fd = new FormData();
            fd.append('_token', form.querySelector('[name=_token]').value);
            fd.append('batch', root.dataset.batch);
            fd.append('path', path);
            fd.append('chunked[file][]', id);
            var x = new XMLHttpRequest();
            x.open('POST', root.dataset.sort);
            x.setRequestHeader('Accept', 'application/json');
            x.onload = function () {
                var r = {};
                try { r = JSON.parse(x.responseText); } catch (e) {}
                if (x.status === 200 && r.ok) { done(r); return; }
                var msg = r.message || 'Could not read it (' + x.status + ').';
                if (r.errors) { msg = Object.values(r.errors)[0][0]; }
                done({ ok: false, message: msg });
            };
            x.onerror = function () { done({ ok: false, message: 'The upload stopped. Check the connection and try again.' }); };
            x.send(fd);
        });
    }

    async function uploadOne() {
        busy = true; draw(); bar.hidden = false;
        var total = queue.length, sent = 0, last = '';
        var allBytes = queue.reduce(function (a, f) { return a + f.size; }, 0), doneBytes = 0;
        var onBytes = function (n) { doneBytes += n; bar.firstElementChild.style.width = Math.round(doneBytes / Math.max(1, allBytes) * 100) + '%'; };
        note.textContent = ''; note.className = 'bf-note';
        while (queue.length) {
            var part = queue.slice(0, CHUNK);
            var r = await sendChunk(part, onBytes);
            if (!r.ok) { note.textContent = r.message + (sent ? ' ' + sent + ' of ' + total + ' file(s) were uploaded. The rest are still in the list.' : ''); note.className = 'bf-note bad'; break; }
            queue = queue.slice(part.length); sent += r.saved; last = r.message;
        }
        busy = false; draw();
        if (!queue.length) { note.textContent = sent + ' file(s) uploaded. ' + last.replace(/^Uploaded \d+ file\(s\) /, ''); bar.hidden = true; bar.firstElementChild.style.width = '0'; }
    }

    async function sortAll() {
        busy = true; draw(); bar.hidden = false;
        var files = queue.slice();
        queue = [];
        var allBytes = files.reduce(function (a, f) { return a + f.size; }, 0), doneBytes = 0;
        var onBytes = function (n) { doneBytes += n; bar.firstElementChild.style.width = Math.round(doneBytes / Math.max(1, allBytes) * 100) + '%'; };
        note.textContent = ''; note.className = 'bf-note';
        var failedAt = files.length;
        for (var i = 0; i < files.length; i++) {
            try {
                var id = await window.chunkedUpload(files[i], onBytes);
            } catch (err) {
                note.textContent = err.message; note.className = 'bf-note bad';
                failedAt = i;
                break;
            }
            var r = await postSort(id, pathOf(files[i]));
            if (!r.ok) { note.textContent = r.message; note.className = 'bf-note bad'; failedAt = i; break; }
            addRow(r);
        }
        if (failedAt < files.length) queue = files.slice(failedAt).concat(queue);
        busy = false; draw();
        bar.hidden = true; bar.firstElementChild.style.width = '0';
        if (!queue.length && placed.length) save.hidden = false;
    }

    go.addEventListener('click', async function () {
        if (!form.reportValidity()) return;
        if (oneMode()) { await uploadOne(); return; }
        await sortAll();
    });

    save.addEventListener('click', function () {
        if (!form.reportValidity()) return;
        var rows = document.querySelectorAll('#bfRows tr');
        var missing = null;
        rows.forEach(function (tr) { if (!missing && tr.querySelector('select').value === '') missing = tr.querySelector('.nm').textContent; });
        if (missing) { note.textContent = 'Pick where ' + missing + ' goes.'; note.className = 'bf-note bad'; return; }
        busy = true; draw(); save.disabled = true;
        var fd = new FormData(form);
        rows.forEach(function (tr, i) {
            fd.append('rows[' + i + '][id]', tr.dataset.id);
            fd.append('rows[' + i + '][page_key]', tr.querySelector('select').value);
        });
        var x = new XMLHttpRequest();
        x.open('POST', root.dataset.publish);
        x.setRequestHeader('Accept', 'application/json');
        x.onload = function () {
            busy = false; save.disabled = false; draw();
            var r = {};
            try { r = JSON.parse(x.responseText); } catch (e) {}
            if (x.status === 200 && r.ok) {
                note.textContent = r.message; note.className = 'bf-note';
                placed = []; queue = [];
                document.getElementById('bfRows').innerHTML = '';
                document.getElementById('bfPreview').hidden = true;
                save.hidden = true;
                draw();
                return;
            }
            var msg = r.message || 'Could not save (' + x.status + ').';
            if (r.errors) { msg = Object.values(r.errors)[0][0]; }
            note.textContent = msg; note.className = 'bf-note bad';
        };
        x.onerror = function () { busy = false; save.disabled = false; draw(); note.textContent = 'The upload stopped. Check the connection and try again.'; note.className = 'bf-note bad'; };
        x.send(fd);
    });

    applyMode();
})();
</script>
@endpush

@include('admin._chunked')
