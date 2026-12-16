<?php

namespace App\Support\Hachayol;

/**
 * Words printed on a picture, read only when tesseract is already on the server.
 * Nothing new has to be installed for Mass Upload to work.
 */
class ImageText
{
    private const PICTURES = ['jpg', 'jpeg', 'png', 'gif', 'tif', 'tiff', 'webp', 'bmp'];

    private static ?bool $have = null;

    public static function available(): bool
    {
        if (self::$have === null) {
            $r = PdfTools::command(['tesseract', '--version'], 15);
            $said = strtolower($r['out'].$r['err']);
            self::$have = $r['ok'] || str_contains($said, 'tesseract');
        }

        return self::$have;
    }

    public static function reads(string $name): bool
    {
        $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));

        return in_array($ext, self::PICTURES, true);
    }

    public static function read(string $path): ?string
    {
        if (! self::available() || ! is_file($path)) {
            return null;
        }
        $r = PdfTools::command(['tesseract', $path, 'stdout', '-l', 'eng'], 90);
        $text = trim(PdfTools::clean($r['out']));

        return $text === '' ? null : $text;
    }

    public static function forget(): void
    {
        self::$have = null;
    }
}
