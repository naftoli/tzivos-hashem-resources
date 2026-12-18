<?php

namespace App\Support;

use App\Models\PageBlock;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;

/**
 * The eight Biur Tefillah grade PDFs. The public site opens pirush-hamilos/<slug>.pdf
 * (see src/data/static/TEFPDF.json), so each grade keeps that one filename.
 * A new PDF replaces the one already there. The previous PDF is kept, so it can be put back.
 *
 * The cover a school downloads is the first page of this same PDF, taken when they
 * download it. Replacing the PDF replaces the cover. There is no separate cover file.
 */
class BiurTefillah
{
    /** Slug the site uses => label on this screen, Pre-1A through 7th. */
    public const GRADES = [
        'pre1a' => 'Pre-1A',
        'g1' => '1st',
        'g2' => '2nd',
        'g3' => '3rd',
        'g4' => '4th',
        'g5' => '5th',
        'g6' => '6th',
        'g7' => '7th',
    ];

    public static function known(string $slug): bool
    {
        return isset(self::GRADES[$slug]);
    }

    /** The Campaign page part whose Files tab lists these grade PDFs. */
    public static function managesBlock(PageBlock $block): bool
    {
        return $block->block_key === 'cBiurTefillah' || str_contains($block->html, 'data-tefpdf=');
    }

    /** That part on this site, preferring the original cBiurTefillah key. */
    public static function blockForSite(int $siteId): ?PageBlock
    {
        return PageBlock::query()
            ->where('site_id', $siteId)
            ->where(function ($q) {
                $q->where('block_key', 'cBiurTefillah')->orWhere('html', 'like', '%data-tefpdf=%');
            })
            ->orderByRaw('CASE WHEN block_key = ? THEN 0 ELSE 1 END', ['cBiurTefillah'])
            ->first();
    }

    /** @return list<array{slug:string, label:string, file:?array{name:string, size:string}, previous:bool}> */
    public static function rows(): array
    {
        $meta = self::meta();
        $rows = [];
        foreach (self::GRADES as $slug => $label) {
            $path = self::path($slug);
            $file = null;
            if (is_file($path)) {
                $entry = is_array($meta[$slug] ?? null) ? $meta[$slug] : [];
                $file = [
                    'name' => (string) ($entry['original_name'] ?? ($slug.'.pdf')),
                    'size' => FileSize::label((int) filesize($path)),
                ];
            }
            $rows[] = [
                'slug' => $slug,
                'label' => $label,
                'file' => $file,
                'previous' => is_file(self::previousPath($slug)),
            ];
        }

        return $rows;
    }

    public static function exists(string $slug): bool
    {
        return self::known($slug) && is_file(self::path($slug));
    }

    public static function hasPrevious(string $slug): bool
    {
        return self::known($slug) && is_file(self::previousPath($slug));
    }

    public static function path(string $slug): string
    {
        return self::sourceDirectory().DIRECTORY_SEPARATOR.$slug.'.pdf';
    }

    public static function displayName(string $slug): string
    {
        $entry = self::meta()[$slug] ?? null;

        return is_array($entry) && ($entry['original_name'] ?? '') !== ''
            ? (string) $entry['original_name']
            : $slug.'.pdf';
    }

    /** Put this PDF in the grade's place. Returns the name to show. */
    public static function replace(string $slug, UploadedFile $file, ?int $userId): string
    {
        self::guard($slug);
        $name = self::cleanName($file->getClientOriginalName(), $slug);
        $meta = self::meta();
        $entry = is_array($meta[$slug] ?? null) ? $meta[$slug] : [];
        $path = self::path($slug);
        if (is_file($path)) {
            File::ensureDirectoryExists(dirname(self::previousPath($slug)));
            File::copy($path, self::previousPath($slug));
            $entry['previous_name'] = (string) ($entry['original_name'] ?? ($slug.'.pdf'));
        }
        self::write($slug, (string) file_get_contents($file->getRealPath()));
        $entry['original_name'] = $name;
        $entry['updated_at'] = now()->toIso8601String();
        $entry['updated_by'] = $userId;
        $meta[$slug] = $entry;
        self::saveMeta($meta);

        return $name;
    }

