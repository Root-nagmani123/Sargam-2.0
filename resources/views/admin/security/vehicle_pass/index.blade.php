@extends('admin.layouts.master')
@section('title', 'Vehicle Pass Request - Sargam')
@section('setup_content')
<div class="container-fluid vehicle-pass-index-page">
    <x-breadcrum title="Vehicle Pass Request">
        <a href="{{ route('admin.security.vehicle_pass.create') }}" class="btn btn-primary d-inline-flex align-items-center gap-2 px-4 rounded-1 fw-semibold">
            <i class="bi bi-plus-lg" aria-hidden="true"></i>
            <span>Request for Vehicle Pass</span>
        </a>
    </x-breadcrum>
    <x-session_message />

    <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-3">
        <ul class="nav nav-pills gap-2 p-1 rounded-1 programme-status-tabs bg-white mb-0 vehicle-pass-tabs" role="tablist" aria-label="Vehicle pass requests by status">
            <li class="nav-item" role="presentation">
                <button class="nav-link rounded-1 px-4 py-2 fw-semibold programme-status-pill active" id="active-tab" data-bs-toggle="tab" data-bs-target="#active-panel" type="button" role="tab" aria-controls="active-panel" aria-selected="true">
                    Active
                    @if($activePasses->total() > 0)
                        <span class="ms-1">({{ $activePasses->total() }})</span>
                    @endif
                </button>
            </li>
            <li class="nav-item" role="presentation">
                <button class="nav-link rounded-1 px-4 py-2 fw-semibold programme-status-pill" id="archive-tab" data-bs-toggle="tab" data-bs-target="#archive-panel" type="button" role="tab" aria-controls="archive-panel" aria-selected="false">
                    Archive
                    @if($archivedPasses->total() > 0)
                        <span class="ms-1">({{ $archivedPasses->total() }})</span>
                    @endif
                </button>
            </li>
        </ul>
        <div class="dropdown">
            <button class="btn programme-dt-btn-columns border-0 text-primary dropdown-toggle d-inline-flex align-items-center gap-2" type="button" id="vehiclePassExportDropdown" data-bs-toggle="dropdown" aria-expanded="false">
                <i class="bi bi-download" aria-hidden="true"></i>
                <span>Export</span>
            </button>
            <ul class="dropdown-menu dropdown-menu-end shadow-sm border-0 rounded-1 py-2" aria-labelledby="vehiclePassExportDropdown">
                @foreach(['active' => 'Active Requests', 'archive' => 'Archived Requests', 'all' => 'All Requests'] as $exportTab => $exportLabel)
                    @if(! $loop->first)
                        <li><hr class="dropdown-divider"></li>
                    @endif
                    <li><h6 class="dropdown-header text-muted small text-uppercase">{{ $exportLabel }}</h6></li>
                    <li>
                        <a class="dropdown-item d-flex align-items-center gap-2 py-2" href="{{ route('admin.security.vehicle_pass.export', ['tab' => $exportTab, 'format' => 'xlsx']) }}">
                            <i class="bi bi-file-earmark-excel text-success" aria-hidden="true"></i>
                            Export Excel
                        </a>
                    </li>
                    <li>
                        <a class="dropdown-item d-flex align-items-center gap-2 py-2" href="{{ route('admin.security.vehicle_pass.export', ['tab' => $exportTab, 'format' => 'csv']) }}">
                            <i class="bi bi-filetype-csv text-info" aria-hidden="true"></i>
                            Export CSV
                        </a>
                    </li>
                    <li>
                        <a class="dropdown-item d-flex align-items-center gap-2 py-2" href="{{ route('admin.security.vehicle_pass.export', ['tab' => $exportTab, 'format' => 'pdf']) }}">
                            <i class="bi bi-file-earmark-pdf text-danger" aria-hidden="true"></i>
                            Export PDF
                        </a>
                    </li>
                @endforeach
            </ul>
        </div>
    </div>

    <div class="card border-0 shadow-sm rounded-2">
        <div class="card-body">
            <div class="tab-content">
                <div class="tab-pane show active" id="active-panel" role="tabpanel" aria-labelledby="active-tab">
                    <div class="programme-dt-panel">
                        <div class="table-responsive">
                            <table class="table table-hover align-middle mb-0 w-100 programme-dt-table vehicle-pass-table" id="vehiclePassActiveTable">
                                <thead>
                                    <tr>
                                        <th scope="col" style="width: 50px;">
                                            <input type="checkbox" class="form-check-input select-all-active" aria-label="Select all">
                                        </th>
                                        <th scope="col">S. No.</th>
                                        <th scope="col">Employee Name</th>
                                        <th scope="col">Vehicle Pass No.</th>
                                        <th scope="col">Vehicle Type</th>
                                        <th scope="col">Vehicle Number</th>
                                        <th scope="col">Uploaded Document</th>
                                        <th scope="col">Requested Date</th>
                                        <th scope="col">Status</th>
                                        <th scope="col">Action</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @forelse($activePasses as $index => $pass)
                                        <tr>
                                            <td>
                                                <input type="checkbox" class="form-check-input row-select" value="{{ $pass->vehicle_tw_pk }}" aria-label="Select row">
                                            </td>
                                            <td>{{ $activePasses->firstItem() + $index }}</td>
                                            <td>{{ $pass->display_name }}</td>
                                            <td>{{ $pass->vehicle_req_id ?? '--' }}</td>
                                            <td>{{ $pass->vehicleType->vehicle_type ?? '--' }}</td>
                                            <td>{{ $pass->vehicle_no ?? '--' }}</td>
                                            <td>
                                                @php
                                                    $docPath = $pass->doc_upload;
                                                    $docExists = $docPath && \Storage::disk('public')->exists($docPath);
                                                @endphp
                                                @if($docExists)
                                                    <a href="{{ asset('storage/' . $docPath) }}" target="_blank" class="text-primary" title="View Document" aria-label="View Document" data-bs-toggle="tooltip">
                                                        <i class="bi bi-file-earmark-pdf fs-5" aria-hidden="true"></i>
                                                    </a>
                                                @elseif($docPath)
                                                    <span class="text-warning small">No file available in storage</span>
                                                @else
                                                    <span class="text-muted">--</span>
                                                @endif
                                            </td>
                                            <td>{{ $pass->created_date ? $pass->created_date->format('d-m-Y H:i') : '--' }}</td>
                                            <td><span class="ds-status ds-status--warning">Pending</span></td>
                                            <td>
                                                <div class="ds-act-group" role="group" aria-label="Row actions">
                                                    <a href="{{ route('admin.security.vehicle_pass.show', encrypt($pass->vehicle_tw_pk)) }}" class="ds-act ds-act--view">
                                                        <span class="ds-act__icon"><i class="bi bi-eye" aria-hidden="true"></i></span>
                                                        <span class="ds-act__label">View</span>
                                                    </a>
                                                    @if(! $pass->approvals_exists)
                                                        <a href="{{ route('admin.security.vehicle_pass.edit', encrypt($pass->vehicle_tw_pk)) }}" class="ds-act ds-act--edit">
                                                            <span class="ds-act__icon"><i class="bi bi-pencil" aria-hidden="true"></i></span>
                                                            <span class="ds-act__label">Edit</span>
                                                        </a>
                                                        <form class="ds-act-form" action="{{ route('admin.security.vehicle_pass.delete', encrypt($pass->vehicle_tw_pk)) }}" method="POST" onsubmit="return confirm('Delete this application?');">
                                                            @csrf
                                                            @method('DELETE')
                                                            <button type="submit" class="ds-act ds-act--del">
                                                                <span class="ds-act__icon"><i class="bi bi-trash" aria-hidden="true"></i></span>
                                                                <span class="ds-act__label">Delete</span>
                                                            </button>
                                                        </form>
                                                    @endif
                                                </div>
                                            </td>
                                        </tr>
                                    @empty
                                        <tr>
                                            <td colspan="10">
                                                <div class="ds-empty-state">
                                                    <i class="bi bi-car-front" aria-hidden="true"></i>
                                                    <p class="mb-1">No active vehicle pass requests found.</p>
                                                    <small class="d-block mb-2">Click "Request for Vehicle Pass" to create one.</small>
                                                    <a href="{{ route('admin.security.vehicle_pass.create') }}" class="btn btn-primary rounded-1 px-3 d-inline-flex align-items-center gap-1">
                                                        <i class="bi bi-plus-lg" aria-hidden="true"></i>
                                                        Request for Vehicle Pass
                                                    </a>
                                                </div>
                                            </td>
                                        </tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    </div>
                    <div class="programme-dt-footer d-flex flex-wrap align-items-center justify-content-between gap-3 mt-3">
                        <div class="programme-dt-pagination">{{ $activePasses->links('vendor.pagination.custom') }}</div>
                        @if($activePasses->total())
                            <div class="ds-footer-count ms-lg-auto">Showing {{ $activePasses->firstItem() }}–{{ $activePasses->lastItem() }} of {{ number_format($activePasses->total()) }} active requests</div>
                        @endif
                    </div>
                </div>

                <div class="tab-pane fade" id="archive-panel" role="tabpanel" aria-labelledby="archive-tab">
                    <div class="programme-dt-panel">
                        <div class="table-responsive">
                            <table class="table table-hover align-middle mb-0 w-100 programme-dt-table vehicle-pass-table" id="vehiclePassArchiveTable">
                                <thead>
                                    <tr>
                                        <th scope="col">S. No.</th>
                                        <th scope="col">Employee Name</th>
                                        <th scope="col">Vehicle Pass No.</th>
                                        <th scope="col">Vehicle Type</th>
                                        <th scope="col">Vehicle Number</th>
                                        <th scope="col">Uploaded Document</th>
                                        <th scope="col">Requested Date</th>
                                        <th scope="col">Status</th>
                                        <th scope="col">Action</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @forelse($archivedPasses as $index => $pass)
                                        <tr>
                                            <td>{{ $archivedPasses->firstItem() + $index }}</td>
                                            <td>{{ $pass->display_name }}</td>
                                            <td>{{ $pass->vehicle_req_id ?? '--' }}</td>
                                            <td>{{ $pass->vehicleType->vehicle_type ?? '--' }}</td>
                                            <td>{{ $pass->vehicle_no ?? '--' }}</td>
                                            <td>
                                                @php
                                                    $docPath = $pass->doc_upload;
                                                    $docExists = $docPath && \Storage::disk('public')->exists($docPath);
                                                @endphp
                                                @if($docExists)
                                                    <a href="{{ asset('storage/' . $docPath) }}" target="_blank" class="text-primary" title="View Document" aria-label="View Document" data-bs-toggle="tooltip">
                                                        <i class="bi bi-file-earmark-pdf fs-5" aria-hidden="true"></i>
                                                    </a>
                                                @elseif($docPath)
                                                    <span class="text-warning small">No file available in storage</span>
                                                @else
                                                    <span class="text-muted">--</span>
                                                @endif
                                            </td>
                                            <td>{{ $pass->created_date ? $pass->created_date->format('d-m-Y H:i') : '--' }}</td>
                                            <td>
                                                @if($pass->vech_card_status == 2)
                                                    <span class="ds-status ds-status--success">Approved</span>
                                                @else
                                                    <span class="ds-status ds-status--danger">Rejected</span>
                                                @endif
                                            </td>
                                            <td>
                                                <div class="ds-act-group" role="group" aria-label="Row actions">
                                                    <a href="{{ route('admin.security.vehicle_pass.show', encrypt($pass->vehicle_tw_pk)) }}" class="ds-act ds-act--view">
                                                        <span class="ds-act__icon"><i class="bi bi-eye" aria-hidden="true"></i></span>
                                                        <span class="ds-act__label">View</span>
                                                    </a>
                                                </div>
                                            </td>
                                        </tr>
                                    @empty
                                        <tr>
                                            <td colspan="9">
                                                <div class="ds-empty-state">
                                                    <i class="bi bi-archive" aria-hidden="true"></i>
                                                    <p class="mb-1">No archived vehicle pass requests found.</p>
                                                    <small>Approved or rejected applications will appear here.</small>
                                                </div>
                                            </td>
                                        </tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    </div>
                    <div class="programme-dt-footer d-flex flex-wrap align-items-center justify-content-between gap-3 mt-3">
                        <div class="programme-dt-pagination">{{ $archivedPasses->links('vendor.pagination.custom', ['pageName' => 'archive_page']) }}</div>
                        @if($archivedPasses->total())
                            <div class="ds-footer-count ms-lg-auto">Showing {{ $archivedPasses->firstItem() }}–{{ $archivedPasses->lastItem() }} of {{ number_format($archivedPasses->total()) }} archived requests</div>
                        @endif
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function() {
    var selectAll = document.querySelector('.select-all-active');
    var rowSelects = document.querySelectorAll('#active-panel .row-select');
    if (selectAll && rowSelects.length) {
        selectAll.addEventListener('change', function() {
            rowSelects.forEach(function(cb) { cb.checked = selectAll.checked; });
        });
    }
    var activeTab = document.getElementById('active-tab');
    var archiveTab = document.getElementById('archive-tab');
    var activePanel = document.getElementById('active-panel');
    var archivePanel = document.getElementById('archive-panel');
    if (activeTab && archiveTab && activePanel && archivePanel) {
        activeTab.classList.add('active');
        activeTab.setAttribute('aria-selected', 'true');
        archiveTab.classList.remove('active');
        archiveTab.setAttribute('aria-selected', 'false');
        activePanel.classList.add('show', 'active');
        activePanel.style.display = 'block';
        archivePanel.classList.remove('show', 'active');
        archivePanel.style.display = 'none';
        if (window.location.hash === '#archive-panel') {
            history.replaceState(null, null, window.location.pathname + window.location.search);
        }

        // Keep only one list visible when switching tabs.
        activeTab.addEventListener('shown.bs.tab', function () {
            activePanel.style.display = 'block';
            archivePanel.style.display = 'none';
        });
        archiveTab.addEventListener('shown.bs.tab', function () {
            activePanel.style.display = 'none';
            archivePanel.style.display = 'block';
        });
    }
    if (typeof bootstrap !== 'undefined' && bootstrap.Tooltip) {
        [].slice.call(document.querySelectorAll('[data-bs-toggle="tooltip"]')).forEach(function(el) {
            new bootstrap.Tooltip(el);
        });
    }
});
</script>
@endpush
@endsection
