<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class FacultyTypeMaster extends Model
{
    protected $table = "faculty_type_master";
    protected $guarded = [];
    public $timestamps = false;
    public $primaryKey = "pk";

    /**
     * Faculty type options for the faculty add/edit forms, as [pk => name].
     * Lists active types only; $includePk keeps a record's current type
     * selectable on edit even if that type has since been deactivated.
     */
    public static function dropdownList($includePk = null): array
    {
        return static::query()
            ->where(function ($q) use ($includePk) {
                $q->where('active_inactive', 1);
                if (!empty($includePk)) {
                    $q->orWhere('pk', $includePk);
                }
            })
            ->orderBy('pk')
            ->pluck('faculty_type_name', 'pk')
            ->toArray();
    }

    public function facultyMaster()
    {
        return $this->hasMany(FacultyMaster::class, 'faculty_type_master_pk', 'pk');
    }
}
