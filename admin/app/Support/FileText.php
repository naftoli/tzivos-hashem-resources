<?php

namespace App\Support;

use App\Models\Upload;
use App\Support\Hachayol\PdfTools;
use Illuminate\Support\Facades\Storage;
use ZipArchive;

/** The readable words in an uploaded file. A picture or a scan has none. */
class FileText
{
    /** @var list<string> */
    private const PICTURES = ['png', 'jpg', 'jpeg', 'gif', 'webp', 'bmp', 'svg', 'ico', 'tif', 'tiff', 'heic'];

    public static function fromUpload(Upload $upload): ?string
    {
        if (! $upload->stored_path || ! Storage::disk('public')->exists($upload->stored_path)) {
            return null;
        }

        return self::fromPath(
            Storage::disk('public')->path($upload->stored_path),
            $upload->mime_type,
            $upload->original_name,
        );
    }

    public static function fromPath(string $path, ?string $mime, ?string $name): ?string
    {
        if (! is_file($path)) {
            return null;
        }
        $ext = strtolower(pathinfo((string) $name, PATHINFO_EXTENSION));
        if (in_array($ext, self::PICTURES, true) || ($mime !== null && str_starts_with($mime, 'image/'))) {
            return null;
        }
        if ($ext === 'pdf' || $mime === 'application/pdf') {
            return self::pdf($path);
        }
        if ($ext === 'docx') {
            return self::docx($path);
        }
        if (in_array($ext, ['txt', 'html', 'htm', 'csv', 'md'], true) || ($mime !== null && str_starts_with($mime, 'text/'))) {
            $raw = file_get_contents($path);
            if ($raw === false) {
                return null;
            }
            if (in_array($ext, ['html', 'htm'], true)) {
                $raw = strip_tags($raw);
            }
            $raw = trim($raw);

            return $raw === '' ? null : $raw;
        }

        return null;
    }

    private static function pdf(string $path): ?string
    {
        $head = file_get_contents($path, false, null, 0, 5);
        if ($head !== '%PDF-') {
            return null;
        }
        try {
            if (! PdfTools::hasText()) {
                return null;
            }
            $text = trim(implode("\n", PdfTools::pages($path)));
        } catch (\Throwable) {
            return null;
        }

        return $text === '' ? null : $text;
    }

    private static function docx(string $path): ?string
    {
        if (! class_exists(ZipArchive::class)) {
            return null;
        }
        $zip = new ZipArchive;
        if ($zip->open($path) !== true) {
            return null;
        }
        $xml = $zip->getFromName('word/document.xml');
        $zip->close();
        if (! is_string($xml) || $xml === '') {
            return null;
        }
        $text = trim(html_entity_decode(strip_tags(str_replace('<', ' <', $xml)), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        $text = preg_replace('/\s+/u', ' ', $text) ?? $text;
        $text = trim($text);

        return $text === '' ? null : $text;
    }
}
