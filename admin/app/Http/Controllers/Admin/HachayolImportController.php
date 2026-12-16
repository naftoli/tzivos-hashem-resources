<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\PageBlock;
use App\Models\Upload;
use App\Support\CurrentSite;
use App\Support\Hachayol\HachayolParser;
use App\Support\Hachayol\HachayolSite;
use App\Support\Hachayol\ImageText;
use App\Support\Hachayol\MassPlacement;
use App\Support\Hachayol\PdfTools;
use App\Support\Hachayol\PlacementMemory;
use App\Support\SiteUrl;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Mass Upload (its own button in the sidebar): one or more whole Hachayol PDFs (or a folder of them),
 * and a folder of mixed files that is sorted into issues and features before anything is saved.
 * Each whole PDF is read (issue, date, Parsha, the "Peek inside" contents list) and split into its features,
 * shown in a preview where everything can be changed, and only then put on the site.
 * The PDFs wait in storage/app/hachayol-import/<batch>/ until they are published or discarded.
 * Sorted files wait in storage/app/mass-upload/<user>-<batch>/ the same way.
 */
class HachayolImportController extends Controller
{
    /** The Mass Upload page: whole Hachayol PDFs, or a folder of mixed files */
    public function index()
    {
        $pages = PageBlock::with('page')->where('site_id', CurrentSite::id())->orderBy('page_id')->orderBy('position')->get()
            ->map(function (PageBlock $b) {
                $label = SiteUrl::label($b);
                if (preg_match('/^i(\d+)([a-z]+)$/', $b->block_key, $m) && isset(HachayolParser::FEATURES[$m[2]])) {
                    $label = 'Hachayol #'.$m[1].' · '.HachayolParser::FEATURES[$m[2]][0];
                }

                return ['key' => $b->block_key, 'label' => $label];
            })->values();

        return view('admin.hachayols.index', [
            'hachayolTools' => ['text' => PdfTools::hasText(), 'pictures' => PdfTools::hasPictures()],
            'perms' => app(UploadController::class)->formDefaults(null),   // the many-files form: who can see them
            'massPages' => $pages,
        ]);
    }

    /**
     * Read one file from a mixed folder (sent in small pieces) and say where it will go.
     * Nothing is published. The file waits in this batch until it is saved or discarded.
     */
    public function sortFile(Request $request)
    {
        $request->validate([
            'batch' => ['required', 'string', 'regex:/^[A-Za-z0-9]{16}$/'],
            'path' => ['required', 'string', 'max:500'],
            'file' => ['required', 'file', 'max:102400'],
        ], ['file.required' => 'Choose a file.', 'file.max' => 'That file is bigger than 100 MB.']);

        $path = $this->safePath((string) $request->input('path'));
        $file = $request->file('file');
        $name = basename($path);
        $dir = $this->massDir($request, (string) $request->input('batch'), true);
        $id = Str::lower(Str::random(10));
        $stored = $dir.'/'.$id.'.bin';
        File::copy($file->getRealPath(), $stored);

        $text = $this->readText($stored, $name);
        $place = MassPlacement::place($path, $text, $this->pageKeys(), PlacementMemory::forSite(CurrentSite::id()));
        file_put_contents($dir.'/'.$id.'.json', json_encode([
            'id' => $id,
            'path' => $path,
            'name' => $name,
            'mime' => $file->getClientMimeType(),
        ], JSON_UNESCAPED_UNICODE));

        return response()->json([
            'ok' => true,
            'id' => $id,
            'path' => $path,
            'issue' => $place['issue'],
            'feature' => $place['feature'],
            'page_key' => $place['page_key'],
            'sure' => $place['sure'],
            'feature_label' => $place['feature'] ? (HachayolParser::FEATURES[$place['feature']][0] ?? $place['feature']) : null,
        ]);
    }

