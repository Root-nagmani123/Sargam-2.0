<?php

namespace Modules\FilesDrive\Entities;

use App\Models\EmployeeMaster;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DriveCategoryFile extends Model
{
    protected $table = 'drive_category_files';

    protected $fillable = [
        'drive_category_id',
        'file_name',
        'original_name',
        'storage_path',
        'mime_type',
        'file_size',
        'storage_compressed',
        'uploaded_by',
    ];

    protected $casts = [
        'file_size' => 'integer',
        'storage_compressed' => 'boolean',
    ];

    public function category(): BelongsTo
    {
        return $this->belongsTo(DriveCategory::class, 'drive_category_id');
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(EmployeeMaster::class, 'uploaded_by', 'pk');
    }
}
