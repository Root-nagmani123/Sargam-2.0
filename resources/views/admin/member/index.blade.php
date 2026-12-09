@extends('admin.layouts.master')

@section('title', 'Member')

@push('styles')
{{-- Select2's own stylesheet. The local copy, not the CDN — the library is
     already vendored (its JS ships from admin/layouts/footer.blade.php), so a
     CDN link would only add a round trip and an offline failure mode.
     The chip and panel styling lives with the rest of the programme-dt filter
     chrome in custom.css, under .programme-dt-filter-select /
     .programme-dt-filter-dropdown. --}}
<link rel="stylesheet" href="{{ asset('admin_assets/libs/select2/dist/css/select2.min.css') }}">
{{-- MUST come after select2.min.css — it overrides it. Supplies the chevron
     caret, the panel, the search box and the z-index that clears modals;
     custom.css then trims it to the 40px programme-dt chip. --}}
<link rel="stylesheet" href="{{ asset('css/select2-theme.css') }}?v={{ @filemtime(public_path('css/select2-theme.css')) ?: time() }}">
<style>
    /* Page-scoped only — tokens come from public/css/sargam-app.css (docs/design.md).
       Everything else on this screen is the shared programme-dt chrome in custom.css. */

    /* Status column — soft badge. The theme ships the *-subtle backgrounds but not
       the matching text-*-emphasis colours, so the label would render black. */
    .member-index-page .status-pill {
        font-size: 0.75rem;
        font-weight: 600;
        padding: 0.35rem 0.7rem;
        letter-spacing: 0.01em;
    }

    .member-index-page .status-pill.bg-success-subtle {
        color: #146c43;
    }

    .member-index-page .status-pill.bg-danger-subtle {
        color: #b02a37;
    }

    /* Action column — Edit · View · switch · Delete as equal-width icon-over-label
       stacks. Equal min-width keeps the glyph row on one baseline regardless of
       caption length ("Edit" vs "Deactivate"). */
    .member-index-page .mbr-act-group {
        display: inline-flex;
        align-items: stretch;
        justify-content: center;
        gap: 2px;
    }

    /* The Actions cell is the widest thing on the row; trimming its own padding
       keeps all four stacks inside the panel instead of clipping Delete. */
    .member-index-page .programme-dt-table thead th:last-child,
    .member-index-page .programme-dt-table tbody td:last-child {
        padding-left: var(--ds-space-1, 0.25rem);
        padding-right: var(--ds-space-1, 0.25rem);
    }

    .member-index-page .mbr-act {
        display: inline-flex;
        flex-direction: column;
        align-items: center;
        justify-content: flex-start;
        gap: 4px;
        /* wide enough for the longest caption ("Deactivate") so no stack is
           sized by its own text — every column must measure the same. */
        min-width: 58px;
        padding: 0;
        margin: 0;
        border: 0;
        background: transparent;
        border-radius: var(--ds-radius, 4px);
        font-size: 0.68rem;
        font-weight: 500;
        line-height: 1;
        text-decoration: none;
        cursor: pointer;
    }

    .member-index-page .mbr-act:focus-visible {
        outline: 0;
        box-shadow: var(--ds-focus-ring, 0 0 0 0.2rem rgba(0, 67, 132, 0.2));
    }

    .member-index-page .mbr-act__icon {
        display: flex;
        align-items: center;
        justify-content: center;
        height: 22px;
    }

    .member-index-page .mbr-act__icon > i {
        font-size: 1.1rem;
        line-height: 1;
    }

    .member-index-page .mbr-act__icon .form-check-input {
        margin: 0;
        float: none;
    }

    .member-index-page .mbr-act__label {
        white-space: nowrap;
    }

    .member-index-page .mbr-act--edit {
        color: #2563eb;
    }

    .member-index-page .mbr-act--view {
        color: var(--ds-primary, #004384);
    }

    .member-index-page .mbr-act--print {
        color: #475467;
    }

    .member-index-page .mbr-act--del {
        color: var(--bs-danger, #b12923);
    }

    .member-index-page .mbr-act--toggle {
        color: #475467;
    }

    .member-index-page .mbr-act--del.is-disabled {
        color: #98a2b3;
        opacity: 0.65;
        cursor: not-allowed;
    }

    .member-index-page .mbr-act:hover:not(.is-disabled) .mbr-act__label {
        text-decoration: underline;
    }

    .member-index-page .mbr-download-btn {
        text-decoration: none;
    }

    /* ---- Filter toolbar layout ------------------------------------------------
       Layout only — the chip styling stays in custom.css (.programme-dt-*).

       Wide:    Filters [Type][Group][Dept][Status] [Reset]   [Columns][Search]
       Medium:  Filters [Type][Group][Dept][Status] [Reset]
                                                    [Columns][Search]
       Narrow:  Filters [Type ][Group ]                (2 × 2)
                        [Dept ][Status]
                                                    [Columns][Search]
       Phone:   Filters / one select per line / Columns + Search full width

       The steps follow the toolbar's own width (container queries), not the
       viewport's: the left sidebar open or closed changes the space by ~300px
       at the same screen size. Without container-query support it degrades to
       the wide/medium flex-wrap layout, which still works. */
    .member-index-page .mbr-toolbar {
        container: mbr-toolbar / inline-size;
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 0.75rem 1rem;
    }

    .member-index-page .mbr-filter-row {
        container: mbr-filters / inline-size;
        flex: 1 1 620px;
        min-width: 0;
        display: flex;
        align-items: center;
        gap: 0.75rem;
    }

    .member-index-page .mbr-filter-grid {
        flex: 1 1 auto;
        min-width: 0;
        display: grid;
        grid-template-columns: repeat(4, minmax(0, 1fr));
        gap: 0.75rem;
    }

    /* custom.css fixes the chip at 180px; inside the grid the column sets it. */
    .member-index-page .mbr-filter-grid .programme-dt-filter-select {
        width: auto;
        min-width: 0;
    }

    /* custom.css makes Reset 100% wide under 768px; here it sizes to its label. */
    .member-index-page .mbr-filter-row .programme-dt-btn-reset {
        flex: 0 0 auto;
        width: auto;
    }

    .member-index-page .mbr-tools-row {
        flex: 0 0 auto;
        margin-left: auto;
        display: flex;
        align-items: center;
        gap: 0.5rem;
    }

    .member-index-page .mbr-tools-row .programme-dt-btn-columns {
        flex: 0 0 auto;
    }

    /* custom.css makes the search 100% wide under 992px, which would push it
       below Columns; it stays a fixed width beside it instead. */
    .member-index-page .mbr-tools-row .programme-dt-search {
        flex: 0 0 260px;
        width: 260px;
    }

    @container mbr-filters (max-width: 640px) {
        .member-index-page .mbr-filter-grid {
            grid-template-columns: repeat(2, minmax(0, 1fr));
        }
    }

    @container mbr-filters (max-width: 400px) {
        .member-index-page .mbr-filter-grid {
            grid-template-columns: minmax(0, 1fr);
        }
    }

    @container mbr-toolbar (max-width: 560px) {
        .member-index-page .mbr-filter-row {
            flex-basis: 100%;
            flex-direction: column;
            align-items: stretch;
        }

        .member-index-page .mbr-filter-row .programme-dt-btn-reset {
            align-self: flex-start;
        }

        .member-index-page .mbr-tools-row {
            flex: 1 1 100%;
            margin-left: 0;
        }

        .member-index-page .mbr-tools-row .programme-dt-search {
            flex: 1 1 auto;
            width: auto;
        }
    }
</style>
@endpush

@section('setup_content')
<div class="container-fluid member-index-page">
    <x-breadcrum title="Member" :showBack="false">
        <a href="{{ route('member.create') }}"
            class="btn btn-primary d-inline-flex align-items-center gap-2 px-4 py-2 rounded-1 fw-semibold shadow-sm">
            <i class="bi bi-plus-lg" aria-hidden="true"></i>
            <span>Add Member</span>
        </a>
    </x-breadcrum>

    <div id="status-msg"></div>

    {{-- Status tabs left, export row right, both above the card
         (docs/new-design-index-page.md §1). The tabs are JS filters, not links:
         they set ?status_filter= on the grid's ajax and on every export href, and
         MemberDataTable::resolveStatusFilter() whitelists it (all / active /
         inactive) for the query, the cache key and the export alike. The initial
         tab honours a deep-linked ?status_filter= through that same method.

         Print sits beside Download, not inside it — it opens a page rather than
         saving a file. Both are server-side exports off the same query, and the
         JS below keeps every href carrying the search box and the Columns modal,
         so what you get always matches what is on screen. --}}
    {{-- Rendered only for an account the export gate admits. The row-level View
         and Print links in the grid are gated on the same decision, from the
         same method; leaving these five toolbar controls out of that check gave
         every non-entitled user a Download menu and a Print button whose only
         outcome was a 403 error page - a dead button that reports a permission
         failure, which is the thing the gate was built to avoid.
         See App\Http\Middleware\EnsureMemberPiiAccess::grantsAccess().
         The tabs are outside that check: filtering the list is not an export. --}}
    @php($memberStatusTab = \App\DataTables\MemberDataTable::resolveStatusFilter())
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-3">
        <ul class="nav nav-pills gap-2 p-1 rounded-1 programme-status-tabs bg-white mb-0"
            role="group" aria-label="Filter members by status">
            @foreach (['' => 'All', 'active' => 'Active', 'inactive' => 'Inactive'] as $tabValue => $tabLabel)
                <li class="nav-item" role="presentation">
                    <button type="button"
                        class="nav-link rounded-1 px-4 py-2 fw-semibold programme-status-pill member-status-tab {{ $memberStatusTab === $tabValue ? 'active' : '' }}"
                        data-member-status="{{ $tabValue }}"
                        aria-pressed="{{ $memberStatusTab === $tabValue ? 'true' : 'false' }}">{{ $tabLabel }}</button>
                </li>
            @endforeach
        </ul>

        @if (\App\Http\Middleware\EnsureMemberPiiAccess::grantsAccess())
        <div class="d-flex flex-wrap align-items-center gap-2">
        <div class="dropdown">
            <button type="button"
                class="btn programme-dt-btn-columns mbr-download-btn dropdown-toggle border-0 text-primary"
                id="memberDownloadBtn" data-bs-toggle="dropdown" aria-expanded="false">
                <i class="bi bi-download" aria-hidden="true"></i>
                <span>Download</span>
            </button>
            <ul class="dropdown-menu dropdown-menu-end shadow-sm border-0 rounded-1 py-2"
                aria-labelledby="memberDownloadBtn">
                <li>
                    <a class="dropdown-item d-flex align-items-center gap-2 mx-2 rounded-1 py-2 member-export-link"
                        data-export-format="csv" href="{{ route('member.export', 'csv') }}">
                        <i class="bi bi-filetype-csv text-success" aria-hidden="true"></i>
                        <span>Download CSV</span>
                    </a>
                </li>
                <li>
                    <a class="dropdown-item d-flex align-items-center gap-2 mx-2 rounded-1 py-2 member-export-link"
                        data-export-format="excel" href="{{ route('member.export', 'excel') }}">
                        <i class="bi bi-file-earmark-spreadsheet text-success" aria-hidden="true"></i>
                        <span>Download Excel</span>
                    </a>
                </li>
                <li>
                    <a class="dropdown-item d-flex align-items-center gap-2 mx-2 rounded-1 py-2 member-export-link"
                        data-export-format="pdf" href="{{ route('member.export', 'pdf') }}">
                        <i class="bi bi-filetype-pdf text-danger" aria-hidden="true"></i>
                        <span>Download PDF</span>
                    </a>
                </li>
                <li><hr class="dropdown-divider"></li>
                <li>
                    {{-- The pre-existing full-profile dump: every employee_master
                         column, unfiltered. A different report, not a format of
                         the ones above, so it is listed apart from them. --}}
                    <a class="dropdown-item d-flex align-items-center gap-2 mx-2 rounded-1 py-2"
                        href="{{ route('member.excel.export') }}">
                        <i class="bi bi-database-down text-secondary" aria-hidden="true"></i>
                        <span>Full Details (Excel)</span>
                    </a>
                </li>
            </ul>
        </div>

        <a class="btn programme-dt-btn-columns mbr-download-btn border-0 text-primary member-export-link"
            id="memberPrintBtn" data-export-format="print" href="{{ route('member.export', 'print') }}"
            target="_blank" rel="noopener" title="Print the filtered list">
            <i class="bi bi-printer" aria-hidden="true"></i>
            <span>Print</span>
        </a>
        </div>
        @endif
    </div>

    <div class="card border-0 shadow-sm rounded-1 overflow-hidden">
        <div class="card-body p-3 p-md-4">
            <div class="programme-dt-toolbar mbr-toolbar mb-4">
                {{-- Type / Group / Department. Server-side filters, not DataTables
                     column search: they change the query the grid, the exports and
                     the print sheet all run, so the three can never disagree.
                     Classes are the shared programme-dt chrome (custom.css), same
                     as the Attendance toolbar. --}}
                {{-- Row 1: label + the four selects in an equal-width grid (4 / 2 / 1
                     columns by breakpoint, see .mbr-filter-grid above), so no select
                     is ever left alone on a line. Row 2: Columns + Search. --}}
                <div class="mbr-filter-row">
                    <span class="programme-dt-filters-label">Filters</span>

                    <div class="mbr-filter-grid">
                    <div class="programme-dt-filter-select">
                        <select id="memberFilterType" class="form-select member-filter" data-filter-key="type_filter"
                            aria-label="Filter by employee type">
                            <option value="">All Types</option>
                            @foreach ($employeeTypes as $pk => $name)
                                <option value="{{ $pk }}">{{ $name }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="programme-dt-filter-select">
                        <select id="memberFilterGroup" class="form-select member-filter" data-filter-key="group_filter"
                            aria-label="Filter by employee group">
                            <option value="">All Groups</option>
                            @foreach ($employeeGroups as $pk => $name)
                                <option value="{{ $pk }}">{{ $name }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="programme-dt-filter-select">
                        <select id="memberFilterDepartment" class="form-select member-filter"
                            data-filter-key="department_filter" aria-label="Filter by department">
                            <option value="">All Departments</option>
                            @foreach ($departments as $pk => $name)
                                <option value="{{ $pk }}">{{ $name }}</option>
                            @endforeach
                        </select>
                    </div>

                    {{-- Status. Mirrors the All / Active / Inactive tabs above:
                         both drive the same status_filter, and the JS keeps them
                         in step. Deliberately NOT .member-filter — the status is
                         sent once, from memberStatusTab(), not twice. --}}
                    <div class="programme-dt-filter-select">
                        <select id="memberFilterStatus" class="form-select member-status-filter"
                            aria-label="Filter by status">
                            {{-- "All Status" ('') is both the placeholder and the "no
                                 status filter" choice. Select2 is initialised without a
                                 placeholder option, so the '' entry stays in the list. --}}
                            @foreach (['' => 'All Status', 'active' => 'Active', 'inactive' => 'Inactive'] as $statusValue => $statusLabel)
                                <option value="{{ $statusValue }}" @selected($memberStatusTab === $statusValue)>{{ $statusLabel }}</option>
                            @endforeach
                        </select>
                    </div>
                    </div>

                    <button type="button" class="btn programme-dt-btn-reset d-none" id="memberResetFilters">
                        Reset Filters
                    </button>
                </div>

                <div class="mbr-tools-row">
                    <button type="button" class="btn programme-dt-btn-columns" id="memberBtnColumns"
                        data-bs-toggle="modal" data-bs-target="#memberColumnVisibilityModal"
                        title="Show / hide columns">
                        <span>Columns</span>
                        <i class="bi bi-layout-three-columns" aria-hidden="true"></i>
                    </button>
                    <div id="memberDtSearch" class="programme-dt-search" data-dt-search-for="member-table"></div>
                </div>
            </div>

            <div class="programme-dt-panel">
                <div class="table-responsive">
                    {!! $dataTable->table(['class' => 'table table-hover align-middle mb-0 w-100 programme-dt-table']) !!}
                </div>
                <div id="memberDtFooter"
                    class="programme-dt-footer d-flex flex-wrap align-items-center justify-content-between gap-3"
                    data-dt-footer-for="member-table"></div>
            </div>
        </div>
    </div>

    <!-- Column Visibility Modal -->
    <div class="modal fade" id="memberColumnVisibilityModal" tabindex="-1"
        aria-labelledby="memberColumnVisibilityLabel" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered">
            <div class="modal-content rounded-4 border-0 shadow">
                <div class="modal-header border-0 pb-2">
                    <h5 class="modal-title fw-bold" id="memberColumnVisibilityLabel">Column Visibility</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body pt-0">
                    <hr class="mt-0">
                    <div class="row g-3" id="memberColumnToggleGrid"></div>
                </div>
                <div class="modal-footer border-0">
                    <button type="button" class="btn btn-outline-primary rounded-3 px-4" data-bs-dismiss="modal">Close</button>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
{{ $dataTable->scripts() }}

{{-- Search box, pagination and the "Showing N of M items" count are relocated into
     #memberDtSearch / #memberDtFooter by the global enhancer
     (public/js/datatable-global-ui.js) via the data-dt-search-for /
     data-dt-footer-for hooks above. Do NOT add a page-local copy of that logic. --}}

<script>
$(function () {
    var MEMBER_TABLE = '#member-table';

    /* ---- Column show / hide (DataTables API) ------------------------------- */
    // Labels are stored, never indices: adding a column later would silently shift
    // every saved index and hide the wrong column (docs/column-visibility.md §3).
    var memberColStorageKey = 'sargam.member.hiddenColumns.v1.{{ auth()->id() ?? 'guest' }}';

    function memberGetHiddenCols() {
        try {
            var raw = localStorage.getItem(memberColStorageKey);
            var arr = raw ? JSON.parse(raw) : [];
            return Array.isArray(arr) ? arr : [];
        } catch (e) {
            return [];
        }
    }

    function memberPersistHiddenCols(arr) {
        try { localStorage.setItem(memberColStorageKey, JSON.stringify(arr)); } catch (e) {}
    }

    function memberColTitle(col) {
        return $(col.header()).text().replace(/\s+/g, ' ').trim();
    }

    /* ---- Export links follow the screen ------------------------------------ */
    // Header label -> the export column key MemberController::exportColumnDefs()
    // knows. "Actions" has no export column, so it is absent by design.
    var MEMBER_EXPORT_KEYS = {
        'S.No.': 'sno',
        'Employee Name': 'employee_name',
        'Employee ID': 'employee_id',
        'Employee Type': 'employee_type',
        'Employee Group': 'employee_group',
        'Department': 'department',
        'Mobile No': 'mobile_no',
        'Email': 'email',
        'Status': 'status'
    };
    var MEMBER_EXPORT_KEY_COUNT = Object.keys(MEMBER_EXPORT_KEYS).length;

    /* ---- Type / Group / Department filters --------------------------------- */
    // One source of truth for what is applied: the selects themselves. The grid
    // ajax, the export links and the Reset button all read this, so none of them
    // can drift from the others.
    function memberActiveFilters() {
        var out = {};
        $('.member-filter').each(function () {
            var value = $.trim($(this).val() || '');
            if (value) {
                out[$(this).data('filter-key')] = value;
            }
        });
        return out;
    }

    // Reset only means something once something is applied.
    function memberSyncResetBtn() {
        var nothingApplied = Object.keys(memberActiveFilters()).length === 0 && memberStatusTab() === '';
        $('#memberResetFilters').toggleClass('d-none', nothingApplied);
    }

    // Yajra owns the ajax URL, so the filters ride along on each request rather
    // than being baked into it. MemberDataTable::resolveFilters() reads them, and
    // they are part of the Redis cache fingerprint — without that every filter
    // combination would be served the first one's cached rows.
    $(document).on('preXhr.dt', function (e, settings, data) {
        if (!settings.nTable || settings.nTable.id !== 'member-table') {
            return;
        }
        var filters = memberActiveFilters();
        ['type_filter', 'group_filter', 'department_filter'].forEach(function (key) {
            data[key] = filters[key] || '';
        });
        data.status_filter = memberStatusTab();
    });

    /* ---- All / Active / Inactive tabs -------------------------------------- */
    // The active tab is the single source of truth; '' means All.
    function memberStatusTab() {
        return String($('.member-status-tab.active').data('member-status') || '');
    }

    // Point both status controls (tabs + Status dropdown) at one value without
    // applying it. 'change.select2' only redraws the widget — a plain 'change'
    // would bounce back into the dropdown's own handler.
    function memberSetStatus(status) {
        status = String(status || '');
        $('.member-status-tab').each(function () {
            var on = String($(this).data('member-status') || '') === status;
            $(this).toggleClass('active', on).attr('aria-pressed', on ? 'true' : 'false');
        });
        $('#memberFilterStatus').val(status).trigger('change.select2');
    }

    $(document).on('click', '.member-status-tab', function () {
        var $tab = $(this);
        if ($tab.hasClass('active')) {
            return;
        }
        memberSetStatus($tab.data('member-status'));
        memberApplyFilters();
    });

    $(document).on('change', '#memberFilterStatus', function () {
        var status = String($(this).val() || '');
        if (status === memberStatusTab()) {
            return;
        }
        memberSetStatus(status);
        memberApplyFilters();
    });

    // Everything that has to happen once, after any filter changes.
    function memberApplyFilters() {
        memberSyncResetBtn();
        window.memberSyncExportLinks();
        if ($.fn.DataTable.isDataTable(MEMBER_TABLE)) {
            // resetPaging=true: page 7 of the unfiltered list is usually past the
            // end of the filtered one, which would come back empty and read as
            // "this filter matches nothing".
            $(MEMBER_TABLE).DataTable().ajax.reload(null, true);
        }
    }

    // Select2 re-fires the native `change` on the original <select>, so this one
    // handler serves both the plain control and the widget.
    $(document).on('change', '.member-filter', memberApplyFilters);

    $('#memberResetFilters').on('click', function () {
        // 'change.select2' is the namespaced event the widget listens on to
        // redraw. A plain .val('') would clear the underlying <select> while the
        // widget kept showing the old label; a plain .trigger('change') would
        // redraw but also run memberApplyFilters once PER select — three
        // reloads for one click. This redraws all three, then applies once.
        $('.member-filter').val('').trigger('change.select2');
        memberSetStatus('');
        memberApplyFilters();
    });

    /* ---- Searchable filter dropdowns (Select2) ----------------------------- */
    // 71 departments is past the point where a native <select> is usable, so each
    // filter becomes type-to-search, through the shared public/js/dropdown-search.js
    // helper rather than a second Select2 setup of our own.
    //
    // Per-select, not initAll(): one shared options object would give all three
    // the same placeholder. Each takes its own from the "All …" option the markup
    // already carries, and that same option is allowClear's empty value — so
    // there is exactly one definition of "no filter".
    (function initMemberFilterSelect2() {
        if (typeof DropdownSearch === 'undefined' || !$.fn.select2) {
            return; // native <select> still works; it is just not searchable
        }
        // Status: three fixed options. No Select2 placeholder (it would hide the
        // '' "All Status" entry from the list); the closed box instead renders
        // "All Status" in the same placeholder style as "All Types" etc.
        DropdownSearch.init($('#memberFilterStatus'), {
            placeholder: null,
            allowClear: false,
            minimumResultsForSearch: Infinity,
            templateSelection: function (item) {
                if (!item.id) {
                    return $('<span class="select2-selection__placeholder"></span>').text(item.text);
                }
                return item.text;
            },
            width: '100%',
            dropdownParent: $('body'),
            dropdownCssClass: 'programme-dt-filter-dropdown'
        });

        $('.member-filter').each(function () {
            var $sel = $(this);
            DropdownSearch.init($sel, {
                placeholder: $.trim($sel.find('option[value=""]').first().text()) || 'Select',
                allowClear: true,
                width: '100%',
                // MUST be set. The helper defaults to the nearest .card-body, and
                // this toolbar sits inside a `.card.overflow-hidden` — the panel
                // would be clipped at the card edge. On <body> it never is.
                dropdownParent: $('body'),
                // The panel is no longer a descendant of .programme-dt-filter-select,
                // so its styling in custom.css hangs off this class instead.
                dropdownCssClass: 'programme-dt-filter-dropdown'
            });
        });
    })();

    // Select2 copies the selected text into a native `title`, which pops a stray
    // "All Types" box on hover. Drop it only when the text fits — a truncated
    // long department name keeps its tooltip so the full name is still readable.
    // Delegated, because Select2 rewrites the title on every change.
    $(document).on('mouseenter', '.member-index-page .programme-dt-filter-select .select2-selection__rendered', function () {
        if (this.scrollWidth <= this.clientWidth) {
            this.removeAttribute('title');
        }
    });

    window.memberSyncExportLinks = function () {
        var hidden = memberGetHiddenCols();
        var keys = [];
        Object.keys(MEMBER_EXPORT_KEYS).forEach(function (label) {
            if (hidden.indexOf(label) === -1) {
                keys.push(MEMBER_EXPORT_KEYS[label]);
            }
        });

        var search = $.trim($('#memberDtSearch input[type="search"]').val() || '');
        var filters = memberActiveFilters();
        var status = memberStatusTab();

        $('.member-export-link').each(function () {
            var url = new URL(this.href, window.location.origin);
            url.search = '';
            if (search) {
                url.searchParams.set('q', search);
            }
            // Same keys the grid's ajax sends, so a download reproduces exactly
            // the rows on screen rather than the whole table.
            Object.keys(filters).forEach(function (key) {
                url.searchParams.set(key, filters[key]);
            });
            if (status) {
                url.searchParams.set('status_filter', status);
            }
            // Omit ?cols= entirely while nothing is hidden — the server reads
            // "no cols" as "every column".
            if (keys.length && keys.length !== MEMBER_EXPORT_KEY_COUNT) {
                url.searchParams.set('cols', keys.join(','));
            }
            this.href = url.toString();
        });
    };

    // The search box is moved into #memberDtSearch by the global enhancer, so it
    // is bound through the document rather than directly.
    $(document).on('input search', '#memberDtSearch input[type="search"]', function () {
        window.memberSyncExportLinks();
    });

    function setupMemberColumns(dt) {
        if (!dt) {
            return;
        }

        var hidden = memberGetHiddenCols();

        dt.columns().every(function () {
            var title = memberColTitle(this);
            this.visible(!title || hidden.indexOf(title) === -1, false);
        });
        dt.columns.adjust();

        var $grid = $('#memberColumnToggleGrid');
        if (!$grid.length) {
            return;
        }
        $grid.empty();

        dt.columns().every(function () {
            var idx = this.index();
            var title = memberColTitle(this);
            if (!title) {
                return;
            }

            var inputId = 'membercolvis_' + idx;
            var $cell = $('<div class="col-12 col-sm-6 col-md-4"></div>');
            var $label = $('<label class="colvis-item d-flex align-items-center gap-2 border rounded-1 px-3 py-2 mb-0 w-100"></label>')
                .attr('for', inputId);
            var $cb = $('<input type="checkbox" class="form-check-input m-0">')
                .attr('id', inputId)
                .prop('checked', hidden.indexOf(title) === -1);

            $cb.on('change', function () {
                var h = memberGetHiddenCols();
                var pos = h.indexOf(title);
                if (this.checked) {
                    if (pos !== -1) h.splice(pos, 1);
                } else if (pos === -1) {
                    h.push(title);
                }
                memberPersistHiddenCols(h);
                dt.column(idx).visible(this.checked, false);
                dt.columns.adjust();
                window.memberSyncExportLinks();
            });

            $label.append($cb).append($('<span></span>').text(title));
            $cell.append($label);
            $grid.append($cell);
        });

        // Stamp ?cols= now that the saved visibility has been applied.
        memberSyncResetBtn();
        window.memberSyncExportLinks();
    }

    // Yajra initialises the table itself. Handle both orders: if it is already up
    // we build now, otherwise init.dt fires for us. Both paths are idempotent.
    $(document).on('init.dt', function (e, settings) {
        if (settings.nTable && settings.nTable.id === 'member-table') {
            setupMemberColumns(new $.fn.dataTable.Api(settings));
        }
    });

    if ($.fn.DataTable.isDataTable(MEMBER_TABLE)) {
        setupMemberColumns($(MEMBER_TABLE).DataTable());
    }
});
</script>

<script>
$(function () {
    function memberReloadTable() {
        if ($.fn.DataTable.isDataTable('#member-table')) {
            $('#member-table').DataTable().ajax.reload(null, false);
        }
    }

    // Status switch — it lives in the Actions stack while the badge one column over
    // is the display, so the grid is reloaded rather than the two hand-mirrored.
    $(document).on('change', '.member-status-toggle', function () {
        const $checkbox = $(this);
        const memberId = $checkbox.data('id');
        const isChecked = $checkbox.is(':checked');
        const newStatus = isChecked ? 1 : 2; // checked=Active(1), unchecked=Inactive(2)
        const actionText = isChecked ? 'activate' : 'deactivate';

        Swal.fire({
            title: 'Confirm Action',
            text: `Are you sure you want to ${actionText} this member?`,
            icon: 'warning',
            showCancelButton: true,
            confirmButtonColor: '#3085d6',
            cancelButtonColor: '#d33',
            confirmButtonText: `Yes, ${actionText}!`
        }).then((result) => {
            if (!result.isConfirmed) {
                // User cancelled, revert checkbox
                $checkbox.prop('checked', !isChecked);
                return;
            }

            $.ajax({
                url: `/member/${memberId}/toggle-status`,
                type: 'POST',
                headers: {
                    'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content'),
                    'Content-Type': 'application/json'
                },
                data: JSON.stringify({ status: newStatus }),
                dataType: 'json',
                success: function (response) {
                    if (response.success) {
                        Swal.fire({
                            icon: 'success',
                            title: 'Success',
                            text: response.message || 'Status updated.',
                            timer: 1500
                        });
                        memberReloadTable();
                    } else {
                        Swal.fire({
                            icon: 'error',
                            title: 'Error',
                            text: response.message || 'Error updating status'
                        });
                        $checkbox.prop('checked', !isChecked);
                    }
                },
                error: function (xhr) {
                    const response = xhr.responseJSON || {};

                    Swal.fire({
                        icon: 'error',
                        title: 'Error',
                        text: response.message || 'Error toggling status'
                    });
                    $checkbox.prop('checked', !isChecked);
                }
            });
        });
    });

    // Delete — only rendered as a real button when the server would allow it
    // (MemberController@destroy refuses active members).
    $(document).on('click', '.member-delete-btn', function (e) {
        e.preventDefault();

        const deleteUrl = $(this).data('delete-url');

        Swal.fire({
            title: 'Are you sure?',
            text: 'This member will be deleted. This action cannot be undone.',
            icon: 'warning',
            showCancelButton: true,
            confirmButtonColor: '#d33',
            cancelButtonColor: '#3085d6',
            confirmButtonText: 'Yes, delete it!',
            reverseButtons: true
        }).then((result) => {
            if (!result.isConfirmed) {
                return;
            }

            $.ajax({
                url: deleteUrl,
                type: 'DELETE',
                headers: {
                    'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
                },
                dataType: 'json',
                success: function (response) {
                    Swal.fire({
                        icon: 'success',
                        title: 'Success',
                        text: response.message || 'Member deleted successfully',
                        timer: 1500
                    });
                    memberReloadTable();
                },
                error: function (xhr) {
                    const response = xhr.responseJSON || {};

                    Swal.fire({
                        icon: 'error',
                        title: 'Error',
                        text: response.message || 'Error deleting member'
                    });
                }
            });
        });
    });
});
</script>
@endpush
