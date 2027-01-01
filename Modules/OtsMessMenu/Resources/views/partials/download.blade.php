{{-- $pdf and $excel are URLs; $linkClass is the page script's hook, if any --}}
<div class="dropdown">
    <button type="button" class="btn programme-dt-btn-columns dropdown-toggle border-0 text-primary" data-bs-toggle="dropdown" aria-expanded="false"><i class="bi bi-download" aria-hidden="true"></i><span>Download</span></button>
    <ul class="dropdown-menu dropdown-menu-end shadow-sm border-0 programme-dt-download-menu">
        <li><a class="dropdown-item {{ $linkClass ?? '' }}" href="{{ $excel }}"><i class="bi bi-file-earmark-excel" aria-hidden="true"></i>Excel (.xlsx)</a></li>
        <li><a class="dropdown-item {{ $linkClass ?? '' }}" href="{{ $pdf }}"><i class="bi bi-file-earmark-pdf" aria-hidden="true"></i>PDF</a></li>
    </ul>
</div>
