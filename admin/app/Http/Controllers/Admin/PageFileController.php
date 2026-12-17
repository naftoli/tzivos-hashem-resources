<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Page;
use App\Models\PageBlock;
use App\Models\PageFileRule;
use App\Models\Upload;
use App\Services\PageFileLinker;
use App\Support\AccessForm;
use App\Support\PageFileRules;
use App\Support\PageFiles;
use App\Support\UploadFiles;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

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
        $rule = PageFileRules::find($block, $ref);
        $rule->fill(AccessForm::read($request, $this->hasDownload($block, $ref)));
        $rule->updated_by = $request->user()->id;
        $rule->save();   // kept even with everything ticked, so it can open up what a broader setting limits

        return back()->with('status', 'Saved '.$this->name($block, $ref).'.');
    }

    /** Back to the broader settings (Files dashboard) for this file. A removed file stays removed. */
    public function clear(Request $request, Page $page, PageBlock $block)
    {
        $ref = $this->ref($request, $page, $block);
        $rule = PageFileRules::find($block, $ref);
        if ($rule->exists) {
            $clear = ['roles' => null, 'download_roles' => null, 'starts_at' => null, 'ends_at' => null];
            if (AccessForm::storesEnteredAs()) {
                $clear['starts_entered_as'] = null;
                $clear['ends_entered_as'] = null;
            }
            $rule->fill($clear)->save();
            PageFileRules::dropIfPlain($rule);
        }

        return back()->with('status', 'Cleared the setting for '.$this->name($block, $ref).'.');
    }

    public function remove(Request $request, Page $page, PageBlock $block)
    {
        $ref = $this->ref($request, $page, $block);
        PageFileRules::remove($block, $ref, $request->user()->id);

        return back()->with('status', 'Removed '.$this->name($block, $ref).' from the site. You can restore it here.');
    }

    public function restore(Request $request, Page $page, PageBlock $block)
    {
        $ref = $this->ref($request, $page, $block);
        PageFileRules::restore($block, $ref, $request->user()->id);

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
            'file_type' => UploadFiles::fileType(),
        ] + UploadFiles::manyFiles(), UploadFiles::fileTypeMessages() + [
            'files.required' => 'Choose a file.',
            'files.min' => 'Choose a file.',
        ]);

        $rows = UploadFiles::everyone();
        $saved = 0;

        DB::transaction(function () use ($request, $block, $rows, &$saved) {
            foreach ($request->file('files') as $file) {
                UploadFiles::keepOnBlock($file, $block, $request->user(), $rows, $request->input('file_type'));
                $saved++;
            }
        });

        $status = UploadFiles::uploadedNotice($request->user(), $saved);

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
            $field => UploadFiles::pictureOrPdf($picture),
        ], [
            'mode.required' => 'Choose Replace or Add.',
            'mode.in' => 'Choose Replace or Add.',
        ] + UploadFiles::pdfMessages() + UploadFiles::pictureMessages());

        [$old, $ref, $rule] = $this->replaceTarget($request, $page, $block);
        $file = $request->file($field);
        $name = UploadFiles::clientName($file->getClientOriginalName());
        $replace = $request->input('mode') === 'replace';

        DB::transaction(function () use ($request, $block, $file, $replace, $old, $ref, $rule, $links) {
            $upload = UploadFiles::keepOnBlock(
                $file,
                $block,
                $request->user(),
                UploadFiles::sameViewers($old, $rule),
                $old?->file_type,
            );
            if (! $replace) {
                return;
            }
            if ($old) {
                UploadFiles::retire($old, $request->user()->id, true);

                return;
            }
            UploadFiles::retirePageLink($block, $ref, $request->user()->id, $links, $upload);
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

    /**
     * The uploaded file, or the page's own link, that a new PDF or picture is being put in place of.
     *
     * @return array{0: ?Upload, 1: ?string, 2: ?PageFileRule}
     */
    private function replaceTarget(Request $request, Page $page, PageBlock $block): array
    {
        if ($request->filled('upload')) {
            return [UploadFiles::onBlock($block, (int) $request->input('upload')), null, null];
        }
        $ref = $this->ref($request, $page, $block);

        return [null, $ref, PageFileRule::where('page_block_id', $block->id)->where('ref', $ref)->first()];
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

        return $old !== null && UploadFiles::isPicture($old);
    }

    /** @return array<string, string> picture id => /resources/assets/img/... */
    private function pictureMap(): array
    {
        $file = public_path('site-preview/IMG.json');

        return is_file($file) ? (array) json_decode((string) file_get_contents($file), true) : [];
    }
}
