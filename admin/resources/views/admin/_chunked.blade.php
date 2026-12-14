{{-- Big files in small pieces: no request goes over the server's upload size limit.
     window.chunkedUpload(file, onBytes) sends one file (1 MB pieces) and resolves with its id; the form then carries that id instead of the file.
     window.chunkedSend(form, onProgress) does that for every file in the form, then submits the form. --}}
@once
@push('scripts')
<script>
(function () {
    var PIECE = 1024 * 1024;
    var URL = @json(route('admin.uploads.chunk'));
    var TOKEN = @json(csrf_token());

    function newId() {
        var a = new Uint8Array(24), id = '';
        crypto.getRandomValues(a);
        a.forEach(function (b) { id += (b % 36).toString(36); });
        return id;
    }
    function sendPiece(id, file, i, total) {
        return new Promise(function (ok, bad) {
            var fd = new FormData();
            fd.append('_token', TOKEN);
            fd.append('id', id); fd.append('index', i); fd.append('total', total);
            fd.append('name', file.name); fd.append('type', file.type || '');
            fd.append('chunk', file.slice(i * PIECE, Math.min(file.size, (i + 1) * PIECE)), 'piece');
            var x = new XMLHttpRequest();
            x.open('POST', URL);
            x.setRequestHeader('Accept', 'application/json');
            x.onload = function () {
                if (x.status === 200) { ok(); return; }
                var r = {};
                try { r = JSON.parse(x.responseText); } catch (e) {}
                var msg = r.message || 'Could not upload (' + x.status + ').';
                if (r.errors) { msg = Object.values(r.errors)[0][0]; }
                if (x.status === 419) { msg = 'This page expired. Reload it and try again.'; }
                bad({ retry: x.status >= 500, message: msg });
            };
            x.onerror = function () { bad({ retry: true, message: 'The upload stopped. Check the connection and try again.' }); };
            x.send(fd);
        });
    }
    async function pieceWithRetry(id, file, i, total) {
        for (var tries = 0; ; tries++) {
            try { return await sendPiece(id, file, i, total); }
            catch (e) { if (!e.retry || tries >= 2) throw new Error(e.message); }
        }
    }

    window.chunkedUpload = async function (file, onBytes) {
        var id = newId();
        var total = Math.max(1, Math.ceil(file.size / PIECE));
        for (var i = 0; i < total; i++) {
            await pieceWithRetry(id, file, i, total);
            if (onBytes) onBytes(Math.min(file.size, (i + 1) * PIECE) - i * PIECE);
        }
        return id;
    };

    window.chunkedSend = async function (form, onProgress) {
        var jobs = [], bytes = 0, done = 0;
        form.querySelectorAll('input[type=file][name]').forEach(function (input) {
            Array.prototype.forEach.call(input.files, function (f) { jobs.push({ input: input, file: f }); bytes += f.size; });
        });
        var added = [];
        try {
            for (var j = 0; j < jobs.length; j++) {
                var id = await window.chunkedUpload(jobs[j].file, function (n) { done += n; if (onProgress) onProgress(bytes ? done / bytes : 1); });
                var h = document.createElement('input');
                h.type = 'hidden'; h.name = 'chunked[' + jobs[j].input.name.replace(/\[\]$/, '') + '][]'; h.value = id;
                form.appendChild(h); added.push(h);
            }
        } catch (e) {
            added.forEach(function (h) { h.remove(); });
            throw e;
        }
        // the form carries the ids, not the files
        form.querySelectorAll('input[type=file][name]').forEach(function (input) { if (input.files.length) input.disabled = true; });
        form.submit();
    };
})();
</script>
@endpush
@endonce
