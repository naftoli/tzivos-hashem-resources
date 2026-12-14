<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Validation\ValidationException;
use Symfony\Component\Mime\MimeTypes;

/**
 * Big files in small pieces, so no single request goes over the server's upload size limit.
 * The browser sends each piece to Admin\ChunkedUploadController; the pieces wait in storage/app/chunks/<user>/<id>/.
 * When the real form is sent (with the id instead of the file), AssembleChunkedUploads puts the pieces back together
 * and hands the file to the normal save code as if it had been uploaded in one go. Pieces are removed afterwards,
 * and any left behind (an upload that was abandoned) are removed after a day.
 */
class ChunkedUploads
{
    /** Largest piece the server accepts, in KB (the page sends 1 MB pieces) */
    public const PIECE_MAX_KB = 1536;

    public const MAX_PIECES = 2000;

    public const STALE_AFTER = 86400;

    public static function root(): string
    {
        return storage_path('app/chunks');
    }

    public static function validId(mixed $id): bool
    {
        return is_string($id) && preg_match('/^[A-Za-z0-9]{16,64}$/', $id) === 1;
    }

    /** Each person has their own folder, so nobody can pick up another person's pieces */
    public static function dir(int $userId, string $id): string
    {
        return self::root().'/'.$userId.'/'.$id;
    }

    /** @return int how many pieces have arrived */
    public static function store(int $userId, string $id, int $index, int $total, string $name, string $type, UploadedFile $piece): int
    {
        $dir = self::dir($userId, $id);
        File::ensureDirectoryExists($dir);
        $meta = $dir.'/meta.json';
        $known = is_file($meta) ? json_decode((string) file_get_contents($meta), true) : null;
        if (is_array($known) && (int) ($known['total'] ?? 0) !== $total) {
            throw ValidationException::withMessages(['total' => 'This upload changed while it was being sent. Start it again.']);
        }
        if (! is_array($known)) {
            file_put_contents($meta, json_encode(['name' => $name, 'type' => $type, 'total' => $total]));
        }
        $piece->move($dir, $index.'.part');

        return count(glob($dir.'/*.part') ?: []);
    }

    /** Put the pieces back together as an uploaded file (named as the person's file was) */
    public static function assemble(int $userId, string $id, string $field): UploadedFile
    {
        $dir = self::dir($userId, $id);
        $meta = is_file($dir.'/meta.json') ? json_decode((string) file_get_contents($dir.'/meta.json'), true) : null;
        $total = is_array($meta) ? (int) ($meta['total'] ?? 0) : 0;
        $missing = $total < 1;
        for ($i = 0; ! $missing && $i < $total; $i++) {
            $missing = ! is_file($dir.'/'.$i.'.part');
        }
        if ($missing) {
            throw ValidationException::withMessages([$field => 'The file did not arrive in full. Upload it again.']);
        }

        $out = $dir.'/assembled';
        $to = fopen($out, 'wb');
        for ($i = 0; $i < $total; $i++) {
            $from = fopen($dir.'/'.$i.'.part', 'rb');
            stream_copy_to_stream($from, $to);
            fclose($from);
        }
        fclose($to);

        $name = trim(basename(str_replace('\\', '/', (string) ($meta['name'] ?? ''))));
        $name = preg_replace('/[\x00-\x1F\x7F]/', '', $name) ?: 'file';

        return new UploadedFile($out, $name, self::mimeFor($name, (string) ($meta['type'] ?? '')), null, true);
    }

    public static function forget(int $userId, string $id): void
    {
        if (self::validId($id)) {
            File::deleteDirectory(self::dir($userId, $id));
        }
    }

    /** Remove pieces of uploads that were never finished */
    public static function prune(): void
    {
        $limit = time() - self::STALE_AFTER;
        foreach (glob(self::root().'/*', GLOB_ONLYDIR) ?: [] as $user) {
            foreach (glob($user.'/*', GLOB_ONLYDIR) ?: [] as $dir) {
                if (filemtime($dir) < $limit) {
                    File::deleteDirectory($dir);
                }
            }
        }
    }

    private static function mimeFor(string $name, string $sent): string
    {
        $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        $guess = $ext !== '' ? (MimeTypes::getDefault()->getMimeTypes($ext)[0] ?? null) : null;
        if ($guess) {
            return $guess;
        }

        return preg_match('#^[\w.+-]+/[\w.+-]+$#', $sent) ? $sent : 'application/octet-stream';
    }
}
