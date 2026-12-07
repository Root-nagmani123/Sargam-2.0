@extends('admin.layouts.master')
@section('title', 'Duplicate Vehicle Pass Request - Sargam')
@section('setup_content')
<div class="container-fluid duplicate-vehicle-pass-print-area">
    {{-- Print-only header: visible only when printing --}}
    <div class="print-only-header">
        <h5 class="mb-0">Duplicate Vehicle Pass Request - List</h5>
        <p class="text-muted small mb-0">Printed on: {{ now()->format('d-m-Y H:i') }}</p>
        <p class="text-muted small mb-0">Showing {{ $requests->firstItem() ?? 0 }} to {{ $requests->lastItem() ?? 0 }} of {{ $requests->total() }} entries</p>
    </div>

    <div class="no-print">
        <x-breadcrum title="Duplicate Vehicle Pass Request">
            <a href="{{ route('admin.security.duplicate_vehicle_pass.create') }}" class="btn btn-primary d-inline-flex align-items-center gap-2 px-4 rounded-1 fw-semibold">
                <i class="bi bi-plus-lg" aria-hidden="true"></i>
                <span>Add New Request</span>
            </a>
        </x-breadcrum>
    </div>

    @if(session('success'))
        <div class="alert alert-success alert-dismissible fade show" role="alert">
            {{ session('success') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    @endif
    @if(session('error'))
        <div class="alert alert-danger alert-dismissible fade show" role="alert">
            {{ session('error') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    @endif

    <div class="d-flex flex-wrap justify-content-end gap-2 mb-3 no-print">
        <button type="button" class="btn programme-dt-btn-columns border-0 text-primary" onclick="window.history.back()" title="Back">
            <i class="bi bi-arrow-left" aria-hidden="true"></i><span>Back</span>
        </button>
        <button type="button" class="btn programme-dt-btn-columns border-0 text-primary" onclick="window.print()" title="Print">
            <i class="bi bi-printer" aria-hidden="true"></i><span>Print</span>
        </button>
    </div>

    <div class="card border-0 shadow-sm rounded-2">
        <div class="card-body">
            <p class="text-muted small mb-3 no-print">
                View and manage all duplicate vehicle pass requests. You can search, filter, print, and perform actions on each record.
            </p>
            <div class="d-flex flex-column flex-lg-row align-items-lg-center justify-content-between gap-3 mb-4 programme-dt-toolbar no-print">
                <div class="d-flex flex-wrap align-items-center gap-2 ms-lg-auto">
                    <button type="button" class="btn programme-dt-btn-columns" id="toggleColumnsBtn" title="Show / hide document column">
                        <span>Columns</span>
                        <i class="bi bi-layout-three-columns" aria-hidden="true"></i>
                    </button>
                    <form method="GET" class="programme-dt-search" role="search">
                        <input type="hidden" name="per_page" value="{{ request('per_page', 10) }}">
                        <div class="dataTables_filter">
                            <label class="mb-0">
                                <input type="search" name="search" value="{{ request('search') }}" class="form-control" placeholder="Search..." aria-label="Search within table">
                            </label>
                        </div>
                    </form>
                </div>
            </div>

            <div class="programme-dt-panel">
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0 w-100 programme-dt-table" id="duplicateVehPassTable">
                        <thead>
                            <tr>
                                <th scope="col" style="width:70px">S. No.</th>
                                <th scope="col" class="col-emp">Employee Name</th>
                                <th scope="col" class="col-pass">Vehicle Pass No</th>
                                <th scope="col" class="col-type">Vehicle Type</th>
                                <th scope="col" class="col-veh">Vehicle Number</th>
                                <th scope="col" class="col-doc">Uploaded Document</th>
                                <th scope="col" class="col-date">Request Date</th>
                                <th scope="col" class="col-status">Status</th>
                                <th scope="col" class="col-action" style="width:220px">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($requests as $idx => $r)
                                <tr>
                                    <td>{{ ($requests->currentPage() - 1) * $requests->perPage() + $idx + 1 }}</td>
                                    <td class="col-emp">{{ $r->employee_name ?? '--' }}</td>
                                    <td class="col-pass">{{ $r->vehicle_pass_no ?? '--' }}</td>
                                    <td class="col-type">{{ $r->vehicleType->vehicle_type ?? '--' }}</td>
                                    <td class="col-veh">{{ $r->vehicle_no ?? '--' }}</td>
                                    <td class="col-doc">
                                        @php
                                            $docPath = $r->doc_upload;
                                            $docExists = $docPath && \Storage::disk('public')->exists($docPath);
                                        @endphp
                                        @if($docExists)
                                            <a href="{{ asset('storage/' . $docPath) }}" target="_blank" class="text-primary d-inline-flex align-items-center gap-1">
                                                <i class="bi bi-file-earmark-text" aria-hidden="true"></i>
                                                <span>Download</span>
                                            </a>
                                        @elseif($docPath)
                                            <span class="text-warning small">No file available in storage</span>
                                        @else
                                            --
                                        @endif
                                    </td>
                                    <td class="col-date">{{ $r->created_date ? $r->created_date->format('d-m-Y') : '--' }}</td>
                                    <td class="col-status">
                                        @php
                                            $tone = match($r->status_text) {
                                                'Approved' => 'ds-status--success',
                                                'Rejected' => 'ds-status--danger',
                                                'Issued' => 'ds-status--info',
                                                default => 'ds-status--warning',
                                            };
                                        @endphp
                                        <span class="ds-status {{ $tone }}">{{ $r->status_text }}</span>
                                    </td>
                                    <td class="col-action">
                                        <div class="ds-act-group" role="group" aria-label="Row actions">
                                            <a href="{{ route('admin.security.duplicate_vehicle_pass.show', encrypt($r->vehicle_tw_pk)) }}" class="ds-act ds-act--view">
                                                <span class="ds-act__icon"><i class="bi bi-eye" aria-hidden="true"></i></span>
                                                <span class="ds-act__label">View</span>
                                            </a>
                                            @if((int)$r->vech_card_status === 1)
                                                <a href="{{ route('admin.security.duplicate_vehicle_pass.edit', encrypt($r->vehicle_tw_pk)) }}" class="ds-act ds-act--edit">
                                                    <span class="ds-act__icon"><i class="bi bi-pencil" aria-hidden="true"></i></span>
                                                    <span class="ds-act__label">Edit</span>
                                                </a>
                                                <form class="ds-act-form" action="{{ route('admin.security.duplicate_vehicle_pass.delete', encrypt($r->vehicle_tw_pk)) }}" method="POST" onsubmit="return confirm('Delete this request?');">
                                                    @csrf
                                                    @method('DELETE')
                                                    <button type="submit" class="ds-act ds-act--del">
                                                        <span class="ds-act__icon"><i class="bi bi-trash" aria-hidden="true"></i></span>
                                                        <span class="ds-act__label">Delete</span>
                                                    </button>
                                                </form>
                                            @else
                                                <button type="button" class="ds-act ds-act--edit" title="Edit Disabled" disabled>
                                                    <span class="ds-act__icon"><i class="bi bi-pencil" aria-hidden="true"></i></span>
                                                    <span class="ds-act__label">Edit</span>
                                                </button>
                                                <button type="button" class="ds-act ds-act--del" title="Delete Disabled" disabled>
                                                    <span class="ds-act__icon"><i class="bi bi-trash" aria-hidden="true"></i></span>
                                                    <span class="ds-act__label">Delete</span>
                                                </button>
                                            @endif
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="9">
                                        <div class="ds-empty-state">
                                            <i class="bi bi-inbox" aria-hidden="true"></i>
                                            <p class="mb-0">No data available in table.</p>
                                        </div>
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="programme-dt-footer d-flex flex-wrap align-items-center justify-content-between gap-3 mt-3 no-print">
                <div class="programme-dt-pagination">{{ $requests->links('vendor.pagination.custom') }}</div>
                <div class="programme-dt-count d-flex flex-wrap align-items-center gap-2 ms-lg-auto">
                    <form method="GET" class="dataTables_length">
                        <label class="mb-0">Showing
                            <select name="per_page" class="form-select form-select-sm" aria-label="Rows per page" onchange="this.form.submit()">
                                @foreach([10, 25, 50, 100] as $n)
                                    <option value="{{ $n }}" {{ (int)request('per_page', 10) === $n ? 'selected' : '' }}>{{ $n }}</option>
                                @endforeach
                            </select>
                        </label>
                        @if(request('search'))
                            <input type="hidden" name="search" value="{{ request('search') }}">
                        @endif
                    </form>
                    <div class="dataTables_info">of {{ number_format($requests->total()) }} items</div>
                </div>
            </div>
        </div>
    </div>
</div>

<style>
/* Print-only header: hidden on screen */
.print-only-header { display: none !important; }

@media print {
    /* Dedicated print layout: only this area, no sidebar/header */
    body * { visibility: hidden !important; }
    .duplicate-vehicle-pass-print-area,
    .duplicate-vehicle-pass-print-area * { visibility: visible !important; }
    .duplicate-vehicle-pass-print-area .no-print,
    .duplicate-vehicle-pass-print-area .no-print * { visibility: hidden !important; display: none !important; }
    .duplicate-vehicle-pass-print-area {
        position: absolute !important;
        left: 0 !important;
        top: 0 !important;
        width: 100% !important;
        margin: 0 !important;
        padding: 12px !important;
        background: #fff !important;
    }
    /* Show print-only header */
    .print-only-header {
        display: block !important;
        visibility: visible !important;
        margin-bottom: 12px !important;
        padding-bottom: 8px !important;
        border-bottom: 1px solid #333 !important;
    }
    .print-only-header h5 { font-size: 16px !important; }
    .print-only-header p { font-size: 11px !important; margin: 2px 0 !important; }
    /* Hide toolbar, buttons, forms, pagination, alerts */
    .duplicate-vehicle-pass-print-area .d-flex.flex-wrap.gap-2.justify-content-between,
    .duplicate-vehicle-pass-print-area .btn,
    .duplicate-vehicle-pass-print-area form,
    .duplicate-vehicle-pass-print-area nav[aria-label="Pagination"],
    .duplicate-vehicle-pass-print-area .pagination,
    .duplicate-vehicle-pass-print-area .alert { display: none !important; visibility: hidden !important; }
    /* Hide Actions column in print */
    .duplicate-vehicle-pass-print-area .col-action,
    .duplicate-vehicle-pass-print-area th.col-action { display: none !important; }
    /* Card and table: print-friendly */
    .duplicate-vehicle-pass-print-area .card {
        border: 1px solid #333 !important;
        box-shadow: none !important;
        background: #fff !important;
    }
    .duplicate-vehicle-pass-print-area .table-responsive { overflow: visible !important; }
    .duplicate-vehicle-pass-print-area #duplicateVehPassTable {
        width: 100% !important;
        font-size: 11px !important;
        border-collapse: collapse !important;
    }
    .duplicate-vehicle-pass-print-area #duplicateVehPassTable thead {
        display: table-header-group !important;
    }
    .duplicate-vehicle-pass-print-area #duplicateVehPassTable th,
    .duplicate-vehicle-pass-print-area #duplicateVehPassTable td {
        border: 1px solid #333 !important;
        padding: 4px 6px !important;
    }
    .duplicate-vehicle-pass-print-area #duplicateVehPassTable tbody tr {
        page-break-inside: avoid !important;
    }
    .duplicate-vehicle-pass-print-area #duplicateVehPassTable .table-primary {
        background: #e9ecef !important;
        color: #000 !important;
        -webkit-print-color-adjust: exact !important;
        print-color-adjust: exact !important;
    }
    /* Links in table: show text only (e.g. Download) */
    .duplicate-vehicle-pass-print-area #duplicateVehPassTable a {
        color: #000 !important;
        text-decoration: none !important;
    }
}
</style>

@push('scripts')
<script>
(function() {
    document.getElementById('toggleColumnsBtn')?.addEventListener('click', function() {
        document.querySelectorAll('#duplicateVehPassTable .col-doc').forEach(function(el) { el.classList.toggle('d-none'); });
    });
})();
</script>
@endpush
@endsection
