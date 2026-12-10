{{-- Download menu (Excel / PDF) for a Club/ Society list.
     Props: $excelHref, $pdfHref; optional $excelId, $pdfId for pages whose script
     rewrites the links when a filter changes, and $buttonClass to match the page. --}}
<div class="dropdown">
    <button type="button" class="{{ $buttonClass ?? 'btn programme-dt-btn-columns border-0 text-primary' }} dropdown-toggle"
            data-bs-toggle="dropdown" aria-expanded="false" title="Download">
        <i class="bi bi-download" aria-hidden="true"></i><span>Download</span>
    </button>
    <ul class="dropdown-menu dropdown-menu-end">
        <li>
            <a class="dropdown-item" href="{{ $excelHref }}" @isset($excelId) id="{{ $excelId }}" @endisset>
                <i class="bi bi-file-earmark-excel me-1" aria-hidden="true"></i> Excel (.xlsx)
            </a>
        </li>
        <li>
            <a class="dropdown-item" href="{{ $pdfHref }}" @isset($pdfId) id="{{ $pdfId }}" @endisset>
                <i class="bi bi-file-earmark-pdf me-1" aria-hidden="true"></i> PDF
            </a>
        </li>
    </ul>
</div>
