<?php

namespace App\Support;

/** A file size as it is shown in the admin, for example "1.5 MB". */
class FileSize
{
    public static function label(int|float $bytes): string
    {
        $n = $bytes;
        foreach (['B', 'KB', 'MB', 'GB'] as $unit) {
            if ($n < 1024 || $unit === 'GB') {
                return ($unit === 'B' ? $n : number_format($n, 1)).' '.$unit;
            }
            $n /= 1024;
        }

        return $bytes.' B';
    }
}
