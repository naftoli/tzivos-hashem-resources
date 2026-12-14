<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Page;
use App\Models\PageBlock;
use App\Models\PageFileRule;
use App\Models\Upload;
use App\Support\AccessForm;
use App\Support\PageFiles;
use App\Services\PageFileLinker;
use App\Support\SiteUrl;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Site pages › a part › Files: remove (and restore) the part's own files, choose who can see them, and put a new PDF in the place of one (or beside it). */
class PageFileController extends Controller
{
    public function index(Page $page, PageBlock $block)
    {
        abort_unless($block->page_id === $page->id, 404);
        $rules = $block->fileRules()->with('editor')->get()->keyBy('ref');
        $pictures = $this->pictureMap();
        $files = array_map(function ($f) use ($rules, $pictures) {
            $f['rule'] = $rules[$f['ref']] ?? null;
            $f['thumb'] = $f['kind'] === 'image' && isset($pictures[$f['path']]) ? 'https://tzivoshashem.com'.$pictures[$f['path']] : null;

            return $f;
        }, PageFiles::list($block->html));
        $uploads = Upload::where('site_id', $block->site_id)
            ->where(fn ($q) => $q->where('page_block_id', $block->id)->orWhere('page_key', $block->block_key))
            ->orderBy('id')->get();

        return view('admin.pages.files', [
            'page' => $page,
            'block' => $block,
            'files' => $files,
            'uploads' => $uploads,
            'levels' => AccessForm::levels(),
        ]);
    }

    /** Save who can see (and download, and when) one file */
    public function update(Request $request, Page $page, PageBlock $block)
    {
        $ref = $this->ref($request, $page, $block);
        $rule = $this->rule($block, $ref);
        $rule->fill(AccessForm::read($request, $this->hasDownload($block, $ref)));
        $rule->updated_by = $request->user()->id;
        $rule->save();   // kept even with everything ticked, so it can open up what a broader setting limits

        return back()->with('status', 'Saved '.$this->name($block, $ref).'.');
    }

    /** Back to the broader settings (Files dashboard) for this file. A removed file stays removed. */
    public function clear(Request $request, Page $page, PageBlock $block)
    {
        $ref = $this->ref($request, $page, $block);
        $rule = $this->rule($block, $ref);
        if ($rule->exists) {
            $rule->fill(['roles' => null, 'download_roles' => null, 'starts_at' => null, 'ends_at' => null])->save();
            $this->dropIfPlain($rule);
        }

        return back()->with('status', 'Cleared the setting for '.$this->name($block, $ref).'.');
    }

    public function remove(Request $request, Page $page, PageBlock $block)
    {
        $ref = $this->ref($request, $page, $block);
        $this->rule($block, $ref)->fill(['removed' => true, 'updated_by' => $request->user()->id])->save();

        return back()->with('status', 'Removed '.$this->name($block, $ref).' from the site. You can restore it here.');
    }

    public function restore(Request $request, Page $page, PageBlock $block)
    {
        $ref = $this->ref($request, $page, $block);
        $rule = $this->rule($block, $ref);
        $rule->fill(['removed' => false, 'updated_by' => $request->user()->id])->save();
        $this->dropIfPlain($rule);

        return back()->with('status', 'Restored '.$this->name($block, $ref).'.');
    }