    /**
     * Put back the PDF this grade had before the last replace, and keep the one that was showing
     * so Restore can be used again.
     */
    public static function restore(string $slug): string
    {
        self::guard($slug);
        $previous = self::previousPath($slug);
        if (! is_file($previous)) {
            throw new \RuntimeException('No previous PDF.');
        }
        $meta = self::meta();
        $entry = is_array($meta[$slug] ?? null) ? $meta[$slug] : [];
        $currentName = (string) ($entry['original_name'] ?? ($slug.'.pdf'));
        $previousName = (string) ($entry['previous_name'] ?? ($slug.'.pdf'));
        $current = self::path($slug);
        $currentBytes = is_file($current) ? (string) file_get_contents($current) : null;
        self::write($slug, (string) file_get_contents($previous));
        if ($currentBytes === null) {
            File::delete($previous);
            unset($entry['previous_name']);
        } else {
            File::put($previous, $currentBytes);
            $entry['previous_name'] = $currentName;
        }
        $entry['original_name'] = $previousName;
        $entry['updated_at'] = now()->toIso8601String();
        $meta[$slug] = $entry;
        self::saveMeta($meta);

        return $previousName;
    }

    public static function sourceDirectory(): string
    {
        $dir = config('admin.biur_tefillah_dir');
        if (is_string($dir) && $dir !== '') {
            return $dir;
        }

        return dirname(base_path()).DIRECTORY_SEPARATOR.'public'.DIRECTORY_SEPARATOR.'pirush-hamilos';
    }

    /** The built site's copy, or null when there is no dist folder (or it was turned off). */
    public static function distDirectory(): ?string
    {
        $dir = config('admin.biur_tefillah_dist_dir');
        if ($dir === false || $dir === '0' || $dir === 0) {
            return null;
        }
        if (is_string($dir) && $dir !== '') {
            return $dir;
        }
        $dist = dirname(base_path()).DIRECTORY_SEPARATOR.'dist';
        if (! is_dir($dist)) {
            return null;
        }

        return $dist.DIRECTORY_SEPARATOR.'pirush-hamilos';
    }

    private static function write(string $slug, string $bytes): void
    {
        File::ensureDirectoryExists(self::sourceDirectory());
        File::put(self::path($slug), $bytes);
        $dist = self::distDirectory();
        if ($dist === null) {
            return;
        }
        File::ensureDirectoryExists($dist);
        File::put($dist.DIRECTORY_SEPARATOR.$slug.'.pdf', $bytes);
    }

    private static function previousPath(string $slug): string
    {
        return storage_path('app/biur-tefillah/previous/'.$slug.'.pdf');
    }

    private static function metaPath(): string
    {
        return storage_path('app/biur-tefillah/meta.json');
    }

    /** @return array<string, array<string, mixed>> */
    private static function meta(): array
    {
        $file = self::metaPath();
        if (! is_file($file)) {
            return [];
        }
        $data = json_decode((string) file_get_contents($file), true);

        return is_array($data) ? $data : [];
    }

    /** @param array<string, array<string, mixed>> $meta */
    private static function saveMeta(array $meta): void
    {
        File::ensureDirectoryExists(dirname(self::metaPath()));
        file_put_contents(self::metaPath(), json_encode($meta, JSON_UNESCAPED_SLASHES));
    }

    private static function cleanName(string $name, string $slug): string
    {
        $name = trim((string) preg_replace('/[\x00-\x1F\x7F]/', '', UploadFiles::clientName($name)));

        return $name !== '' ? $name : $slug.'.pdf';
    }

    private static function guard(string $slug): void
    {
        if (! self::known($slug)) {
            throw new \InvalidArgumentException($slug);
        }
    }
}
