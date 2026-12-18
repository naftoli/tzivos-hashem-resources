<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['rally_learner_id', 'rally_id'])]
class RallyCheck extends Model
{
    public function learner(): BelongsTo
    {
        return $this->belongsTo(RallyLearner::class, 'rally_learner_id');
    }

    public function rally(): BelongsTo
    {
        return $this->belongsTo(Rally::class);
    }
}
