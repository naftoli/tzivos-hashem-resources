<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\PageBlock;
use App\Models\PageFileRule;
use App\Models\Upload;
use App\Services\PageFileLinker;
use App\Support\AccessForm;
use App\Support\CurrentSite;
use App\Support\Niggunim;
use App\Support\PageFiles;
use App\Support\SiteUrl;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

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
            $upload->forceFill([
                'deleted_by' => $request->user()->id,
                'deleted_by_admin' => $request->user()->isHQAdmin(),
            ])->save();
            $upload->delete();

            return $this->back($request, 'Deleted '.$name.'. You can restore it here.');
        }

        $ref = $this->ref($request, $block);
        $this->rule($block, $ref)->fill(['removed' => true, 'updated_by' => $request->user()->id])->save();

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
            $upload->restore();
            $upload->forceFill(['deleted_by' => null, 'deleted_by_admin' => false])->save();

            return $this->back($request, 'Restored '.$name.'.');
        }

        $ref = $this->ref($request, $block);
        $rule = $this->rule($block, $ref);
        $rule->fill(['removed' => false, 'updated_by' => $request->user()->id])->save();
        $this->dropIfPlain($rule);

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
            'file' => ['required', 'file', 'max:102400', function (string $attribute, mixed $file, Closure $fail): void {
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
        $name = basename(str_replace('\\', '/', $file->getClientOriginalName()));

        DB::transaction(function () use ($request, $block, $file, $name, $old, $ref, $rule, $links) {
            $rows = [['role' => 'hq_admin', 'mode' => 'always']];
            if ($old) {
                foreach ($old->permissions as $permission) {
                    if ($permission->role !== 'hq_admin') {
                        $rows[] = $permission->only(['role', 'mode', 'starts_at', 'ends_at', 'start_entered_as', 'end_entered_as', 'start_hebrew', 'end_hebrew']);
                    }
                }
            } else {
                $roles = $rule?->roles ?? array_keys(AccessForm::levels());
                foreach ($roles as $role) {
                    $rows[] = [
                        'role' => $role,
                        'mode' => $rule && ($rule->starts_at || $rule->ends_at)
                            ? ($rule->starts_at && $rule->ends_at ? 'limited' : ($rule->starts_at ? 'start' : 'end'))
                            : 'always',
                        'starts_at' => $rule?->starts_at,
                        'ends_at' => $rule?->ends_at,
                    ] + AccessForm::uploadWindow($rule);
                }
            }

            $stored = $file->storeAs('uploads/'.$block->block_key, Str::random(8).'-'.$name, 'public');
            $upload = Upload::create([
                'site_id' => $block->site_id,
                'original_name' => $name,
                'stored_path' => $stored,
                'size' => $file->getSize(),
                'mime_type' => $file->getClientMimeType() ?: 'application/octet-stream',
                'page_url' => SiteUrl::forKey($block->block_key),
                'page_key' => $block->block_key,
                'page_block_id' => $block->id,
                'uploaded_by' => $request->user()->id,
                'file_type' => $old?->file_type,
                'approval_status' => Upload::approvalStatusFor($request->user()),
            ]);
            $upload->permissions()->createMany($rows);

            if ($old) {
                $old->forceFill(['deleted_by' => $request->user()->id, 'deleted_by_admin' => true])->save();
                $old->delete();

                return;
            }

            $this->rule($block, $ref)->fill(['removed' => true, 'updated_by' => $request->user()->id])->save();
            $behind = $links->uploadFor(substr($ref, 5), Upload::where('site_id', $block->site_id)->where('id', '!=', $upload->id)->get());
            if ($behind) {
                $behind->forceFill(['deleted_by' => $request->user()->id, 'deleted_by_admin' => true])->save();
                $behind->delete();
            }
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
        $query = $withTrashed ? Upload::withTrashed() : Upload::query();
        $upload = $query->where('site_id', $block->site_id)->whereKey((int) $request->input('upload'))
            ->where(fn ($q) => $q->where('page_block_id', $block->id)->orWhere('page_key', $block->block_key))
            ->firstOrFail();
        abort_unless(! Niggunim::isImage($upload), 404);

        return $upload;
    }

    private function rule(PageBlock $block, string $ref): PageFileRule
    {
        return PageFileRule::firstOrNew(['page_block_id' => $block->id, 'ref' => $ref]);
    }

    private function dropIfPlain(PageFileRule $rule): void
    {
        if ($rule->exists && $rule->isPlain()) {
            $rule->delete();
        }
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
