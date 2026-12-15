<?php

namespace Modules\ECM\Repositories;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\ECM\Entities\EcmMaster;

/**
 * All database access for ECM masters. Controllers and DataTables go through
 * here and never query the model directly.
 */
class EcmMasterRepository
{
    public function listQuery(): Builder
    {
        return EcmMaster::query()
            ->leftJoin('course_group_type_master as t', 't.pk', '=', 'ecm_masters.group_type_pk')
            ->select([
                'ecm_masters.id',
                'ecm_masters.ecm_name',
                'ecm_masters.group_type_pk',
                'ecm_masters.status',
                'ecm_masters.created_at',
                't.type_name',
            ]);
    }

    /** Active group types for the dropdown: [pk => type_name]. */
    public function groupTypeOptions(): Collection
    {
        return DB::table('course_group_type_master')
            ->where('active_inactive', 1)
            ->orderBy('type_name')
            ->pluck('type_name', 'pk');
    }

    public function create(array $data): EcmMaster
    {
        return EcmMaster::create($data);
    }

    public function update(EcmMaster $ecmMaster, array $data): EcmMaster
    {
        $ecmMaster->update($data);

        return $ecmMaster;
    }
}
