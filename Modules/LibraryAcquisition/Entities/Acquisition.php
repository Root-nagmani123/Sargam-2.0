<?php

namespace Modules\LibraryAcquisition\Entities;

use Illuminate\Database\Eloquent\Model;

class Acquisition extends Model
{
    protected $table = 'library_acquisitions';

    protected $fillable = [
        'book_name',
        'author',
        'publish_year',
        'remark',
        'status_remark',
        'user_id',
        'created_by_user_id',
        'updated_by_user_id',
        'status',
    ];

    const STATUS_IN_PROGRESS = 'in_progress';
    const STATUS_AVAILABLE = 'available';
    const STATUS_NOT_AVAILABLE = 'not_available';

    public const STATUS_DEFINITIONS = [
        self::STATUS_IN_PROGRESS => ['label' => 'In Progress', 'badge' => 'warning'],
        self::STATUS_AVAILABLE => ['label' => 'Available', 'badge' => 'success'],
        self::STATUS_NOT_AVAILABLE => ['label' => 'Not Available', 'badge' => 'secondary'],
    ];

    public const LIBRARIAN_UPDATE_STATUSES = [
        self::STATUS_AVAILABLE,
        self::STATUS_NOT_AVAILABLE,
    ];

    public static function statuses(): array
    {
        return array_map(
            fn ($definition) => $definition['label'],
            self::STATUS_DEFINITIONS
        );
    }

    public static function librarianStatuses(): array
    {
        return array_intersect_key(
            self::statuses(),
            array_flip(self::LIBRARIAN_UPDATE_STATUSES)
        );
    }

    public static function statusBadgeClass(string $status): string
    {
        return self::STATUS_DEFINITIONS[$status]['badge'] ?? 'secondary';
    }
}
