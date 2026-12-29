<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\WithMultipleSheets;

/**
 * BRD Addendum v1.1 H-08: Reports → Nomination Summary as Excel. The matrix sheet (when
 * the whole summary is exported) and the list of nominations behind it.
 */
class NominationSummaryExport implements WithMultipleSheets
{
    public function __construct(private ?object $summary, private object $list)
    {
    }

    public function sheets(): array
    {
        $sheets = [];
        if ($this->summary) {
            $sheets[] = new NominationSummaryMatrixSheet($this->summary);
        }
        $sheets[] = new NominationSummaryListSheet($this->list);

        return $sheets;
    }
}
