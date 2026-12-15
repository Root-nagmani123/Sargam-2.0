<?php

namespace Modules\Protocol\Entities;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProtocolRequestBill extends Model
{
    protected $table = 'protocol_request_bills';

    protected $fillable = [
        'protocol_request_id',
        'request_type',
        'meter_start',
        'meter_end',
        'total_km',
        'rate_per_km',
        'stay_date_from',
        'stay_date_to',
        'billable_days',
        'rate_per_day',
        'total_amount',
        'currency',
        'created_by_user_id',
        'updated_by_user_id',
    ];

    protected $casts = [
        'meter_start' => 'decimal:2',
        'meter_end' => 'decimal:2',
        'total_km' => 'decimal:2',
        'rate_per_km' => 'decimal:2',
        'stay_date_from' => 'date',
        'stay_date_to' => 'date',
        'billable_days' => 'integer',
        'rate_per_day' => 'decimal:2',
        'total_amount' => 'decimal:2',
    ];

    public function protocolRequest(): BelongsTo
    {
        return $this->belongsTo(ProtocolRequest::class, 'protocol_request_id');
    }
}
