<?php

namespace App\Support;

use App\Models\PageBlock;
use App\Models\PageFileRule;
use App\Models\Upload;
use App\Models\User;
use App\Services\PageFileLinker;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\In;

/**
 * Saving, replacing, and deleting an uploaded file.
 * Upload files, Site pages › Files, Niggunim, Mass Upload, and the Files dashboard do these the same way.
 */
class UploadFiles
{
    /** 100 MB. The limit on one ordinary file. */
    public const MAX_KB = 102400;

    /** 400 MB. A whole Hachayol PDF is larger than an ordinary file. */
    public const HACHAYOL_MAX_KB = 409600;

    /** A page picture may be replaced with one of these. */
    public const PICTURE_MIMES = 'jpg,jpeg,png,gif,webp';

    /** @var list<string> */
    public const PICTURE_EXTENSIONS = ['jpg', 'jpeg', 'png', 'gif', 'webp'];

    /** @return list<string|In> */
    public static function fileType(bool $required = true): array
    {
        return [$required ? 'required' : 'nullable', 'string', Rule::in(array_keys(Upload::TYPES))];
    }

    /** @return array<string, string> */
    public static function fileTypeMessages(): array
    {
        return [
            'file_type.required' => 'Choose the file type.',
            'file_type.in' => 'Choose the file type.',
        ];
    }

    /**
     * One or more files, each up to 100 MB.
     *
     * @return array<string, list<string>>
     */
    public static function manyFiles(): array
    {
        return [
            'files' => ['required', 'array', 'min:1'],
            'files.*' => ['file', 'max:'.self::MAX_KB],
        ];
    }

    /** @return list<string> */
    public static function pdf(): array
    {
        return ['required', 'file', 'mimes:pdf', 'max:'.self::MAX_KB];
    }

    /** @return list<string> */
    public static function pictureOrPdf(bool $picture): array
    {
        return ['required', 'file', 'mimes:'.($picture ? self::PICTURE_MIMES : 'pdf'), 'max:'.self::MAX_KB];
    }

    /** @return array<string, string> */
    public static function pdfMessages(string $field = 'pdf'): array
    {
        return [
            $field.'.required' => 'Choose a PDF.',
            $field.'.mimes' => 'Choose a PDF.',
            $field.'.max' => 'That PDF is bigger than 100 MB.',
        ];
    }

    /** @return array<string, string> */
    public static function pictureMessages(string $field = 'image'): array
    {
        return [
            $field.'.required' => 'Choose a picture.',
            $field.'.mimes' => 'Choose a picture.',
            $field.'.max' => 'That picture is bigger than 100 MB.',
        ];
    }

    /** "Uploaded N file(s)." plus the approval sentence when a teacher uploaded them. */
    public static function uploadedNotice(User $user, int $saved, string $where = ''): string
    {
        $status = 'Uploaded '.$saved.' file(s)'.($where !== '' ? ' for '.$where : '').'.';
        if (Upload::approvalStatusFor($user) === Upload::APPROVAL_PENDING) {
            $status .= ' They will show on the site after an HQ admin approves them.';
        }

        return $status;
    }

    /** The file's own name, with any folder stripped off. */
    public static function clientName(string $name): string
    {
        return basename(str_replace('\\', '/', $name));
    }

    /**
     * Store the file under uploads/{folder}/ and save the Upload row with its permissions.
     * Columns in $attributes override the ones taken from the file.
     *
     * @param  array<string, mixed>  $attributes
     * @param  list<array<string, mixed>>  $permissions
     */
    public static function keep(UploadedFile $file, string $folder, array $attributes, array $permissions, ?string $name = null): Upload
    {
        $name = self::clientName($name ?? $file->getClientOriginalName());
        $stored = $file->storeAs('uploads/'.$folder, Str::random(8).'-'.$name, 'public');

        $upload = Upload::create(array_merge([
            'original_name' => $name,
            'stored_path' => $stored,
            'size' => $file->getSize(),
            'mime_type' => $file->getClientMimeType(),
        ], $attributes));
        $upload->permissions()->createMany($permissions);

        return $upload;
    }

    /**
     * A file for one page part. $fileType null leaves the type unset.
     * $mime overrides the browser's type (Niggunim fills in a type when the browser sends none).
     *
     * @param  list<array<string, mixed>>  $permissions
     */
    public static function keepOnBlock(UploadedFile $file, PageBlock $block, User $user, array $permissions, ?string $fileType, ?string $name = null, ?string $mime = null): Upload
    {
        $attributes = [
            'site_id' => $block->site_id,
            'page_url' => SiteUrl::forKey($block->block_key),
            'page_key' => $block->block_key,
            'page_block_id' => $block->id,
            'uploaded_by' => $user->id,
            'file_type' => $fileType,
            'approval_status' => Upload::approvalStatusFor($user),
        ];
        if ($mime !== null) {
            $attributes['mime_type'] = $mime;
        }

        return self::keep($file, $block->block_key, $attributes, $permissions, $name);
    }

