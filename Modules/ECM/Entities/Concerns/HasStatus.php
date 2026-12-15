<?php

namespace Modules\ECM\Entities\Concerns;

use Illuminate\Database\Eloquent\Builder;

/**
 * Active / Inactive status shared by every ECM model with a `status` column.
 * Use the constants through the model, e.g. EcmMaster::STATUS_ACTIVE.
 */
trait HasStatus
{
    public const STATUS_ACTIVE = 1;
    public const STATUS_INACTIVE = 2;

    public const STATUSES = [
        self::STATUS_ACTIVE => 'Active',
        self::STATUS_INACTIVE => 'Inactive',
    ];

    public function initializeHasStatus(): void
    {
        $this->mergeCasts(['status' => 'integer']);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where($this->qualifyColumn('status'), self::STATUS_ACTIVE);
    }

    public function isActive(): bool
    {
        return $this->status === self::STATUS_ACTIVE;
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? 'Unknown';
    }
}
