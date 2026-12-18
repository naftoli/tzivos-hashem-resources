<?php

namespace App\Models;

use App\Models\Concerns\FileAccessRule;
use Illuminate\Database\Eloquent\Model;

/** Files dashboard setting for a whole Hachayol issue, a whole feature, or one feature in one week. */
class FileScopeRule extends Model
{
    use FileAccessRule;

    public const SCOPES = ['issue', 'feature', 'part'];

    protected $fillable = ['site_id', 'scope', 'scope_key', 'removed', 'roles', 'download_roles', 'starts_at', 'ends_at', 'starts_entered_as', 'ends_entered_as', 'role_windows', 'updated_by'];

    protected $casts = ['removed' => 'boolean', 'roles' => 'array', 'download_roles' => 'array', 'starts_at' => 'datetime', 'ends_at' => 'datetime', 'role_windows' => 'array'];
}
