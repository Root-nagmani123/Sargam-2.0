<?php

namespace Modules\FilesDrive\Entities;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class DriveCategory extends Model
{
    public const TABLE = 'drive_category_master';

    public const STATUS_ACTIVE = 'active';
    public const STATUS_INACTIVE = 'inactive';

    public const STATUSES = [
        self::STATUS_ACTIVE => 'Active',
        self::STATUS_INACTIVE => 'Inactive',
    ];

    protected $table = self::TABLE;

    protected $fillable = [
        'drive_name',
        'status',
    ];

    public function files(): HasMany
    {
        return $this->hasMany(DriveCategoryFile::class, 'drive_category_id');
    }

    public function uploadSessions(): HasMany
    {
        return $this->hasMany(DriveUploadSession::class, 'drive_category_id');
    }
}
