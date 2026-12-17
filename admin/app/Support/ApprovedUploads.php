<?php

namespace App\Support;

use App\Models\Upload;
use Illuminate\Support\Collection;

/** Approved files for one site, newest first. The public site only offers these. */
class ApprovedUploads
{
    /** @return Collection<int, Upload> */
    public static function forSite(int $siteId): Collection
    {
        return Upload::with('permissions')
            ->where('site_id', $siteId)
            ->where('approval_status', Upload::APPROVAL_APPROVED)
            ->orderByDesc('id')
            ->get();
    }
}
