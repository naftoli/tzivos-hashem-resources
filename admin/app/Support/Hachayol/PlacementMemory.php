<?php

namespace App\Support\Hachayol;

use Illuminate\Support\Facades\File;

/**
 * Placements a person chose on Mass Upload, so a later file with a similar name or folder
 * is placed the same way. Kept in a file under storage, so no database table is added.
 */
class PlacementMemory
{
    public static function path(): string
    {
        return storage_path('app/mass-upload-memory.json');
    }

    /**
     * @return list<array{kind:string, text:string, feature:?string, page_key:?string, issue:?string}>
     */
    public static function forSite(int $siteId): array
    {
        $rows = self::read()[(string) $siteId] ?? [];

        return is_array($rows) ? array_values(array_filter($rows, 'is_array')) : [];
    }

    /**
     * Remember the folder names and the file name from a placement the person saved.
     * $issue is set only when that number was not already in the file's name, folder or text.
     */
    public static function remember(int $siteId, string $path, ?string $feature, ?string $pageKey, ?string $issue): void
    {
        $keys = self::keys($path);
        if ($keys === []) {
            return;
        }
        $rows = self::forSite($siteId);
        foreach ($keys as $key) {
            $rows = array_values(array_filter(
                $rows,
                fn ($r) => ! (($r['kind'] ?? '') === $key['kind'] && ($r['text'] ?? '') === $key['text'])
            ));
            $rows[] = [
                'kind' => $key['kind'],
                'text' => $key['text'],
                'feature' => $feature,
                'page_key' => $pageKey,
                'issue' => $issue,
            ];
        }
        $all = self::read();
        $all[(string) $siteId] = $rows;
        File::ensureDirectoryExists(dirname(self::path()));
        file_put_contents(self::path(), json_encode($all, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT), LOCK_EX);
    }

    /**
     * @return list<array{kind:string, text:string}>
     */
    public static function keys(string $path): array
    {
        $parts = array_values(array_filter(explode('/', str_replace('\\', '/', $path)), fn ($p) => $p !== ''));
        if ($parts === []) {
            return [];
        }
        $file = (string) array_pop($parts);
        $out = [];
        foreach ($parts as $folder) {
            $text = MassPlacement::phrase($folder);
            if ($text !== null) {
                $out[] = ['kind' => 'folder', 'text' => $text];
            }
        }
        $text = MassPlacement::phrase($file);
        if ($text !== null) {
            $out[] = ['kind' => 'file', 'text' => $text];
        }

        return $out;
    }

    /** @return array<string, mixed> */
    private static function read(): array
    {
        if (! is_file(self::path())) {
            return [];
        }
        $data = json_decode((string) file_get_contents(self::path()), true);

        return is_array($data) ? $data : [];
    }
}
