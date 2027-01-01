<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PeerGroupMember extends Model
{
    protected $table = 'peer_group_members';
    
    // member_pk and user_name were missing here while both are NOT-NULL-ish real
    // columns, so any create()/firstOrCreate() silently dropped them and MySQL
    // rejected the insert. The legacy import writes via DB::table(), which is why
    // it never surfaced.
    protected $fillable = [
        'group_id',
        'member_pk',
        'user_id',
        'user_name',
        'course_name',
        'event_name',
        'ot_code',
        'is_shared',
        'show_evaluators',
        'show_remarks',
        'show_reflections',
        'shared_at',
        'shared_by',
        'created_at',
        'updated_at'
    ];

    protected $casts = [
        'is_shared' => 'boolean',
        'show_evaluators' => 'boolean',
        'show_remarks' => 'boolean',
        'show_reflections' => 'boolean',
        'shared_at' => 'datetime',
        'created_at' => 'datetime',
        'updated_at' => 'datetime'
    ];

    /** What the "Share report" dialog needs to know about one OT. */
    public static function shareData(object $member, int $evaluators, $overall): array
    {
        return [
            'url' => route('admin.peer.reports.share', ['member' => $member->id]),
            'name' => $member->user_name ?: 'this Officer Trainee',
            'evaluators' => $evaluators,
            'overall' => $overall === null ? null : number_format((float) $overall, 2),
            'names' => (bool) $member->show_evaluators,
            'remarks' => (bool) $member->show_remarks,
            'reflections' => (bool) $member->show_reflections,
        ];
    }

    public function group(): BelongsTo
    {
        return $this->belongsTo(PeerGroup::class, 'group_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}