<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\PageBlock;
use App\Models\PageFileRule;
use App\Models\Upload;
use App\Services\PageFileLinker;
use App\Support\CurrentSite;
use App\Support\Niggunim;
use App\Support\PageFileRules;
use App\Support\PageFiles;
use App\Support\UploadFiles;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/** Niggunim by the Hebrew year of their Hachayol issue. Delete (restorable) and Replace, for HQ admin and HQ staff. */
class NiggunimController extends Controller
{
    public function index(Request $request)
    {
        return view('admin.niggunim.index', Niggunim::forSite(CurrentSite::id(), $this->yearKey($request->query('year')), $request->user()));
    }

    /** Take one niggun file off the site. A link comes back with Restore here; an uploaded file does too, for whoever may restore it. */
    public function remove(Request $request)
    {
        $block = $this->niggun($request);
        if ($request->filled('upload')) {
            $upload = $this->upload($request, $block);
            if (! $upload->canBeDeletedBy($request->user())) {
                abort(response()->view('errors.access-denied', ['message' => "You don't have access to delete this file."], 403));
            }
            $name = $upload->original_name;
            UploadFiles::retire($upload, $request->user()->id, $request->user()->isHQAdmin());

            return $this->back($request, 'Deleted '.$name.'. You can restore it here.');
        }

        $ref = $this->ref($request, $block);
        PageFileRules::remove($block, $ref, $request->user()->id);

        return $this->back($request, 'Deleted '.$this->name($block, $ref).'. You can restore it here.');
    }

    public function restore(Request $request)
    {
        $block = $this->niggun($request);
        if ($request->filled('upload')) {
            $upload = $this->upload($request, $block, true);
            abort_unless($upload->trashed(), 404);
            if (! $upload->canBeRestoredBy($request->user())) {
                abort(response()->view('errors.access-denied', ['message' => "You don't have access to restore this file."], 403));
            }
            $name = $upload->original_name;
            UploadFiles::restore($upload);

            return $this->back($request, 'Restored '.$name.'.');
        }

        $ref = $this->ref($request, $block);
        PageFileRules::restore($block, $ref, $request->user()->id);

        return $this->back($request, 'Restored '.$this->name($block, $ref).'.');
    }

    /**
     * Swap in a new audio, video, or PDF for one niggun file.
     * Same result as Site pages › Files › Replace: the old link is taken off the site (Restore brings it back),
     * and an uploaded file is kept under Deleted. Who could see the old file can see the new one.
     */
    public function replace(Request $request, PageFileLinker $links)
    {
        $block = $this->niggun($request);
        $request->validate([
            'file' => ['required', 'file', 'max:'.UploadFiles::MAX_KB, function (string $attribute, mixed $file, Closure $fail): void {
                if (! $file instanceof UploadedFile) {
                    return;
                }
                $ext = strtolower($file->getClientOriginalExtension());
                if (! in_array($ext, Niggunim::EXTENSIONS, true)) {
                    $fail('Choose an audio, video, or PDF file.');
                }
            }],
        ], [
            'file.required' => 'Choose a file.',
            'file.max' => 'That file is bigger than 100 MB.',
        ]);

        $old = null;
        $ref = null;
        $rule = null;
        if ($request->filled('upload')) {
            $old = $this->upload($request, $block);
        } else {
            $ref = $this->ref($request, $block);
            $rule = PageFileRule::where('page_block_id', $block->id)->where('ref', $ref)->first();
        }

        $file = $request->file('file');
        $name = UploadFiles::clientName($file->getClientOriginalName());

        DB::transaction(function () use ($request, $block, $file, $old, $ref, $rule, $links) {
            $upload = UploadFiles::keepOnBlock(
                $file,
                $block,
                $request->user(),
                UploadFiles::sameViewers($old, $rule),
                $old?->file_type,
                null,
                $file->getClientMimeType() ?: 'application/octet-stream',
            );
            if ($old) {
                UploadFiles::retire($old, $request->user()->id, true);

                return;
            }
            UploadFiles::retirePageLink($block, $ref, $request->user()->id, $links, $upload);
        });

        return $this->back($request, 'Replaced it with '.$name.'.');
    }

    private function niggun(Request $request): PageBlock
    {
        $key = (string) $request->input('block');
        abort_unless(Niggunim::isNiggunKey($key), 404);

        return PageBlock::where('site_id', CurrentSite::id())->where('block_key', $key)->firstOrFail();
    }

    private function ref(Request $request, PageBlock $block): string
    {
        $ref = (string) $request->input('ref');
        $files = array_values(array_filter(PageFiles::list($block->html), fn ($f) => $f['kind'] === 'file'));
        abort_unless(in_array($ref, array_column($files, 'ref'), true), 404);

        return $ref;
    }

    private function upload(Request $request, PageBlock $block, bool $withTrashed = false): Upload
    {
        $upload = UploadFiles::onBlock($block, (int) $request->input('upload'), $withTrashed);
        abort_unless(! Niggunim::isImage($upload), 404);

        return $upload;
    }

    private function name(PageBlock $block, string $ref): string
    {
        foreach (PageFiles::list($block->html) as $file) {
            if ($file['ref'] === $ref) {
                return $file['label'] !== '' ? $file['label'] : basename($file['path']);
            }
        }

        return 'the file';
    }

    private function back(Request $request, string $message)
    {
        $year = $this->yearKey($request->input('year'));

        return redirect()->route('admin.niggunim', $year ? ['year' => $year] : [])->with('status', $message);
    }

    private function yearKey(mixed $year): ?string
    {
        $year = (string) $year;

        return preg_match('/^(unknown|\d{4})$/', $year) ? $year : null;
    }
}
