<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A secret calendar subscription link. See FeedTokenService.
 */
class GcalFeedToken extends Model
{
    protected $table = 'gcal_feed_tokens';

    protected $fillable = [
        'person_type',
        'person_pk',
        'share_target_id',
        'token_hash',
        'token_encrypted',
        'created_by',
        'last_accessed_at',
        'revoked_at',
    ];

    protected $hidden = ['token_hash', 'token_encrypted'];

    protected $casts = [
        'person_pk' => 'integer',
        'last_accessed_at' => 'datetime',
        'revoked_at' => 'datetime',
    ];
}