    /**
     * A new PDF for an existing PDF of this part: Replace takes the old one off the site and puts the new one in its place;
     * Add keeps the old one and puts the new one beside it. The old PDF is the part's own link (ref) or one of its uploaded files (upload).
     * Replaced files are not erased: a link comes back with Restore on this page, an uploaded file from Deleted on Upload files.
     */
    public function replace(Request $request, Page $page, PageBlock $block, PageFileLinker $links)
    {
        abort_unless($block->page_id === $page->id, 404);
        $request->validate([
            'mode' => ['required', 'in:replace,add'],
            'pdf' => ['required', 'file', 'mimes:pdf', 'max:102400'],   // 100 MB, like Upload files
        ], ['mode.required' => 'Choose Replace or Add.', 'mode.in' => 'Choose Replace or Add.', 'pdf.required' => 'Choose a PDF.', 'pdf.mimes' => 'Choose a PDF.', 'pdf.max' => 'That PDF is bigger than 100 MB.']);

        $old = null;       // the uploaded file being replaced or added to
        $rule = null;      // the part's own link being replaced or added to
        $ref = null;
        if ($request->filled('upload')) {
            $old = Upload::where('site_id', $block->site_id)->whereKey((int) $request->input('upload'))
                ->where(fn ($q) => $q->where('page_block_id', $block->id)->orWhere('page_key', $block->block_key))->firstOrFail();
        } else {
            $ref = $this->ref($request, $page, $block);
            $rule = PageFileRule::where('page_block_id', $block->id)->where('ref', $ref)->first();
        }

        $file = $request->file('pdf');
        $name = basename(str_replace('\\', '/', $file->getClientOriginalName()));
        $replace = $request->input('mode') === 'replace';

        DB::transaction(function () use ($request, $block, $file, $name, $replace, $old, $ref, $rule, $links) {
            // who can see the new PDF: the same as the old one
            $rows = [['role' => 'hq_admin', 'mode' => 'always']];
            if ($old) {
                foreach ($old->permissions as $p) {
                    if ($p->role !== 'hq_admin') {
                        $rows[] = $p->only(['role', 'mode', 'starts_at', 'ends_at', 'start_entered_as', 'end_entered_as', 'start_hebrew', 'end_hebrew']);
                    }
                }
            } else {
                $roles = $rule?->roles ?? array_keys(AccessForm::levels());
                foreach ($roles as $role) {
                    $rows[] = ['role' => $role, 'mode' => $rule && ($rule->starts_at || $rule->ends_at)
                        ? ($rule->starts_at && $rule->ends_at ? 'limited' : ($rule->starts_at ? 'start' : 'end')) : 'always',
                        'starts_at' => $rule?->starts_at, 'ends_at' => $rule?->ends_at];
                }
            }

            $stored = $file->storeAs('uploads/'.$block->block_key, Str::random(8).'-'.$name, 'public');
            $upload = Upload::create([
                'site_id' => $block->site_id,
                'original_name' => $name,
                'stored_path' => $stored,
                'size' => $file->getSize(),
                'mime_type' => $file->getClientMimeType(),
                'page_url' => SiteUrl::forKey($block->block_key),
                'page_key' => $block->block_key,
                'page_block_id' => $block->id,
                'uploaded_by' => $request->user()->id,
                'file_type' => $old?->file_type,
                'approval_status' => Upload::approvalStatusFor($request->user()),
            ]);
            $upload->permissions()->createMany($rows);

            if (! $replace) {
                return;
            }
            if ($old) {
                $old->forceFill(['deleted_by' => $request->user()->id, 'deleted_by_admin' => true])->save();
                $old->delete();

                return;
            }
            // a link of the page: take it off the site; an uploaded file with the same name behind it goes too
            $this->rule($block, $ref)->fill(['removed' => true, 'updated_by' => $request->user()->id])->save();
            $behind = $links->uploadFor(substr($ref, 5), Upload::where('site_id', $block->site_id)->where('id', '!=', $upload->id)->get());
            if ($behind) {
                $behind->forceFill(['deleted_by' => $request->user()->id, 'deleted_by_admin' => true])->save();
                $behind->delete();
            }
        });

        return back()->with('status', ($replace ? 'Replaced it with ' : 'Added ').$name.($replace ? '.' : ' beside it.'));
    }

    private function ref(Request $request, Page $page, PageBlock $block): string
    {
        abort_unless($block->page_id === $page->id, 404);
        $ref = (string) $request->input('ref');
        abort_unless(in_array($ref, array_column(PageFiles::list($block->html), 'ref'), true), 404);

        return $ref;
    }

    private function rule(PageBlock $block, string $ref): PageFileRule
    {
        return PageFileRule::firstOrNew(['page_block_id' => $block->id, 'ref' => $ref]);
    }

    /** Back to normal (on the site, everyone): no setting left to keep */
    private function dropIfPlain(PageFileRule $rule): void
    {
        if ($rule->exists && $rule->isPlain()) {
            $rule->delete();
        }
    }

    private function hasDownload(PageBlock $block, string $ref): bool
    {
        foreach (PageFiles::list($block->html) as $f) {
            if ($f['ref'] === $ref) {
                return ! empty($f['download']);
            }
        }

        return false;
    }

    private function name(PageBlock $block, string $ref): string
    {
        foreach (PageFiles::list($block->html) as $f) {
            if ($f['ref'] === $ref) {
                return $f['kind'] === 'image' ? 'the picture' : basename($f['path']);
            }
        }

        return 'the file';
    }

    /** @return array<string, string> picture id => /resources/assets/img/... */
    private function pictureMap(): array
    {
        $file = public_path('site-preview/IMG.json');

        return is_file($file) ? (array) json_decode((string) file_get_contents($file), true) : [];
    }
}
