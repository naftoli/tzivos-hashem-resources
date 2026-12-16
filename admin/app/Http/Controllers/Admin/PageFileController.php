<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Page;
use App\Models\PageBlock;
use App\Models\PageFileRule;
use App\Models\Upload;
use App\Services\PageFileLinker;
use App\Support\AccessForm;
use App\Support\PageFiles;
use App\Support\SiteUrl;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** Site pages › a part › Files: add files to this part, remove (and restore) the part's own files, choose who can see them, and put a new PDF or picture in the place of one (or beside it). */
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
            $clear = ['roles' => null, 'download_roles' => null, 'starts_at' => null, 'ends_at' => null];
            if (AccessForm::storesEnteredAs()) {
                $clear['starts_entered_as'] = null;
                $clear['ends_entered_as'] = null;
            }
            $rule->fill($clear)->save();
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
     * Add one or more new files to this part. Same files as Upload files (any kind, up to 100 MB each),
     * sent in small pieces when they are big. They are attached to this part and show on the site the same way.
     * A new file is open to every level, like a file of the part that has no own setting. Change that from Edit.
     */
    public function store(Request $request, Page $page, PageBlock $block)
    {
        abort_unless($block->page_id === $page->id, 404);
        $request->validate([
            'file_type' => ['required', 'string', Rule::in(array_keys(Upload::TYPES))],
            'files' => ['required', 'array', 'min:1'],
            'files.*' => ['file', 'max:102400'],   // 100 MB each, like Upload files
        ], [
            'file_type.required' => 'Choose the file type.',
            'file_type.in' => 'Choose the file type.',
            'files.required' => 'Choose a file.',
            'files.min' => 'Choose a file.',
        ]);

        $rows = $this->everyoneRows();
        $saved = 0;

        DB::transaction(function () use ($request, $block, $rows, &$saved) {
            foreach ($request->file('files') as $file) {
                $name = basename(str_replace('\\', '/', $file->getClientOriginalName()));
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
                    'file_type' => $request->input('file_type'),
                    'approval_status' => Upload::approvalStatusFor($request->user()),
                ]);
                $upload->permissions()->createMany($rows);
                $saved++;
            }
        });

        $status = "Uploaded {$saved} file(s).";
        if (Upload::approvalStatusFor($request->user()) === Upload::APPROVAL_PENDING) {
            $status .= ' They will show on the site after an HQ admin approves them.';
        }

        return back()->with('status', $status);
    }

    /**
     * A new PDF or picture for an existing one of this part: Replace takes the old one off the site and puts the new one in its place;
     * Add keeps the old one and puts the new one beside it. The old one is the part's own link or picture (ref) or one of its uploaded files (upload).
     * Replaced files are not erased: a link or picture comes back with Restore on this page, an uploaded file from Deleted on Upload files.
     */
    public function replace(Request $request, Page $page, PageBlock $block, PageFileLinker $links)
    {
        abort_unless($block->page_id === $page->id, 404);
        $picture = $this->replacingPicture($request, $block);
        $field = $picture ? 'image' : 'pdf';
        $request->validate([
            'mode' => ['required', 'in:replace,add'],
            $field => ['required', 'file', 'mimes:'.($picture ? 'jpg,jpeg,png,gif,webp' : 'pdf'), 'max:102400'],   // 100 MB, like Upload files
        ], [
            'mode.required' => 'Choose Replace or Add.',
            'mode.in' => 'Choose Replace or Add.',
            'pdf.required' => 'Choose a PDF.',
            'pdf.mimes' => 'Choose a PDF.',
            'pdf.max' => 'That PDF is bigger than 100 MB.',
            'image.required' => 'Choose a picture.',
            'image.mimes' => 'Choose a picture.',
            'image.max' => 'That picture is bigger than 100 MB.',
        ]);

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

        $file = $request->file($field);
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
                        'starts_at' => $rule?->starts_at, 'ends_at' => $rule?->ends_at] + AccessForm::uploadWindow($rule);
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
            // a link or picture of the page: take it off the site; an uploaded file with the same name behind a link goes too
            $this->rule($block, $ref)->fill(['removed' => true, 'updated_by' => $request->user()->id])->save();
            if (is_string($ref) && str_starts_with($ref, 'link:')) {
                $behind = $links->uploadFor(substr($ref, 5), Upload::where('site_id', $block->site_id)->where('id', '!=', $upload->id)->get());
                if ($behind) {
                    $behind->forceFill(['deleted_by' => $request->user()->id, 'deleted_by_admin' => true])->save();
                    $behind->delete();
                }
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

    /** Open to every level, always. HQ admin is included the same way Upload files does it. */
    private function everyoneRows(): array
    {
        $rows = [['role' => 'hq_admin', 'mode' => 'always']];
        foreach (array_keys(AccessForm::levels()) as $role) {
            $rows[] = ['role' => $role, 'mode' => 'always'];
        }

        return $rows;
    }

    /** The thing being replaced is a picture (a page picture, or an uploaded picture). A PDF stays a PDF. */
    private function replacingPicture(Request $request, PageBlock $block): bool
    {
        if (str_starts_with((string) $request->input('ref'), 'img:')) {
            return true;
        }
        if (! $request->filled('upload')) {
            return false;
        }
        $old = Upload::where('site_id', $block->site_id)->whereKey((int) $request->input('upload'))->first();

        return $old !== null && $this->uploadIsPicture($old);
    }

    private function uploadIsPicture(Upload $upload): bool
    {
        if (preg_match('/\.pdf$/i', $upload->original_name)) {
            return false;
        }
        $ext = strtolower(pathinfo($upload->original_name, PATHINFO_EXTENSION));

        return str_starts_with(strtolower((string) $upload->mime_type), 'image/')
            || in_array($ext, ['jpg', 'jpeg', 'png', 'gif', 'webp'], true);
    }

    /** @return array<string, string> picture id => /resources/assets/img/... */
    private function pictureMap(): array
    {
        $file = public_path('site-preview/IMG.json');

        return is_file($file) ? (array) json_decode((string) file_get_contents($file), true) : [];
    }
}
