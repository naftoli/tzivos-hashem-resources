<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['rally_id', 'position', 'title', 'pages', 'links'])]
class RallySicha extends Model
{
    protected $table = 'rally_sichos';

    protected function casts(): array
    {
        return ['links' => 'array'];
    }

    public function rally(): BelongsTo
    {
        return $this->belongsTo(Rally::class);
    }
}