    /** Save the checked list. A row still marked Not sure (no page chosen) is not saved. */
    public function publishFiles(Request $request, string $batch)
    {
        $dir = $this->massDir($request, $batch);
        $rows = array_values((array) $request->input('rows', []));
        if ($rows === []) {
            throw ValidationException::withMessages(['rows' => 'Nothing to save.']);
        }

        $keys = $this->pageKeys();
        $placed = [];
        $remember = [];
        foreach ($rows as $row) {
            $row = (array) $row;
            $id = (string) ($row['id'] ?? '');
            abort_unless(preg_match('/^[a-z0-9]{10}$/', $id), 404);
            $meta = json_decode((string) @file_get_contents($dir.'/'.$id.'.json'), true);
            $bin = $dir.'/'.$id.'.bin';
            if (! is_array($meta) || ! is_file($bin)) {
                throw ValidationException::withMessages(['rows' => 'A file in the list is missing. Sort the folder again.']);
            }
            $name = (string) ($meta['name'] ?? 'file');
            $pageKey = (string) ($row['page_key'] ?? '');
            if ($pageKey === '' || ! isset($keys[$pageKey])) {
                throw ValidationException::withMessages(['rows' => 'Pick where '.$name.' goes.']);
            }
            $text = $this->readText($bin, $name);
            $placed[] = [
                'file' => new UploadedFile($bin, $name, (string) ($meta['mime'] ?? null) ?: null, null, true),
                'page_url' => SiteUrl::forKey($pageKey),
                'name' => $name,
            ];
            $remember[] = ['path' => (string) ($meta['path'] ?? $name), 'page_key' => $pageKey, 'text' => $text];
        }

        $saved = app(UploadController::class)->saveOntoPages($request, $placed);
        foreach ($remember as $one) {
            $this->rememberChoice($one['path'], $one['page_key'], $one['text'], $keys);
        }
        File::deleteDirectory($dir);

        $status = Upload::approvalStatusFor($request->user()) === Upload::APPROVAL_PENDING
            ? "Uploaded {$saved} file(s). They will show on the site after an HQ admin approves them."
            : "Uploaded {$saved} file(s).";

        return response()->json(['ok' => true, 'saved' => $saved, 'message' => $status]);
    }

    public function discardFiles(Request $request, string $batch)
    {
        abort_unless(preg_match('/^[A-Za-z0-9]{16}$/', $batch), 404);
        $dir = storage_path('app/mass-upload/'.$request->user()->id.'-'.$batch);
        if (is_dir($dir)) {
            File::deleteDirectory($dir);
        }

        return response()->json(['ok' => true]);
    }

    /** Read one PDF (the page sends each file on its own, so big magazines don't hit the upload size limit together) */
    public function analyze(Request $request)
    {
        $request->validate([
            'batch' => ['required', 'string', 'regex:/^[A-Za-z0-9]{16}$/'],
            'pdf' => ['required', 'file', 'max:409600'],   // 400 MB
        ], ['pdf.required' => 'Choose a Hachayol PDF.', 'pdf.max' => 'That PDF is bigger than 400 MB.']);
        $file = $request->file('pdf');
        $name = basename(str_replace('\\', '/', $file->getClientOriginalName()));
        if (strtolower(pathinfo($name, PATHINFO_EXTENSION)) !== 'pdf') {
            return response()->json(['ok' => false, 'name' => $name, 'message' => 'Not a PDF.'], 422);
        }
        if (! PdfTools::hasText()) {
            return response()->json(['ok' => false, 'name' => $name, 'message' => PdfTools::MISSING_TEXT], 422);
        }

        $dir = $this->dir($request, $request->input('batch'), true);
        $id = Str::lower(Str::random(10));
        $pdf = $dir.'/'.$id.'.pdf';
        $file->move($dir, $id.'.pdf');
        try {
            $a = HachayolParser::file($pdf, $name);
        } catch (\Throwable $e) {
            File::delete($pdf);

            return response()->json(['ok' => false, 'name' => $name, 'message' => $e->getMessage()], 422);
        }

        $site = new HachayolSite(CurrentSite::id());
        $slot = $site->slotFor($a['parsha_hebrew'], $a['issue']);
        foreach ($a['sections'] as &$s) {
            $parts = $s['feature'] ? $site->featureParts($s['feature']) : null;
            $s['mission'] = $parts['mission'] ?? '';
            $s['recordings'] = $s['feature'] === 'niggun' ? $site->recordings($s['title']) : [];
            $s['text'] = HachayolSite::bodyText($s['body']);
            unset($s['body']);
        }
        unset($s);

        // small pictures of each section's first page, for the preview (when the picture tool is there)
        $thumbs = false;
        if (PdfTools::hasPictures()) {
            try {
                $pages = array_unique(array_merge([1], array_column($a['sections'], 'start')));
                foreach ($pages as $p) {
                    $made = PdfTools::pictures($pdf, $p, $p, $dir.'/'.$id.'-thumbs', 220);
                }
                $thumbs = true;
            } catch (\Throwable) {
                $thumbs = false;
            }
        }

        file_put_contents($dir.'/'.$id.'.json', json_encode([
            'id' => $id, 'name' => $name, 'size' => filesize($pdf), 'slot' => $slot, 'thumbs' => $thumbs, 'analysis' => $a,
        ], JSON_UNESCAPED_UNICODE));

        return response()->json(['ok' => true, 'name' => $name, 'issue' => $a['issue'], 'sections' => count($a['sections']),
            'warnings' => $a['warnings'], 'preview' => route('admin.hachayols.preview', $request->input('batch'))]);
    }

