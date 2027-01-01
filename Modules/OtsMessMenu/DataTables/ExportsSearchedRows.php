<?php

namespace Modules\OtsMessMenu\DataTables;

use Illuminate\Database\Query\Builder;
use Yajra\DataTables\Html\Column;

trait ExportsSearchedRows
{
    /** The grid's rows for a download: the same filters and the same Search box, run through the grid's own search. */
    public function exportQuery(array $filters): Builder
    {
        $query = static::baseQuery($filters);
        if (empty($filters['search'])) {
            return $query;
        }
        request()->merge([
            'search' => ['value' => $filters['search']],
            'columns' => array_map(fn (Column $column) => [
                'data' => $column->data, 'name' => $column->name, 'searchable' => $column->searchable,
            ], $this->getColumns()),
        ]);

        return $this->dataTable($query)->getFilteredQuery();
    }
}
