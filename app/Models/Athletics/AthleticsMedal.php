<?php

namespace App\Models\Athletics;

use Illuminate\Database\Eloquent\Model;

class AthleticsMedal extends Model
{
    protected $table = 'athletics_medals';

    protected $fillable = ['name', 'marks', 'status', 'created_by'];

    public function scopeActive($query)
    {
        return $query->where('status', 1);
    }
}
