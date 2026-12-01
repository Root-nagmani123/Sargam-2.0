<?php

namespace Omr\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Candidate extends Model
{
    protected $fillable = ['exam_id', 'roll_number', 'name'];

    public function exam(): BelongsTo
    {
        return $this->belongsTo(Exam::class);
    }
}
