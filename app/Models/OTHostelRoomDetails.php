<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OTHostelRoomDetails extends Model
{
    protected $table = 'ot_hostel_room_details';
    protected $primaryKey = 'pk';
    public $timestamps = false;
    protected $guarded = [];

    // function user()
    // {
    //     return $this->belongsTo(User::class, 'user_pk', 'pk');
    // }

    function course()
    {
        return $this->belongsTo(CourseMaster::class, 'course_master_pk', 'pk');
    }

    /** Adds `ot_code`: rows hold the trainee's login name; a subquery so a row never repeats. */
    public function scopeWithOtCode($query)
    {
        return $query->select('ot_hostel_room_details.*')->addSelect([
            'ot_code' => self::otCodeSource('s.generated_OT_code')
                ->whereColumn('u.user_name', 'ot_hostel_room_details.user_name')->limit(1),
        ]);
    }

    /** Trainee logins joined to their student row, selecting $column. */
    public static function otCodeSource(string $column): \Illuminate\Database\Query\Builder
    {
        return \DB::table('user_credentials as u')
            ->join('student_master as s', 's.pk', '=', 'u.user_id')
            ->where('u.user_category', 'S')
            ->select($column);
    }
}
