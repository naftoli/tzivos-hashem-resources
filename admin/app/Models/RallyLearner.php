<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['email', 'name', 'mashpia_role', 'role'])]
class RallyLearner extends Model
{
    public function checks(): HasMany
    {
        return $this->hasMany(RallyCheck::class);
    }
}