    /**
     * Who can see a replacement. The old upload's permissions win; otherwise the page-file setting.
     * With neither, every level can see it. HQ admin is always included.
     *
     * @return list<array<string, mixed>>
     */
    public static function sameViewers(?Upload $old, ?PageFileRule $rule): array
    {
        if ($old) {
            $rows = [];
            $admin = $old->permissions->firstWhere('role', 'hq_admin');
            $rows[] = ($admin && $admin->mode !== 'always')
                ? $admin->only(['role', 'mode', 'starts_at', 'ends_at', 'start_entered_as', 'end_entered_as', 'start_hebrew', 'end_hebrew'])
                : ['role' => 'hq_admin', 'mode' => 'always'];
            foreach ($old->permissions as $permission) {
                if ($permission->role !== 'hq_admin') {
                    $rows[] = $permission->only(['role', 'mode', 'starts_at', 'ends_at', 'start_entered_as', 'end_entered_as', 'start_hebrew', 'end_hebrew']);
                }
            }

            return $rows;
        }

        $windows = is_array($rule?->role_windows) ? $rule->role_windows : null;
        $rows = [self::rowFromWindow('hq_admin', is_array($windows) ? ($windows['hq_admin'] ?? null) : null)];
        $roles = $rule?->roles ?? array_keys(AccessForm::levels());
        foreach ($roles as $role) {
            if ($windows !== null && array_key_exists($role, $windows)) {
                $rows[] = self::rowFromWindow($role, is_array($windows[$role]) ? $windows[$role] : []);

                continue;
            }
            $rows[] = [
                'role' => $role,
                'mode' => self::windowMode($rule),
                'starts_at' => $rule?->starts_at,
                'ends_at' => $rule?->ends_at,
            ] + AccessForm::uploadWindow($rule);
        }

        return $rows;
    }

    /**
     * One upload permission from a per-role window. No dates means that role can see it at any time.
     *
     * @param  array<string, mixed>|null  $window
     * @return array<string, mixed>
     */
    private static function rowFromWindow(string $role, ?array $window): array
    {
        $start = is_array($window) ? ($window['starts_at'] ?? null) : null;
        $end = is_array($window) ? ($window['ends_at'] ?? null) : null;
        if (! $start && ! $end) {
            return ['role' => $role, 'mode' => 'always'];
        }
        $mode = $start && $end ? 'limited' : ($start ? 'start' : 'end');
        $row = [
            'role' => $role,
            'mode' => $mode,
            'starts_at' => $start ? Carbon::parse($start) : null,
            'ends_at' => $end ? Carbon::parse($end) : null,
        ];
        foreach (['start' => 'starts', 'end' => 'ends'] as $which => $col) {
            if (! is_array($window) || ($window[$col.'_entered_as'] ?? null) !== 'hebrew' || empty($window[$col.'_at'])) {
                continue;
            }
            $fields = DateWindow::fields(Carbon::parse((string) $window[$col.'_at']), 'hebrew');
            $row[$which.'_entered_as'] = 'hebrew';
            $row[$which.'_hebrew'] = HebrewDate::label((int) $fields['hd'], (int) $fields['hm'], (int) $fields['hy']);
        }

        return $row;
    }

    /**
     * Open to every level, always. HQ admin is listed first, then the other levels.
     *
     * @return list<array{role: string, mode: string}>
     */
    public static function everyone(): array
    {
        $rows = [['role' => 'hq_admin', 'mode' => 'always']];
        foreach (array_keys(AccessForm::levels()) as $role) {
            $rows[] = ['role' => $role, 'mode' => 'always'];
        }

        return $rows;
    }

    public static function onBlock(PageBlock $block, int $id, bool $withTrashed = false): Upload
    {
        $query = $withTrashed ? Upload::withTrashed() : Upload::query();

        $keys = \App\Support\DateCampaignPages::uploadKeys($block->block_key);

        return $query->where('site_id', $block->site_id)->whereKey($id)
            ->where(function ($q) use ($block, $keys) {
                $q->where('page_block_id', $block->id)->orWhereIn('page_key', $keys);
            })
            ->firstOrFail();
    }

    public static function retire(Upload $upload, int $userId, bool $byAdmin): void
    {
        $upload->forceFill([
            'deleted_by' => $userId,
            'deleted_by_admin' => $byAdmin,
        ])->save();
        $upload->delete();
    }

    public static function restore(Upload $upload): void
    {
        $upload->restore();
        $upload->forceFill([
            'deleted_by' => null,
            'deleted_by_admin' => false,
        ])->save();
    }

    /**
     * Take the page's own link or picture off the site.
     * A link that points at an uploaded file retires that file too (it stays under Deleted).
     */
    public static function retirePageLink(PageBlock $block, string $ref, int $userId, PageFileLinker $links, Upload $except): void
    {
        PageFileRules::remove($block, $ref, $userId);
        if (! str_starts_with($ref, 'link:')) {
            return;
        }
        $behind = $links->uploadFor(
            substr($ref, 5),
            Upload::where('site_id', $block->site_id)->where('id', '!=', $except->id)->get(),
        );
        if ($behind) {
            self::retire($behind, $userId, true);
        }
    }

    /** A page picture, or an uploaded picture. A PDF stays a PDF even when its type says image. */
    public static function isPicture(Upload $upload): bool
    {
        if (preg_match('/\.pdf$/i', $upload->original_name)) {
            return false;
        }
        $ext = strtolower(pathinfo($upload->original_name, PATHINFO_EXTENSION));

        return str_starts_with(strtolower((string) $upload->mime_type), 'image/')
            || in_array($ext, self::PICTURE_EXTENSIONS, true);
    }

    private static function windowMode(?PageFileRule $rule): string
    {
        if (! $rule || (! $rule->starts_at && ! $rule->ends_at)) {
            return 'always';
        }
        if ($rule->starts_at && $rule->ends_at) {
            return 'limited';
        }

        return $rule->starts_at ? 'start' : 'end';
    }
}