    /** The preview: every PDF read in this batch, each split into its sections, all editable */
    public function preview(Request $request, string $batch)
    {
        $dir = $this->dir($request, $batch);
        $site = new HachayolSite(CurrentSite::id());
        $slots = $site->slots();
        $items = [];
        foreach ($this->items($dir) as $item) {
            $item['parts'] = [];
            foreach (array_keys(HachayolParser::FEATURES) as $f) {
                $item['parts'][$f] = $site->featureParts($f);
            }
            $items[] = $item;
        }
        if ($items === []) {
            return redirect()->route('admin.hachayols')->with('status', 'Nothing is waiting to be published.');
        }

        return view('admin.hachayols.preview', [
            'batch' => $batch,
            'items' => $items,
            'slots' => $slots,
            'features' => HachayolParser::FEATURES,
            'canPicture' => PdfTools::hasPictures(),
        ]);
    }

    /** The small picture of a page, for the preview */
    public function thumb(Request $request, string $batch, string $id, int $page)
    {
        abort_unless(preg_match('/^[a-z0-9]{10}$/', $id), 404);
        $file = $this->dir($request, $batch).'/'.$id.'-thumbs/p'.$page.'.jpg';
        abort_unless(is_file($file), 404);

        return response()->file($file, ['Content-Type' => 'image/jpeg', 'Cache-Control' => 'private, max-age=3600']);
    }

    public function publish(Request $request, string $batch)
    {
        $dir = $this->dir($request, $batch);
        if (! PdfTools::hasPictures()) {
            return back()->withErrors(['pdf' => PdfTools::MISSING_PICTURES]);
        }
        $site = new HachayolSite(CurrentSite::id());
        $done = [];
        $errors = [];
        $form = (array) $request->input('issues', []);
        foreach ($this->items($dir) as $item) {
            $in = (array) ($form[$item['id']] ?? []);
            if (empty($in['on'])) {
                continue;
            }
            $pages = (int) $item['analysis']['pages'];
            $sections = [];
            foreach ($item['analysis']['sections'] as $i => $s) {
                $f = (array) ($in['sections'][$i] ?? []);
                $feature = (string) ($f['feature'] ?? '');
                if ($feature !== '' && ! isset(HachayolParser::FEATURES[$feature])) {
                    $feature = '';
                }
                $start = min(max(1, (int) ($f['start'] ?? $s['start'])), $pages);
                $end = min(max($start, (int) ($f['end'] ?? $s['end'])), $pages);
                $title = trim((string) ($f['title'] ?? $s['title']));
                // recordings: only the ones the site already has for this niggun
                $chips = [];
                if ($feature === 'niggun') {
                    $picked = (array) ($f['recordings'] ?? []);
                    foreach ($site->recordings($title) as $r) {
                        if (in_array($r['href'], $picked, true)) {
                            $chips[] = $r['html'];
                        }
                    }
                }
                $sections[] = [
                    'on' => ! empty($f['on']), 'feature' => $feature, 'label' => (string) ($s['label'] ?? ''), 'title' => $title,
                    'start' => $start, 'end' => $end, 'mission' => (string) ($f['mission'] ?? $s['mission'] ?? ''),
                    'body' => (string) ($f['text'] ?? $s['text'] ?? ''), 'recordings' => $chips,
                ];
            }
            $issue = ['issue' => trim((string) ($in['issue'] ?? '')), 'slot' => (string) ($in['slot'] ?? ''), 'parsha_name' => (string) ($in['parsha_name'] ?? ''),
                'date' => (string) ($in['date'] ?? ''), 'sections' => $sections];
            try {
                $done[] = $site->publish($issue, $dir.'/'.$item['id'].'.pdf', $request->user());
                $site = new HachayolSite(CurrentSite::id());   // the next issue sees this one
                File::delete([$dir.'/'.$item['id'].'.pdf', $dir.'/'.$item['id'].'.json']);
                File::deleteDirectory($dir.'/'.$item['id'].'-thumbs');
            } catch (\Throwable $e) {
                $errors[] = $e->getMessage();
            }
        }
        if ($done === [] && $errors === []) {
            return back()->withErrors(['pdf' => 'Tick at least one Hachayol to publish.']);
        }
        $msg = $done ? 'Published '.implode('; ', $done).'.' : '';
        if ($errors) {
            return redirect()->route('admin.hachayols.preview', $batch)->with('status', $msg)->withErrors(['pdf' => implode(' ', $errors)]);
        }
        File::deleteDirectory($dir);

        return redirect()->route('admin.hachayols')->with('status', $msg);
    }

