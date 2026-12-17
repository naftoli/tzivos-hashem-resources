<?php

namespace App\Support;

/** Addresses on the public site's siteApi.php, the file next to checkAuth.php. */
class SiteApi
{
    /** The siteApi.php address, with no trailing question mark. */
    public static function base(): string
    {
        return rtrim((string) config('admin.site_api'), '?');
    }

    /** Open one uploaded file through siteApi.php. */
    public static function file(int $id): string
    {
        return self::base().'?file='.$id;
    }
}
