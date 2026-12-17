<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\PageBlock;
use App\Models\Upload;
use App\Models\UploadPermission;
use App\Models\User;
use App\Support\CurrentSite;
use App\Support\FileLanguage;
use App\Support\HebrewDate;
use App\Support\SiteUrl;
use App\Support\UploadFiles;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class UploadController extends Controller
{
    public function index()
    {
        $user = request()->user();
        $siteId = CurrentSite::id();
        $deleted = Upload::onlyTrashed()->with(['uploader', 'permissions', 'pageBlock.page', 'deletedBy'])->where('site_id', $siteId)->latest('deleted_at');
        if (! $user->isHQAdmin()) {
            $deleted->where('uploaded_by', $user->id);
        }

        $all = Upload::with(['uploader', 'permissions', 'pageBlock.page'])->where('site_id', $siteId)->latest()->get();
        $pendingUploads = $user->isHQAdmin()
            ? $all->filter(fn (Upload $u) => $u->isPending())->values()
            : collect();
        $uploads = $all->filter(function (Upload $u) use ($user) {
            if ($u->isPending()) {
                return ! $user->isHQAdmin() && (int) $u->uploaded_by === (int) $user->id;
            }
            if ($u->isRejected()) {
                return $user->isHQAdmin() || (int) $u->uploaded_by === (int) $user->id;
            }

            return true;
        })->values();

        return view('admin.uploads.index', [
            'site' => CurrentSite::get(),
            'uploads' => $uploads,
            'pendingUploads' => $pendingUploads,
            'deletedUploads' => $deleted->get(),
            'perms' => $this->formDefaults(null),
        ]);
    }

    public function store(Request $request)
    {
        $request->validate([
            'page_url' => ['required', 'string', 'max:1000'],
            'file_type' => UploadFiles::fileType(),
        ] + UploadFiles::manyFiles(), ['page_url.required' => 'Paste the address of the page on the site.'] + UploadFiles::fileTypeMessages());

        $page = $this->page($request);
        $rows = $this->permissionRows($request);
        $saved = 0;

        DB::transaction(function () use ($request, $page, $rows, &$saved) {
            foreach ($request->file('files') as $file) {
                $this->keep($request, $file, $page, $rows);
                $saved++;
            }
        });

        $status = UploadFiles::uploadedNotice($request->user(), $saved, SiteUrl::label($page['block']));

        if ($request->expectsJson()) {   // Mass Upload › one page sends them a few at a time
            return response()->json(['ok' => true, 'saved' => $saved, 'message' => $status]);
        }

        return redirect()->route('admin.uploads')->with('status', $status);
    }

    /**
     * Save files that Mass Upload has already placed, each on its own page.
     *
     * @param  list<array{file:UploadedFile, page_url:string, name:string}>  $placed
     */
    public function saveOntoPages(Request $request, array $placed): int
    {
        $request->validate([
            'file_type' => UploadFiles::fileType(),
        ], UploadFiles::fileTypeMessages());
        $rows = $this->permissionRows($request);
        $ready = [];
        foreach ($placed as $one) {
            $page = SiteUrl::parse($one['page_url']);
            if (is_string($page)) {
                throw ValidationException::withMessages(['rows' => $one['name'].': '.$page]);
            }
            $ready[] = [$one, $page];
        }
        $saved = 0;

        DB::transaction(function () use ($request, $ready, $rows, &$saved) {
            foreach ($ready as [$one, $page]) {
                $this->keep($request, $one['file'], $page, $rows, $one['name']);
                $saved++;
            }
        });

        return $saved;
    }

    /** @param  array{url:string, key:string, block:PageBlock}  $page */
    private function keep(Request $request, UploadedFile $file, array $page, array $rows, ?string $name = null): Upload
    {
        return UploadFiles::keep($file, $page['key'], [
            'site_id' => $page['block']->site_id,
            'page_url' => $page['url'],
            'page_key' => $page['key'],
            'page_block_id' => $page['block']->id,
            'uploaded_by' => $request->user()->id,
            'file_type' => $request->input('file_type'),
            'approval_status' => Upload::approvalStatusFor($request->user()),
        ], $rows, $name);
    }

    public function approve(Request $request, Upload $upload)
    {
        abort_unless($upload->canBeApprovedBy($request->user()), 403);
        $upload->update(['approval_status' => Upload::APPROVAL_APPROVED]);

        return redirect()->route('admin.uploads')->with('status', "Approved {$upload->original_name}. It can now show on the site.");
    }

    public function reject(Request $request, Upload $upload)
    {
        abort_unless($upload->canBeApprovedBy($request->user()), 403);
        $upload->update(['approval_status' => Upload::APPROVAL_REJECTED]);

        return redirect()->route('admin.uploads')->with('status', "Rejected {$upload->original_name}. It will not show on the site.");
    }

    public function edit(Request $request, Upload $upload)
    {
        $this->authorizeEdit($request, $upload);
        if ($upload->language_checked_at === null) {
            FileLanguage::inspect($upload);
            $upload->refresh();
        }

        return view('admin.uploads.edit', [
            'upload' => $upload->load(['permissions', 'pageBlock.page']),
            'perms' => $this->formDefaults($upload),
            'languageChoices' => FileLanguage::choices($upload->site_id),
        ]);
    }

    public function update(Request $request, Upload $upload)
    {
        $this->authorizeEdit($request, $upload);
        // Older uploads have no type yet: they may stay "Not set" until someone picks one
        $request->validate([
            'page_url' => ['required', 'string', 'max:1000'],
            'file_type' => UploadFiles::fileType($upload->file_type !== null),
        ], ['page_url.required' => 'Paste the address of the page on the site.'] + UploadFiles::fileTypeMessages());
        $page = $this->page($request);
        $rows = $this->permissionRows($request);

        DB::transaction(function () use ($request, $upload, $page, $rows) {
            $upload->update(['page_url' => $page['url'], 'page_key' => $page['key'], 'page_block_id' => $page['block']->id, 'file_type' => $request->input('file_type') ?: null]);
            $upload->permissions()->delete();
            $upload->permissions()->createMany($rows);
            if ($request->exists('language_label')) {
                app(LanguageController::class)->assign($request, $upload);
            }
        });

        return redirect()->route('admin.uploads')->with('status', "Saved {$upload->original_name}.");
    }

    public function destroy(Request $request, Upload $upload)
    {
        $this->authorizeDelete($request, $upload);

        UploadFiles::retire($upload, $request->user()->id, $request->user()->isHQAdmin());

        return redirect()->route('admin.uploads')
            ->with('status', "Deleted {$upload->original_name}. You can restore it from the Deleted section.");
    }

    public function restore(Request $request, Upload $upload)
    {
        abort_unless($upload->trashed(), 404);
        $this->authorizeRestore($request, $upload);

        $name = $upload->original_name;
        UploadFiles::restore($upload);

        return redirect()->route('admin.uploads')->with('status', "Restored {$name}.");
    }

    /** Check a pasted address (shown under the field while typing) */
    public function checkUrl(Request $request)
    {
        $r = SiteUrl::parse($request->query('url'));

        return is_string($r)
            ? response()->json(['ok' => false, 'message' => $r])
            : response()->json(['ok' => true, 'label' => SiteUrl::label($r['block']), 'key' => $r['key']]);
    }

    /** One part of the site, for the "Open site" picker */
    public function sitePart(string $key)
    {
        $b = PageBlock::with('page')->where('site_id', CurrentSite::id())->where('block_key', $key)->firstOrFail();

        return response()->json(['key' => $b->block_key, 'id' => $b->id, 'label' => SiteUrl::label($b), 'url' => SiteUrl::forKey($b->block_key), 'html' => $b->html]);
    }

    /** List of all parts for the picker's "go to" menu */
    public function siteParts()
    {
        return response()->json(PageBlock::with('page')->where('site_id', CurrentSite::id())->orderBy('page_id')->orderBy('position')->get()
            ->map(fn ($b) => ['key' => $b->block_key, 'page' => $b->page->slug, 'label' => $b->heading() ?: $b->block_key]));
    }

    /** Hebrew date -> secular date, for the preview under a Hebrew date */
    public function hebrew(Request $request)
    {
        $d = HebrewDate::toSecular((int) $request->query('d'), (int) $request->query('m'), (int) $request->query('y'));

        return response()->json($d ? ['ok' => true, 'date' => $d, 'label' => Carbon::parse($d)->format('D, M j, Y')]
            : ['ok' => false, 'message' => "That Hebrew date doesn't exist in that year."]);
    }

    private function authorizeDelete(Request $request, Upload $upload): void
    {
        abort_unless($upload->site_id === CurrentSite::id(), 404);
        if (! $upload->canBeDeletedBy($request->user())) {
            abort(response()->view('errors.access-denied', ['message' => "You don't have access to delete this file."], 403));
        }
    }

    private function authorizeRestore(Request $request, Upload $upload): void
    {
        abort_unless($upload->site_id === CurrentSite::id(), 404);
        if (! $upload->canBeRestoredBy($request->user())) {
            abort(response()->view('errors.access-denied', ['message' => "You don't have access to restore this file."], 403));
        }
    }

    private function authorizeEdit(Request $request, Upload $upload): void
    {
        // Only from inside the upload's own site (switch site at the top to reach it)
        abort_unless($upload->site_id === CurrentSite::id(), 404);
        $u = $request->user();
        if (! ($u->isHQ() || $upload->uploaded_by === $u->id)) {
            abort(response()->view('errors.access-denied', ['roles' => ['hq_admin', 'hq_staff']], 403));
        }
    }

    private function page(Request $request): array
    {
        $r = SiteUrl::parse($request->input('page_url'));
        if (is_string($r)) {
            throw ValidationException::withMessages(['page_url' => $r]);
        }

        return $r;
    }

    /** Turn the form's "Who can see it" section into permission rows (one per level that can see it) */
    private function permissionRows(Request $request): array
    {
        $tz = config('admin.timezone');
        $in = (array) $request->input('perm', []);
        $rows = [['role' => 'hq_admin', 'mode' => 'always']]; // HQ admin can always see every file
        foreach (array_keys(User::ROLES) as $role) {
            if ($role === 'hq_admin' || empty($in[$role]['on'])) {
                continue;
            }
            $label = User::roleLabel($role);
            $mode = $in[$role]['mode'] ?? 'always';
            if (! isset(UploadPermission::MODES[$mode])) {
                throw ValidationException::withMessages(['perm' => "{$label}: choose when they can see it."]);
            }
            $row = ['role' => $role, 'mode' => $mode];
            foreach (['start' => 'starts_at', 'end' => 'ends_at'] as $which => $col) {
                if (! in_array($mode, [$which, 'limited'], true)) {
                    continue;
                }
                $f = (array) ($in[$role][$which] ?? []);
                $what = $which === 'start' ? 'start' : 'end';
                $hebrew = ($f['kind'] ?? 'secular') === 'hebrew';
                if ($hebrew) {
                    $date = HebrewDate::toSecular((int) ($f['hd'] ?? 0), (int) ($f['hm'] ?? 0), (int) ($f['hy'] ?? 0));
                    if (! $date) {
                        throw ValidationException::withMessages(['perm' => "{$label}: the Hebrew {$what} date doesn't exist. Check the day, month and year."]);
                    }
                    $row[$which.'_hebrew'] = HebrewDate::label((int) $f['hd'], (int) $f['hm'], (int) $f['hy']);
                } else {
                    $date = $f['date'] ?? '';
                    if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || ! strtotime($date)) {
                        throw ValidationException::withMessages(['perm' => "{$label}: choose the {$what} date."]);
                    }
                }
                $time = $f['time'] ?? '';
                if (! preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $time)) {
                    throw ValidationException::withMessages(['perm' => "{$label}: choose the {$what} time."]);
                }
                $row[$col] = Carbon::createFromFormat('Y-m-d H:i', "{$date} {$time}", $tz)->utc();
                $row[$which.'_entered_as'] = $hebrew ? 'hebrew' : 'secular';
            }
            if ($mode === 'limited' && $row['ends_at']->lte($row['starts_at'])) {
                throw ValidationException::withMessages(['perm' => "{$label}: the end has to be after the start."]);
            }
            $rows[] = $row;
        }

        return $rows;
    }

    /** Values for the form: from the old input, the upload being edited, or blank */
    public function formDefaults(?Upload $upload): array
    {
        $tz = config('admin.timezone');
        $out = [];
        foreach (array_keys(User::ROLES) as $role) {
            $p = $upload?->permissions->firstWhere('role', $role);
            $v = ['on' => $role === 'hq_admin' || (bool) $p, 'mode' => $p->mode ?? 'always'];
            foreach (['start' => 'starts_at', 'end' => 'ends_at'] as $which => $col) {
                $dt = $p?->{$col}?->copy()->timezone($tz);
                $heb = $dt ? HebrewDate::fromSecular($dt->toDateString()) : [null, null, null];
                $v[$which] = [
                    'kind' => $p?->{$which.'_entered_as'} ?? 'secular',
                    'date' => $dt?->toDateString() ?? '',
                    'time' => $dt?->format('H:i') ?? ($which === 'start' ? '00:00' : '23:59'),
                    'hd' => $heb[0], 'hm' => $heb[1], 'hy' => $heb[2],
                ];
            }
            $out[$role] = $v;
        }

        return $out;
    }
}
