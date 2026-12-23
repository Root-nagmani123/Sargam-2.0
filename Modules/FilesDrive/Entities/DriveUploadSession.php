<?php

namespace Modules\FilesDrive\Entities;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DriveUploadSession extends Model
{
    protected $table = 'drive_upload_sessions';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'id',
        'drive_category_id',
        'user_id',
        'original_name',
        'desired_name',
        'extension',
        'mime_type',
        'file_size',
        'original_file_size',
        'is_compressed',
        'chunk_size',
        'total_chunks',
        'expires_at',
    ];

    protected $casts = [
        'file_size' => 'integer',
        'original_file_size' => 'integer',
        'is_compressed' => 'boolean',
        'chunk_size' => 'integer',
        'total_chunks' => 'integer',
        'expires_at' => 'datetime',
    ];

    public function category(): BelongsTo
    {
        return $this->belongsTo(DriveCategory::class, 'drive_category_id');
    }
}
