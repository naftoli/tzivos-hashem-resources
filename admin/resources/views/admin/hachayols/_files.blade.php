{{-- Upload Full Hachayols › Many files for one feature: a folder or lots of files (pictures, split-up files, ...), all saved
     for the one page or feature chosen here, the same as Upload files. Needs $perms. --}}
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
</style>
@endpush

<div class="card bf" id="bf">
    <div class="card-head"><h2>Many files for one feature</h2></div>
    <div class="card-body">
        <p style="margin:0 0 16px;color:#5e6278;font-size:13px;line-height:1.6;max-width:760px">Not a whole Hachayol? Add a folder or lots of files at once (pictures, split-up files, many files of one feature). They all go to the page or feature you choose here, and are saved like files added on Upload files.</p>
        <form method="POST" action="{{ route('admin.uploads.store') }}" enctype="multipart/form-data" id="bfForm" style="max-width:900px">
            @csrf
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
                <div class="bf-note" id="bfNote" aria-live="polite"></div>
            </div>
            <button type="button" class="btn" id="bfGo" disabled>Upload</button>
        </form>
    </div>
</div>

@push('scripts')
<script>
(function () {
    var form = document.getElementById('bfForm');
    if (!form) return;
    var queue = [], busy = false;
    var CHUNK = 10;   // files saved together in one request (each file is sent in small pieces first)
    var note = document.getElementById('bfNote'), bar = document.getElementById('bfBar'), go = document.getElementById('bfGo');

    function size(n) { return n > 1048576 ? (n / 1048576).toFixed(1) + ' MB' : Math.max(1, Math.round(n / 1024)) + ' KB'; }
    function draw() {
        var total = queue.reduce(function (a, f) { return a + f.size; }, 0);
        document.getElementById('bfList').hidden = !queue.length;
        document.getElementById('bfCount').textContent = queue.length + ' file(s) · ' + size(total);
        go.disabled = busy || !queue.length;
    }
    function add(files) {
        Array.prototype.forEach.call(files, function (f) {
            if (f.name === '.DS_Store' || f.name === 'Thumbs.db') return;
            if (queue.some(function (q) { return q.name === f.name && q.size === f.size && q.lastModified === f.lastModified; })) return;
            queue.push(f);
        });
        queue.sort(function (a, b) { return (a.webkitRelativePath || a.name).localeCompare(b.webkitRelativePath || b.name, undefined, { numeric: true }); });
        note.textContent = ''; note.className = 'bf-note';
        draw();
    }
    ['bfFiles', 'bfFolder'].forEach(function (id) {
        var input = document.getElementById(id);
        input.addEventListener('change', function () { add(input.files); input.value = ''; });
    });
    document.getElementById('bfClear').addEventListener('click', function () { if (!busy) { queue = []; note.textContent = ''; draw(); } });

    // drag and drop: files, or whole folders
    var drop = document.getElementById('bfDrop');
    function walk(entry) {
        return new Promise(function (done) {
            if (entry.isFile) {
                entry.file(function (f) { done([f]); }, function () { done([]); });
            } else if (entry.isDirectory) {
                var reader = entry.createReader(), all = [];
                (function more() {
                    reader.readEntries(function (list) {
                        if (!list.length) { Promise.all(all.map(walk)).then(function (r) { done([].concat.apply([], r)); }); }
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
            Promise.all(entries.map(walk)).then(function (r) { add([].concat.apply([], r)); });
        } else { add(e.dataTransfer.files); }
    });

    // Each file goes in small pieces first (no request over the server's size limit); then the form is saved with their ids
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
    go.addEventListener('click', async function () {
        if (!form.reportValidity()) return;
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
    });
})();
</script>
@endpush

@include('admin._chunked')
