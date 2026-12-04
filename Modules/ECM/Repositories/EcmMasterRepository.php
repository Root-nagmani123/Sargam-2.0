<?php

namespace Modules\ECM\Repositories;

use Illuminate\Database\Eloquent\Builder;
use Modules\ECM\Entities\EcmMaster;

/**
 * All database access for ECM masters. Controllers and DataTables go through
 * here and never query the model directly.
 */
class EcmMasterRepository
{
    public function listQuery(): Builder
    {
        return EcmMaster::query()->select(['id', 'ecm_name', 'status', 'created_at']);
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