    public function discard(Request $request, string $batch)
    {
        File::deleteDirectory($this->dir($request, $batch));

        return redirect()->route('admin.hachayols')->with('status', 'Discarded. Nothing was added to the site.');
    }

    /** @return list<array> the PDFs read in this batch, oldest first */
    private function items(string $dir): array
    {
        $items = [];
        foreach (glob($dir.'/*.json') ?: [] as $f) {
            $item = json_decode((string) file_get_contents($f), true);
            if (is_array($item) && is_file($dir.'/'.$item['id'].'.pdf')) {
                $item['mtime'] = filemtime($f);
                $items[] = $item;
            }
        }
        usort($items, fn ($a, $b) => [(int) ($a['analysis']['issue'] ?? 0), $a['mtime']] <=> [(int) ($b['analysis']['issue'] ?? 0), $b['mtime']]);

        return $items;
    }

    /** @param  array<string, true>  $pageKeys */
    private function rememberChoice(string $path, string $pageKey, string $text, array $pageKeys): void
    {
        $feature = null;
        $fixed = null;
        $issue = null;
        if (preg_match('/^i(\d{3,4})([a-z]+)$/', $pageKey, $m) && isset(HachayolParser::FEATURES[$m[2]])) {
            $feature = $m[2];
            $auto = MassPlacement::place($path, $text, $pageKeys, []);
            if ($auto['issue'] === null) {
                $issue = $m[1];
            }
        } else {
            $fixed = $pageKey;
        }
        PlacementMemory::remember(CurrentSite::id(), $path, $feature, $fixed, $issue);
    }

    /** @return array<string, true> */
    private function pageKeys(): array
    {
        return array_fill_keys(
            PageBlock::where('site_id', CurrentSite::id())->pluck('block_key')->all(),
            true
        );
    }

    /** Text inside the file: a PDF, a plain text file, or a picture when tesseract is already installed */
    private function readText(string $path, string $name): string
    {
        $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        try {
            if ($ext === 'pdf' && PdfTools::hasText()) {
                return implode("\f", PdfTools::pages($path));
            }
            if (in_array($ext, ['txt', 'text'], true) && is_file($path) && filesize($path) <= 2000000) {
                return (string) file_get_contents($path);
            }
            if (ImageText::reads($name)) {
                return ImageText::read($path) ?? '';
            }
        } catch (\Throwable) {
            return '';
        }

        return '';
    }

    private function safePath(string $path): string
    {
        $path = str_replace('\\', '/', $path);
        $path = (string) preg_replace('/[\x00-\x1F\x7F]/', '', $path);
        $parts = [];
        foreach (explode('/', $path) as $part) {
            $part = trim($part);
            if ($part === '' || $part === '.' || $part === '..') {
                continue;
            }
            $parts[] = $part;
        }

        return $parts === [] ? 'file' : implode('/', $parts);
    }

    /** This person's mixed-folder batch (a batch belongs to whoever started it) */
    private function massDir(Request $request, string $batch, bool $create = false): string
    {
        abort_unless(preg_match('/^[A-Za-z0-9]{16}$/', $batch), 404);
        $dir = storage_path('app/mass-upload/'.$request->user()->id.'-'.$batch);
        if ($create && ! is_dir($dir)) {
            mkdir($dir, 0775, true);
        }
        abort_unless(is_dir($dir), 404);

        return $dir;
    }

    /** This person's batch folder (a batch belongs to whoever started it) */
    private function dir(Request $request, string $batch, bool $create = false): string
    {
        abort_unless(preg_match('/^[A-Za-z0-9]{16}$/', $batch), 404);
        $dir = storage_path('app/hachayol-import/'.$request->user()->id.'-'.$batch);
        if ($create && ! is_dir($dir)) {
            mkdir($dir, 0775, true);
        }
        abort_unless(is_dir($dir), 404);

        return $dir;
    }
}
