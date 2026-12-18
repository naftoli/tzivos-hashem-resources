<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\PageBlock;
use App\Models\Upload;
use App\Models\UploadPermission;
use App\Models\User;
use App\Support\CurrentSite;
use App\Support\DateWindow;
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
        $in = (array) $request->input('perm', []);
        $rows = [];
        $sawAdmin = false;
        foreach (array_keys(User::ROLES) as $role) {
            $rowIn = (array) ($in[$role] ?? []);
            if ($role === 'hq_admin') {
                $sawAdmin = true;
                if ($rowIn === [] || (empty($rowIn['on']) && ! $this->whenFilled((array) ($rowIn['start'] ?? [])) && ! $this->whenFilled((array) ($rowIn['end'] ?? [])))) {
                    $rows[] = ['role' => 'hq_admin', 'mode' => 'always'];

                    continue;
                }
            } elseif (empty($rowIn['on'])) {
                continue;
            }
            $rows[] = $this->permissionRow($role, $rowIn);
        }
        if (! $sawAdmin) {
            array_unshift($rows, ['role' => 'hq_admin', 'mode' => 'always']);
        }

        return $rows;
    }

    /** @param  array<string, mixed>  $input */
    private function permissionRow(string $role, array $input): array
    {
        if (array_key_exists('mode', $input) && $input['mode'] !== '' && $input['mode'] !== null) {
            return $this->permissionRowFromMode($role, $input);
        }

        $label = User::roleLabel($role);
        $start = $this->optionalWhen($label, 'start', 'starts_at', (array) ($input['start'] ?? []));
        $end = $this->optionalWhen($label, 'end', 'ends_at', (array) ($input['end'] ?? []));
        if ($start && $end && $end['ends_at']->lte($start['starts_at'])) {
            throw ValidationException::withMessages(['perm' => "{$label}: Until must be after From."]);
        }
        $mode = match (true) {
            $start && $end => 'limited',
            (bool) $start => 'start',
            (bool) $end => 'end',
            default => 'always',
        };
        $row = ['role' => $role, 'mode' => $mode];
        if ($start) {
            $row += $start;
        }
        if ($end) {
            $row += $end;
        }

        return $row;
    }

    /** @param  array<string, mixed>  $input */
    private function permissionRowFromMode(string $role, array $input): array
    {
        $label = User::roleLabel($role);
        $mode = $input['mode'] ?? 'always';
        if (! isset(UploadPermission::MODES[$mode])) {
            throw ValidationException::withMessages(['perm' => "{$label}: choose when they can see it."]);
        }
        $row = ['role' => $role, 'mode' => $mode];
        foreach (['start' => 'starts_at', 'end' => 'ends_at'] as $which => $col) {
            if (! in_array($mode, [$which, 'limited'], true)) {
                continue;
            }
            $row += $this->permissionWhen($label, $which, $col, (array) ($input[$which] ?? []));
        }
        if ($mode === 'limited' && $row['ends_at']->lte($row['starts_at'])) {
            throw ValidationException::withMessages(['perm' => "{$label}: the end has to be after the start."]);
        }

        return $row;
    }

    /**
     * @param  array<string, mixed>  $fields
     * @return array<string, mixed>|null
     */
    private function optionalWhen(string $label, string $which, string $col, array $fields): ?array
    {
        if (! $this->whenFilled($fields)) {
            return null;
        }

        return $this->permissionWhen($label, $which, $col, $fields);
    }

    /** @param  array<string, mixed>  $fields */
    private function whenFilled(array $fields): bool
    {
        if (($fields['kind'] ?? 'secular') === 'hebrew') {
            return (int) ($fields['hd'] ?? 0) !== 0 || (int) ($fields['hm'] ?? 0) !== 0 || (int) ($fields['hy'] ?? 0) !== 0;
        }

        return trim((string) ($fields['date'] ?? '')) !== '';
    }

    /**
     * @param  array<string, mixed>  $fields
     * @return array<string, mixed>
     */
    private function permissionWhen(string $label, string $which, string $col, array $fields): array
    {
        $what = $which === 'start' ? 'start' : 'end';
        $hebrew = ($fields['kind'] ?? 'secular') === 'hebrew';
        if ($hebrew) {
            $day = (int) ($fields['hd'] ?? 0);
            $month = (int) ($fields['hm'] ?? 0);
            $year = (int) ($fields['hy'] ?? 0);
            $date = HebrewDate::toSecular($day, $month, $year);
            if (! $date) {
                throw ValidationException::withMessages(['perm' => "{$label}: the Hebrew {$what} date doesn't exist. Check the day, month and year."]);
            }
            $hebrewLabel = HebrewDate::label($day, $month, $year);
        } else {
            $date = $fields['date'] ?? '';
            if (! is_string($date) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || ! strtotime($date)) {
                throw ValidationException::withMessages(['perm' => "{$label}: choose the {$what} date."]);
            }
            $hebrewLabel = null;
        }
        $time = $fields['time'] ?? '';
        if (! is_string($time) || ! DateWindow::isClock($time)) {
            throw ValidationException::withMessages(['perm' => "{$label}: choose the {$what} time."]);
        }

        $row = [
            $col => DateWindow::moment("{$date} {$time}"),
            $which.'_entered_as' => $hebrew ? 'hebrew' : 'secular',
        ];
        if ($hebrewLabel !== null) {
            $row[$which.'_hebrew'] = $hebrewLabel;
        }

        return $row;
    }

    /** Values for the form: from the old input, the upload being edited, or blank */
    public function formDefaults(?Upload $upload): array
    {
        $out = [];
        foreach (array_keys(User::ROLES) as $role) {
            $p = $upload?->permissions->firstWhere('role', $role);
            $v = ['on' => $role === 'hq_admin' || (bool) $p, 'mode' => $p->mode ?? 'always'];
            foreach (['start' => 'starts_at', 'end' => 'ends_at'] as $which => $col) {
                $at = $p?->{$col};
                $fields = DateWindow::fields(
                    $at instanceof Carbon ? $at : null,
                    $p?->{$which.'_entered_as'} ?? 'secular',
                );
                $v[$which] = [
                    'kind' => $fields['kind'],
                    'date' => $fields['date'],
                    'time' => $fields['time'],
                    'hd' => $fields['hd'],
                    'hm' => $fields['hm'],
                    'hy' => $fields['hy'],
                ];
            }
            $out[$role] = $v;
        }

        return $out;
    }
}
