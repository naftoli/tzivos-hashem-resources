@extends('layouts.admin')

@section('title', 'Niggunim | Resources Admin')
@section('page-title', 'Niggunim')

@push('head')
    <style>
        .niggun { margin: 0 0 22px; }
        .niggun h3 { margin: 0; font-size: 15px; color: #181c32; }
        .niggun .issue { color: #7e8299; font-size: 12px; font-weight: 500; margin-top: 2px; }
        .fpath { color: #7e8299; font-size: 12px; word-break: break-all; }
        tr.removed td { opacity: .55; }
        tr.removed td.acts, tr.removed td.st { opacity: 1; }
        .act.red { background: #ffe2e5; color: #d1213d; width: auto; padding: 0 10px; font: inherit; font-size: 12px; font-weight: 600; border: 0; cursor: pointer; }
        .act.blue-text { background: #e1f0ff; color: var(--blue); width: auto; padding: 0 10px; font: inherit; font-size: 12px; font-weight: 600; border: 0; cursor: pointer; }
        .pdf-swap { display: inline-block; margin: 0 6px 0 0; }
        .pdf-swap input[type=file] { display: none; }
        .pdf-swap label.act { display: inline-flex; align-items: center; height: 28px; border-radius: 6px; cursor: pointer; }
        .up-note { color: #5e6278; font-size: 12px; margin-left: 4px; }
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
            <h2>Niggunim</h2>
            @if ($years !== [])
                <div class="tabs">
                    @foreach ($years as $y)
                        <a class="@if ($selected === $y['key']) on @endif" href="{{ route('admin.niggunim', ['year' => $y['key']]) }}">{{ $y['label'] }} ({{ $y['count'] }})</a>
                    @endforeach
                </div>
            @endif
        </div>
        <div class="card-body">
            @if ($years === [])
                <p class="muted" style="margin:0">This site has no niggunim.</p>
            @elseif (! $selected)
                <p class="muted" style="margin:0">
                    @if ($missing)
                        There are no niggunim for {{ $missing === 'unknown' ? 'Year unknown' : $missing }}.
                    @else
                        Pick a year to see the niggunim from that year.
                    @endif
                </p>
            @else
                @php $current = collect($years)->firstWhere('key', $selected); @endphp
                <p style="margin:0 0 18px">
                    <b>{{ $current['label'] }}</b>
                    <span class="muted">· {{ $current['count'] === 1 ? '1 niggun' : $current['count'].' niggunim' }}</span>
                </p>
                @if ($selected === 'unknown')
                    <p style="margin:-8px 0 18px">These niggunim are listed here because their Hachayol issue has no single Hebrew year on its date.</p>
                @endif

                @forelse ($niggunim as $niggun)
                    <div class="niggun" id="niggun-{{ $niggun['key'] }}">
                        <h3>{{ $niggun['title'] }}</h3>
                        <div class="issue">{{ $niggun['issue_label'] }}</div>
                        <table class="tbl">
                            <thead><tr><th>File</th><th>Status</th><th class="num"></th></tr></thead>
                            <tbody>
                            @forelse ($niggun['files'] as $file)
                                <tr class="row @if ($file['removed']) removed @endif">
                                    <td>
                                        <div class="fname" style="font-weight:600;color:#181c32">{{ $file['label'] }}</div>
                                        <div class="fpath">{{ $file['path'] }}</div>
                                    </td>
                                    <td class="st">
                                        @if ($file['removed'])
                                            <span class="pill red">{{ $file['kind'] === 'upload' ? 'Deleted' : 'Removed' }}</span>
                                        @else
                                            <span class="pill">On the site</span>
                                        @endif
                                    </td>
                                    <td class="acts">
                                        @if ($file['can_restore'])
                                            <form method="POST" action="{{ route('admin.niggunim.restore') }}" style="margin:0">
                                                @csrf
                                                <input type="hidden" name="year" value="{{ $selected }}">
                                                <input type="hidden" name="block" value="{{ $niggun['key'] }}">
                                                @if ($file['kind'] === 'upload')
                                                    <input type="hidden" name="upload" value="{{ $file['upload_id'] }}">
                                                @else
                                                    <input type="hidden" name="ref" value="{{ $file['ref'] }}">
                                                @endif
                                                <button class="act blue-text" type="submit">Restore</button>
                                            </form>
                                        @else
                                            @if (! $file['removed'])
                                                <form method="POST" action="{{ route('admin.niggunim.replace') }}" enctype="multipart/form-data" class="pdf-swap" data-replace data-name="{{ $file['label'] }}">
                                                    @csrf
                                                    <input type="hidden" name="year" value="{{ $selected }}">
                                                    <input type="hidden" name="block" value="{{ $niggun['key'] }}">
                                                    @if ($file['kind'] === 'upload')
                                                        <input type="hidden" name="upload" value="{{ $file['upload_id'] }}">
                                                    @else
                                                        <input type="hidden" name="ref" value="{{ $file['ref'] }}">
                                                    @endif
                                                    <label class="act blue-text">Replace<input type="file" name="file" accept=".pdf,.mp3,.mp4,.m4a,.wav,.ogg,.aac,.mov,.m4v,.webm,audio/*,video/*,application/pdf"></label>
                                                    <span class="up-note" data-progress hidden></span>
                                                </form>
                                            @endif
                                            @if ($file['can_delete'])
                                                <form method="POST" action="{{ route('admin.niggunim.remove') }}" style="display:inline;margin:0" data-confirm="Delete {{ $file['label'] }} from {{ $niggun['title'] }}? It will be gone for everyone until you restore it.">
                                                    @csrf
                                                    <input type="hidden" name="year" value="{{ $selected }}">
                                                    <input type="hidden" name="block" value="{{ $niggun['key'] }}">
                                                    @if ($file['kind'] === 'upload')
                                                        <input type="hidden" name="upload" value="{{ $file['upload_id'] }}">
                                                    @else
                                                        <input type="hidden" name="ref" value="{{ $file['ref'] }}">
                                                    @endif
                                                    <button class="act red" type="submit">Delete</button>
                                                </form>
                                            @endif
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="3" class="empty">This niggun has no audio, video, or PDF.</td></tr>
                            @endforelse
                            </tbody>
                        </table>
                    </div>
                @empty
                    <p class="muted" style="margin:0">No niggunim for {{ $current['label'] }}.</p>
                @endforelse
            @endif
        </div>
    </div>

    <script>
    (function () {
        document.querySelectorAll('form[data-confirm]').forEach(function (f) {
            f.addEventListener('submit', function (e) { if (!confirm(f.dataset.confirm)) e.preventDefault(); });
        });
        document.querySelectorAll('form[data-replace] input[type=file]').forEach(function (inp) {
            inp.addEventListener('change', function () {
                if (!inp.files.length) return;
                var form = inp.closest('form');
                var next = inp.files[0].name;
                if (!confirm('Replace ' + form.dataset.name + ' with ' + next + '?')) { inp.value = ''; return; }
                var out = form.querySelector('[data-progress]');
                out.hidden = false; out.style.color = '#5e6278'; out.textContent = 'Uploading… 0%';
                window.chunkedSend(form, function (p) { out.textContent = 'Uploading… ' + Math.round(p * 100) + '%'; }).catch(function (err) {
                    out.style.color = '#d1213d'; out.textContent = err.message; inp.value = '';
                });
            });
        });
    })();
    </script>
    @include('admin._chunked')
@endsection
