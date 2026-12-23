<?php

namespace Modules\FilesDrive\Entities;

use App\Models\EmployeeMaster;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DriveCategoryFileLog extends Model
{
    public const ACTION_UPLOADED = 'uploaded';
    public const ACTION_DELETED = 'deleted';

    protected $table = 'drive_category_file_logs';

    protected $fillable = [
        'drive_category_id',
        'drive_category_name',
        'drive_category_file_id',
        'file_name',
        'original_name',
        'mime_type',
        'file_size',
        'action',
        'employee_id',
    ];

    protected $casts = [
        'file_size' => 'integer',
    ];

    public function employee(): BelongsTo
    {
        return $this->belongsTo(EmployeeMaster::class, 'employee_id', 'pk');
    }
}
