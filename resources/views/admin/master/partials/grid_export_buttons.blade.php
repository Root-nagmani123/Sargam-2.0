{{-- Download (CSV / Excel / PDF) and Print for a Club/ Society master grid.
     Props: $exportRoute (takes {format}), $printRoute.
     Every link carries data-grid-export; the page's script adds ?cols= to it. --}}
<div class="d-flex flex-wrap justify-content-end gap-2 mb-3">
    <div class="dropdown">
        <button type="button" class="btn programme-dt-btn-columns border-0 text-primary dropdown-toggle"
                data-bs-toggle="dropdown" aria-expanded="false" title="Download">
            <i class="bi bi-download" aria-hidden="true"></i><span>Download</span>
        </button>
        <ul class="dropdown-menu dropdown-menu-end">
            <li>
                <a class="dropdown-item" data-grid-export href="{{ route($exportRoute, ['format' => 'csv']) }}">
                    <i class="bi bi-filetype-csv me-1" aria-hidden="true"></i> CSV
                </a>
            </li>
            <li>
                <a class="dropdown-item" data-grid-export href="{{ route($exportRoute, ['format' => 'excel']) }}">
                    <i class="bi bi-file-earmark-excel me-1" aria-hidden="true"></i> Excel (.xlsx)
                </a>
            </li>
            <li>
                <a class="dropdown-item" data-grid-export href="{{ route($exportRoute, ['format' => 'pdf']) }}">
                    <i class="bi bi-file-earmark-pdf me-1" aria-hidden="true"></i> PDF
                </a>
            </li>
        </ul>
    </div>
    <a href="{{ route($printRoute) }}" data-grid-export target="_blank" rel="noopener"
       class="btn programme-dt-btn-columns border-0 text-primary" title="Print">
        <i class="bi bi-printer" aria-hidden="true"></i><span>Print</span>
    </a>
</div>
