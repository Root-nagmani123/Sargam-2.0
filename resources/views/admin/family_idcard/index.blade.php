@extends('admin.layouts.master')
@section('title', 'Request For Family Id Card')
@section('content')
<div class="container-fluid family-idcard-index-page family-idcard-print-area">
    {{-- Print-only header: LBSNAA theme + logo, visible only when printing --}}
    <div class="print-only-header family-idcard-print-header family-idcard-print-header-lbsnaa">
        <div class="family-idcard-print-header-top">
            <img src="{{ asset('admin_assets/images/logos/logo.svg') }}" alt="LBSNAA" class="family-idcard-print-logo">
            <div class="family-idcard-print-title-block">
                <h5 class="mb-0">Lal Bahadur Shastri National Academy of Administration</h5>
                <p class="mb-0 family-idcard-print-sub">Request For Family Id Card – List</p>
            </div>
        </div>
        <div class="family-idcard-print-meta">
            <span>Printed on: {{ now()->format('d-m-Y H:i') }}</span>
            <span class="print-tab-info" id="familyIdcardPrintTabInfo">Active requests</span>
        </div>
    </div>

    <div class="no-print">
        <x-breadcrum title="Request For Family Id Card">
            <a href="{{ route('admin.family_idcard.create') }}" class="btn btn-primary d-inline-flex align-items-center gap-2 px-4 rounded-1 fw-semibold">
                <i class="bi bi-plus-lg" aria-hidden="true"></i>
                <span>New Family ID Card</span>
            </a>
        </x-breadcrum>
    </div>

    @if(session('success'))
        <div class="alert alert-success alert-dismissible fade show no-print" role="alert">
            {{ session('success') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    @endif
    @if(session('error'))
        <div class="alert alert-danger alert-dismissible fade show no-print" role="alert">
            {{ session('error') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    @endif

    {{-- Tabs + Export/Print — above the card (docs/new-design-index-page.md §1) --}}
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-3 no-print">
        <ul class="nav nav-pills gap-2 p-1 rounded-1 programme-status-tabs bg-white mb-0" role="tablist">
            <li class="nav-item" role="presentation">
                <button class="nav-link rounded-1 px-4 py-2 fw-semibold programme-status-pill active" id="active-tab" data-bs-toggle="tab" data-bs-target="#active-panel" type="button" role="tab" aria-controls="active-panel" aria-selected="true">
                    Active
                    @if($activeRequests->total() > 0)
                        <span class="badge rounded-1 text-bg-light ms-1">{{ $activeRequests->total() }}</span>
                    @endif
                </button>
            </li>
            <li class="nav-item" role="presentation">
                <button class="nav-link rounded-1 px-4 py-2 fw-semibold programme-status-pill" id="archive-tab" data-bs-toggle="tab" data-bs-target="#archive-panel" type="button" role="tab" aria-controls="archive-panel" aria-selected="false">
                    Archive
                    @if($archivedRequests->total() > 0)
                        <span class="badge rounded-1 text-bg-secondary ms-1">{{ $archivedRequests->total() }}</span>
                    @endif
                </button>
            </li>
        </ul>
        <div class="d-flex align-items-center gap-2 flex-wrap">
            <div class="dropdown">
                <button class="btn programme-dt-btn-columns border-0 text-primary dropdown-toggle" type="button" id="familyIdcardExportDropdown" data-bs-toggle="dropdown" aria-expanded="false" title="Download">
                    <i class="bi bi-download" aria-hidden="true"></i><span>Export</span>
                </button>
                @php
                    // Base export URL that already includes current filters (search, card_type, etc.)
                    $exportBase = route('admin.family_idcard.export', request()->query());
                @endphp
                <ul class="dropdown-menu dropdown-menu-end programme-dt-download-menu" aria-labelledby="familyIdcardExportDropdown">
                    <li><h6 class="dropdown-header text-muted small text-uppercase">Export current view</h6></li>
                    <li>
                        <a id="familyIdcardExportExcel"
                           class="dropdown-item"
                           href="{{ $exportBase }}?tab=active&format=xlsx"
                           data-base="{{ $exportBase }}">
                            <i class="bi bi-file-earmark-excel" aria-hidden="true"></i><span>Excel</span>
                        </a>
                    </li>
                    <li>
                        <a id="familyIdcardExportPdf"
                           class="dropdown-item"
                           href="{{ $exportBase }}?tab=active&format=pdf"
                           data-base="{{ $exportBase }}">
                            <i class="bi bi-file-earmark-pdf" aria-hidden="true"></i><span>PDF</span>
                        </a>
                    </li>
                </ul>
            </div>
            <button type="button" class="btn programme-dt-btn-columns border-0 text-primary" title="Print" onclick="window.print();" aria-label="Print list">
                <i class="bi bi-printer" aria-hidden="true"></i><span>Print</span>
            </button>
        </div>
    </div>

    <div class="card border-0 shadow-sm rounded-2">
        <div class="card-body">
            {{-- Toolbar: GET form — per_page auto-submits (script below), search submits on Enter / Search. --}}
            <form method="GET" action="{{ request()->url() }}" id="filterForm"
                  class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-4 programme-dt-toolbar no-print">
                <div class="d-flex flex-wrap align-items-center gap-3">
                    <label for="per_page" class="programme-dt-filters-label mb-0">Show</label>
                    <div class="programme-dt-filter-select">
                        <select name="per_page" id="per_page" class="form-select" aria-label="Rows per page">
                            @foreach([10, 25, 50, 100] as $n)
                                <option value="{{ $n }}" {{ request('per_page', 10) == $n ? 'selected' : '' }}>{{ $n }} entries</option>
                            @endforeach
                        </select>
                    </div>
                    <a href="{{ route('admin.family_idcard.index') }}" class="btn programme-dt-btn-reset d-inline-flex align-items-center justify-content-center">Reset Filters</a>
                </div>
                <div class="d-flex flex-wrap align-items-center gap-2 ms-auto">
                    <div class="programme-dt-search">
                        <div class="dataTables_filter">
                            <label for="search" class="mb-0">
                                <span class="visually-hidden">Search</span>
                                <input type="search" name="search" id="search" class="form-control" placeholder="Search by Employee ID, Name, Relation..." value="{{ request('search', '') }}">
                            </label>
                        </div>
                    </div>
                    <button type="submit" class="btn btn-primary rounded-1">Search</button>
                </div>
            </form>

            <div class="tab-content">
                <!-- Active Tab -->
                <div class="tab-pane show active" id="active-panel" role="tabpanel" aria-labelledby="active-tab">
                    <div class="programme-dt-panel">
                        <div class="table-responsive">
                            <table class="table table-hover align-middle mb-0 w-100 programme-dt-table text-nowrap family-idcard-table" data-sargam-dt-ui="false">
                                <thead>
                                    <tr>
                                        <th scope="col">S.No.</th>
                                        <th scope="col">Request Date</th>
                                        <th scope="col">Employee ID</th>
                                        <th scope="col">Employee Name</th>
                                        <th scope="col">Designation</th>
                                        <th scope="col">Department</th>
                                        <th scope="col">No of Members</th>
                                        <th scope="col">ID Type</th>
                                        <th scope="col" class="family-idcard-actions-col">Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @forelse($activeRequests as $index => $req)
                                        <tr>
                                            <td>{{ $activeRequests->firstItem() + $index }}</td>
                                            <td>{{ $req->created_at ? (\Carbon\Carbon::parse($req->created_at)->format('d-m-Y')) : '--' }}</td>
                                            <td>{{ $req->employee_id ?? '--' }}</td>
                                            <td>{{ $req->employee_name ?? '--' }}</td>
                                            <td>{{ $req->designation ?? '--' }}</td>
                                            <td>{{ $req->section ?? '--' }}</td>
                                            <td><a href="{{ route('admin.family_idcard.members', $req->first_id) }}" class="text-primary fw-medium">{{ $req->member_count }}</a></td>
                                            <td>{{ $req->card_type ?? 'Family Card' }}</td>
                                            <td class="family-idcard-actions-col">
                                                <div class="ds-act-group" role="group" aria-label="Row actions">
                                                    <a href="{{ route('admin.family_idcard.members', $req->first_id) }}" class="ds-act ds-act--view" title="View members">
                                                        <span class="ds-act__icon"><i class="bi bi-eye" aria-hidden="true"></i></span>
                                                        <span class="ds-act__label">View</span>
                                                    </a>
                                                    @if($req->can_delete ?? true)
                                                        <a href="{{ route('admin.family_idcard.edit', $req->first_id) }}" class="ds-act ds-act--edit" title="Edit">
                                                            <span class="ds-act__icon"><i class="bi bi-pencil" aria-hidden="true"></i></span>
                                                            <span class="ds-act__label">Edit</span>
                                                        </a>
                                                        <form action="{{ route('admin.family_idcard.destroy', $req->first_id) }}" method="POST" class="ds-act-form" onsubmit="return confirm('Are you sure you want to archive this request?');">
                                                            @csrf
                                                            @method('DELETE')
                                                            <button type="submit" class="ds-act ds-act--del" title="Archive">
                                                                <span class="ds-act__icon"><i class="bi bi-archive" aria-hidden="true"></i></span>
                                                                <span class="ds-act__label">Archive</span>
                                                            </button>
                                                        </form>
                                                    @endif
                                                </div>
                                            </td>
                                        </tr>
                                    @empty
                                        <tr>
                                            <td colspan="9">
                                                <div class="ds-empty-state">
                                                    <i class="bi bi-inbox" aria-hidden="true"></i>
                                                    <p class="mb-1">No family ID card requests found.</p>
                                                    <a href="{{ route('admin.family_idcard.create') }}" class="btn btn-primary rounded-1 px-4 mt-2 no-print">Add Request</a>
                                                </div>
                                            </td>
                                        </tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    </div>
                    @if($activeRequests->count() > 0)
                        <div class="programme-dt-footer d-flex flex-wrap align-items-center justify-content-between gap-3 mt-3 no-print">
                            <div class="programme-dt-pagination">{{ $activeRequests->links('vendor.pagination.custom') }}</div>
                            <div class="ds-footer-count ms-lg-auto">Showing {{ $activeRequests->firstItem() ?? 0 }}–{{ $activeRequests->lastItem() ?? 0 }} of {{ number_format($activeRequests->total()) }} items</div>
                        </div>
                    @endif
                </div>

                <!-- Archive Tab -->
                <div class="tab-pane fade" id="archive-panel" role="tabpanel" aria-labelledby="archive-tab">
                    <div class="programme-dt-panel">
                        <div class="table-responsive">
                            <table class="table table-hover align-middle mb-0 w-100 programme-dt-table text-nowrap family-idcard-table" data-sargam-dt-ui="false">
                                <thead>
                                    <tr>
                                        <th scope="col">S.No.</th>
                                        <th scope="col">Request Date</th>
                                        <th scope="col">Employee ID</th>
                                        <th scope="col">Employee Name</th>
                                        <th scope="col">Designation</th>
                                        <th scope="col">Department</th>
                                        <th scope="col">No of Members</th>
                                        <th scope="col">ID Type</th>
                                        <th scope="col" class="family-idcard-actions-col">Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @forelse($archivedRequests as $index => $req)
                                        <tr>
                                            <td>{{ $archivedRequests->firstItem() + $index }}</td>
                                            <td>{{ $req->created_at ? (\Carbon\Carbon::parse($req->created_at)->format('d-m-Y')) : '--' }}</td>
                                            <td>{{ $req->employee_id ?? '--' }}</td>
                                            <td>{{ $req->employee_name ?? '--' }}</td>
                                            <td>{{ $req->designation ?? '--' }}</td>
                                            <td>{{ $req->section ?? '--' }}</td>
                                            <td><a href="{{ route('admin.family_idcard.members', $req->first_id) }}" class="text-primary fw-medium">{{ $req->member_count }}</a></td>
                                            <td>{{ $req->card_type ?? 'Family Card' }}</td>
                                            <td class="family-idcard-actions-col">
                                                <div class="ds-act-group" role="group" aria-label="Row actions">
                                                    <a href="{{ route('admin.family_idcard.members', $req->first_id) }}" class="ds-act ds-act--view" title="View members">
                                                        <span class="ds-act__icon"><i class="bi bi-eye" aria-hidden="true"></i></span>
                                                        <span class="ds-act__label">View</span>
                                                    </a>
                                                    @if(($req->id_status ?? 1) === 3)
                                                    <form action="{{ route('admin.family_idcard.restore', $req->first_id) }}" method="POST" class="ds-act-form" onsubmit="return confirm('Restore this request?');">
                                                        @csrf
                                                        <button type="submit" class="ds-act ds-act--edit" title="Restore">
                                                            <span class="ds-act__icon"><i class="bi bi-arrow-counterclockwise" aria-hidden="true"></i></span>
                                                            <span class="ds-act__label">Restore</span>
                                                        </button>
                                                    </form>
                                                    @endif
                                                </div>
                                            </td>
                                        </tr>
                                    @empty
                                        <tr>
                                            <td colspan="9">
                                                <div class="ds-empty-state">
                                                    <i class="bi bi-archive" aria-hidden="true"></i>
                                                    <p class="mb-0">No archived requests.</p>
                                                </div>
                                            </td>
                                        </tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    </div>
                    @if($archivedRequests->count() > 0)
                        <div class="programme-dt-footer d-flex flex-wrap align-items-center justify-content-between gap-3 mt-3 no-print">
                            <div class="programme-dt-pagination">{{ $archivedRequests->links('vendor.pagination.custom') }}</div>
                            <div class="ds-footer-count ms-lg-auto">Showing {{ $archivedRequests->firstItem() ?? 0 }}–{{ $archivedRequests->lastItem() ?? 0 }} of {{ number_format($archivedRequests->total()) }} items</div>
                        </div>
                    @endif
                </div>
            </div>
        </div>
    </div>
</div>

<style>
    /* Print-only header: hidden on screen */
    .family-idcard-print-header { display: none !important; }
    @media print {
        body * { visibility: hidden !important; }
        .family-idcard-print-area,
        .family-idcard-print-area * { visibility: visible !important; }
        .family-idcard-print-area .no-print,
        .family-idcard-print-area .no-print * { visibility: hidden !important; display: none !important; }
        /* Show only the tab panel that is active when print was triggered (set by beforeprint) */
        .family-idcard-print-area.printing-archive .tab-pane#active-panel { display: none !important; visibility: hidden !important; }
        .family-idcard-print-area.printing-active .tab-pane#archive-panel { display: none !important; visibility: hidden !important; }
        .family-idcard-print-area {
            position: absolute !important;
            left: 0 !important;
            top: 0 !important;
            width: 100% !important;
            margin: 0 !important;
            padding: 12px !important;
            background: #fff !important;
        }
        .family-idcard-print-header {
            display: block !important;
            visibility: visible !important;
            margin-bottom: 14px !important;
            padding: 0 0 10px 0 !important;
            border-bottom: 2px solid #004384 !important;
        }
        .family-idcard-print-header-lbsnaa .family-idcard-print-header-top {
            display: flex !important;
            align-items: center !important;
            gap: 12px !important;
            margin-bottom: 8px !important;
        }
        .family-idcard-print-header-lbsnaa .family-idcard-print-logo {
            height: 44px !important;
            width: auto !important;
            max-width: 140px !important;
            object-fit: contain !important;
        }
        .family-idcard-print-header-lbsnaa .family-idcard-print-title-block h5 {
            font-size: 14px !important;
            color: #004384 !important;
            font-weight: 700 !important;
            margin: 0 !important;
        }
        .family-idcard-print-header-lbsnaa .family-idcard-print-sub {
            font-size: 12px !important;
            color: #000 !important;
            font-weight: 600 !important;
            margin-top: 2px !important;
        }
        .family-idcard-print-header-lbsnaa .family-idcard-print-meta {
            font-size: 10px !important;
            color: #333 !important;
            display: flex !important;
            justify-content: space-between !important;
            flex-wrap: wrap !important;
            gap: 4px !important;
        }
        .family-idcard-print-header p { font-size: 11px !important; margin: 2px 0 !important; color: #000 !important; }
        .family-idcard-print-area .card { border: 1px solid #000 !important; box-shadow: none !important; background: #fff !important; }
        .family-idcard-print-area .table-responsive { overflow: visible !important; }
        .family-idcard-print-area .family-idcard-table {
            width: 100% !important;
            font-size: 11px !important;
            border-collapse: collapse !important;
            color: #000 !important;
        }
        .family-idcard-print-area .family-idcard-table thead { display: table-header-group !important; }
        .family-idcard-print-area .family-idcard-table th,
        .family-idcard-print-area .family-idcard-table td {
            border: 1px solid #000 !important;
            padding: 5px 6px !important;
            color: #000 !important;
            background: #fff !important;
        }
        .family-idcard-print-area .family-idcard-table thead th {
            background: #e9ecef !important;
            color: #000 !important;
            -webkit-print-color-adjust: exact !important;
            print-color-adjust: exact !important;
        }
        .family-idcard-print-area .family-idcard-table tbody tr { page-break-inside: avoid !important; }
        .family-idcard-print-area .family-idcard-table a { color: #000 !important; text-decoration: none !important; }
        .family-idcard-print-area .family-idcard-actions-col { display: none !important; }
    }
</style>

<script>
document.addEventListener('DOMContentLoaded', function() {
    // Initialize Bootstrap tabs - show Active tab by default
    const activeTabButton = document.getElementById('active-tab');
    if (activeTabButton) {
        const tab = new bootstrap.Tab(activeTabButton);
        tab.show();
    }

    // Auto-submit filter form when per_page changes
    const perPageSelect = document.getElementById('per_page');
    if (perPageSelect) {
        perPageSelect.addEventListener('change', function() {
            document.getElementById('filterForm').submit();
        });
    }

    // Before print: set print header and mark which tab to show so only that tab prints
    window.addEventListener('beforeprint', function() {
        var container = document.querySelector('.family-idcard-print-area');
        var infoEl = document.getElementById('familyIdcardPrintTabInfo');
        var activePanel = document.getElementById('active-panel');
        var isActive = activePanel && activePanel.classList.contains('show') && activePanel.classList.contains('active');
        if (container) {
            container.classList.remove('printing-active', 'printing-archive');
            container.classList.add(isActive ? 'printing-active' : 'printing-archive');
        }
        if (infoEl) {
            if (isActive) {
                var first = {{ $activeRequests->firstItem() ?? 0 }};
                var last = {{ $activeRequests->lastItem() ?? 0 }};
                var total = {{ $activeRequests->total() }};
                infoEl.textContent = 'Active: Showing ' + first + ' to ' + last + ' of ' + total + ' entries';
            } else {
                var first = {{ $archivedRequests->firstItem() ?? 0 }};
                var last = {{ $archivedRequests->lastItem() ?? 0 }};
                var total = {{ $archivedRequests->total() }};
                infoEl.textContent = 'Archive: Showing ' + first + ' to ' + last + ' of ' + total + ' entries';
            }
        }
    });
    window.addEventListener('afterprint', function() {
        var container = document.querySelector('.family-idcard-print-area');
        if (container) container.classList.remove('printing-active', 'printing-archive');
    });

    // --- Export: respect currently visible tab (Active / Archive) ---
    (function () {
        var currentTab = 'active';
        var activeTabBtn = document.getElementById('active-tab');
        var archiveTabBtn = document.getElementById('archive-tab');

        function updateExportLinks() {
            var excelLink = document.getElementById('familyIdcardExportExcel');
            var pdfLink = document.getElementById('familyIdcardExportPdf');
            if (!excelLink || !pdfLink) return;

            [excelLink, pdfLink].forEach(function (link) {
                var base = link.getAttribute('data-base');
                if (!base) return;
                try {
                    var url = new URL(base, window.location.origin);
                    url.searchParams.set('tab', currentTab);
                    var fmt = link.id === 'familyIdcardExportPdf' ? 'pdf' : 'xlsx';
                    url.searchParams.set('format', fmt);
                    link.href = url.toString();
                } catch (e) {
                    // ignore
                }
            });
        }

        if (activeTabBtn) {
            activeTabBtn.addEventListener('shown.bs.tab', function () {
                currentTab = 'active';
                updateExportLinks();
            });
        }
        if (archiveTabBtn) {
            archiveTabBtn.addEventListener('shown.bs.tab', function () {
                currentTab = 'archive';
                updateExportLinks();
            });
        }

        updateExportLinks();
    })();
});
</script>
@endsection
