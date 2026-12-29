@extends('admin.layouts.master')

@section('title', 'User Management')

@push('styles')
@include('admin.layouts.partials.select2-assets')
<link rel="stylesheet" href="{{ asset('css/users-admin.css') }}?v={{ @filemtime(public_path('css/users-admin.css')) ?: time() }}">
<style>
    #usersTableContainer { transition: opacity .15s ease; }
    #usersTableContainer.users-loading { opacity: .55; pointer-events: none; }
    /* Column Visibility modal items */
    #usersColumnToggleGrid .colvis-item { cursor: pointer; transition: border-color .15s ease, background-color .15s ease; }
    #usersColumnToggleGrid .colvis-item:hover { border-color: #004384 !important; background-color: rgba(0,67,132,.04); }
    #usersColumnToggleGrid .colvis-item .form-check-input { cursor: pointer; flex-shrink: 0; }

    /* Narrower search slot so filters + Columns + search share one row. */
    @media (min-width: 992px) { .users-page .programme-dt-search { width: 240px; } }
    /* Footer rows-per-page select (Select2-backed). */
    .users-page .users-per-page-select { width: auto; min-width: 72px; border-radius: 6px; }
</style>
@endpush

@section('setup_content')
<div class="container-fluid users-page py-4">
    <x-breadcrum title="Users"></x-breadcrum>

    <x-session_message />

    {{-- Exports — ABOVE the card, right-aligned, in the same order and the same
         programme-dt-btn-columns chrome every other new-design index page uses
         (docs/new-design-index-page.md §1). These are LINKS to the server export,
         not buttons that scrape the rendered table: the grid shows one page of
         10 rows, so the old DOM-scraping Print and Download silently truncated
         every report to whatever happened to be on screen. --}}
    <div class="d-flex flex-wrap align-items-end justify-content-end gap-3 mb-3">
        <div class="d-flex flex-wrap align-items-end gap-2 users-secondary-actions">
            {{-- ?search / ?User_type / ?columns are stamped on by
                 usersUpdateExportLinks(), so a download carries the same filters
                 and columns as the grid. --}}
            <div class="dropdown">
                <button type="button"
                        class="btn programme-dt-btn-columns border-0 text-primary dropdown-toggle"
                        id="usersDownloadMenuBtn" data-bs-toggle="dropdown" aria-expanded="false"
                        title="Download this list">
                    <i class="bi bi-download" aria-hidden="true"></i><span>Download</span>
                </button>
                <ul class="dropdown-menu dropdown-menu-end programme-dt-download-menu"
                    aria-labelledby="usersDownloadMenuBtn">
                    <li>
                        <a class="dropdown-item" id="usersCsvLink"
                           href="{{ route('admin.users.export', ['format' => 'csv']) }}">
                            <i class="bi bi-filetype-csv" aria-hidden="true"></i><span>CSV</span>
                        </a>
                    </li>
                    <li>
                        <a class="dropdown-item" id="usersExcelLink"
                           href="{{ route('admin.users.export', ['format' => 'xlsx']) }}">
                            <i class="bi bi-file-earmark-excel" aria-hidden="true"></i><span>Excel</span>
                        </a>
                    </li>
                    <li>
                        <a class="dropdown-item" id="usersPdfLink"
                           href="{{ route('admin.users.export', ['format' => 'pdf']) }}">
                            <i class="bi bi-file-earmark-pdf" aria-hidden="true"></i><span>PDF</span>
                        </a>
                    </li>
                </ul>
            </div>

            {{-- Print stays OUTSIDE the dropdown: it opens a sheet rather than
                 saving a file, so it is not one of the download formats. --}}
            <a href="{{ route('admin.users.export', ['format' => 'print']) }}"
               id="usersPrintLink" target="_blank" rel="noopener"
               class="btn programme-dt-btn-columns border-0 text-primary" title="Print">
                <i class="bi bi-printer" aria-hidden="true"></i><span>Print</span>
            </a>
        </div>
    </div>

    <div class="card users-dt-card shadow-sm rounded-3 overflow-hidden border-0">
        <div class="card-body p-3 p-md-4">

            {{-- Toolbar: filters left, columns + search right (docs/new-design-index-page.md §2) --}}
            <form method="GET" id="usersFilterForm" class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-4 programme-dt-toolbar">
                <input type="hidden" name="per_page" value="{{ $perPage }}" id="usersFilterPerPage">

                <div class="d-flex flex-wrap align-items-center gap-3">
                    <span class="programme-dt-filters-label">Filters</span>

                    <div class="programme-dt-filter-select">
                        <label for="User_type" class="visually-hidden">User type</label>
                        <select name="User_type" id="User_type"
                                class="form-select select2"
                                data-placeholder="User Type"
                                aria-label="Filter by user type">
                            <option value="">User Type</option>
                            <option value="S" {{ $user_type === 'S' ? 'selected' : '' }}>Student</option>
                            <option value="E" {{ $user_type === 'E' ? 'selected' : '' }}>Employee</option>
                        </select>
                    </div>

                    <button type="button" class="btn programme-dt-btn-reset" id="resetUsersFilters">
                        Reset Filters
                    </button>
                </div>

                <div class="d-flex flex-wrap align-items-center gap-2 ms-auto">
                    <button type="button" class="btn programme-dt-btn-columns"
                        id="btnUsersColumns" data-bs-toggle="modal" data-bs-target="#usersColumnVisibilityModal"
                        title="Show / hide columns">
                        <span>Columns</span>
                        <i class="bi bi-layout-three-columns" aria-hidden="true"></i>
                    </button>

                    {{-- Live AJAX search (script below), dressed as the shared search slot. --}}
                    <div class="programme-dt-search" id="usersSearchWrap">
                        <div class="dataTables_filter">
                            <label for="usersSearch" class="mb-0">
                                <span class="visually-hidden">Search users</span>
                                <input type="text"
                                    name="search"
                                    id="usersSearch"
                                    class="form-control users-search-input"
                                    placeholder="Search..."
                                    value="{{ $search }}"
                                    autocomplete="off">
                            </label>
                        </div>
                    </div>
                </div>
            </form>

            {{-- Table + pagination (AJAX-swapped; partial reused for live search) --}}
            <div id="usersTableContainer">
                @include('admin.user_management.users._table')
            </div>

        </div>
    </div>

    <!-- Column Visibility Modal -->
    <div class="modal fade" id="usersColumnVisibilityModal" tabindex="-1" aria-labelledby="usersColumnVisibilityLabel" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered">
            <div class="modal-content ds-modal border-0 shadow">
                <div class="modal-header">
                    <h5 class="modal-title fw-bold" id="usersColumnVisibilityLabel">Column Visibility</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="row g-3" id="usersColumnToggleGrid"></div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn ds-btn-cancel" data-bs-dismiss="modal">Close</button>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    var filterForm = document.getElementById('usersFilterForm');
    var searchInput = document.getElementById('usersSearch');
    var userTypeSelect = document.getElementById('User_type');
    var resetBtn = document.getElementById('resetUsersFilters');
    var perPageHidden = document.getElementById('usersFilterPerPage');
    var container = document.getElementById('usersTableContainer');

    if (!filterForm || !container) {
        return;
    }

    var baseUrl = "{{ route('admin.users.index') }}";
    var ajaxToken = 0;

    // Build a URL from the current filter state (optionally a specific page).
    function buildUrl(pageUrl) {
        if (pageUrl) return pageUrl;
        var params = new URLSearchParams();
        if (searchInput && searchInput.value.trim() !== '') params.set('search', searchInput.value.trim());
        if (userTypeSelect && userTypeSelect.value) params.set('User_type', userTypeSelect.value);
        if (perPageHidden && perPageHidden.value) params.set('per_page', perPageHidden.value);
        var qs = params.toString();
        return baseUrl + (qs ? ('?' + qs) : '');
    }

    // Scroll the table back into view so a single pagination click is clearly
    // effective (otherwise the content swaps silently below the fold and it
    // looks like nothing happened, prompting a second click).
    function scrollTableIntoView() {
        var card = document.querySelector('.users-dt-card') || container;
        if (!card) return;
        var top = card.getBoundingClientRect().top + window.pageYOffset - 90;
        window.scrollTo({ top: top < 0 ? 0 : top, behavior: 'smooth' });
    }

    // Fetch the table partial and swap it in — no page reload.
    function loadUsers(pageUrl, scrollTop) {
        var url = buildUrl(pageUrl);
        var token = ++ajaxToken;
        container.classList.add('users-loading');
        fetch(url, { headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'text/html' } })
            .then(function (r) { return r.text(); })
            .then(function (html) {
                if (token !== ajaxToken) return; // ignore stale (out-of-order) responses
                container.innerHTML = html;
                container.classList.remove('users-loading');
                applyColumnVisibility();
                // The footer's per-page select is brand-new markup; DropdownSearch
                // only auto-initialises on DOMContentLoaded, so re-hook it here or
                // it comes back as a plain <select> after the first page change.
                if (window.DropdownSearch) { window.DropdownSearch.autoInit(); }
                // Search, user-type, reset, pagination and per-page all land here,
                // so this one call keeps every export link on the current filters.
                usersUpdateExportLinks();
                try { window.history.replaceState({}, '', url); } catch (e) {}
                if (scrollTop) scrollTableIntoView();
            })
            .catch(function () {
                container.classList.remove('users-loading');
            });
    }

    if (searchInput) {
        // Live search as you type (debounced) — and immediately on Enter.
        searchInput.addEventListener('input', function () {
            clearTimeout(searchInput._debounce);
            searchInput._debounce = setTimeout(loadUsers, 350);
        });
        searchInput.addEventListener('keydown', function (e) {
            if (e.key === 'Enter') {
                e.preventDefault();
                clearTimeout(searchInput._debounce);
                loadUsers();
            }
        });
    }

    if (userTypeSelect) {
        // jQuery, NOT addEventListener. Select2 signals a pick with
        // $(el).trigger('change'), which runs jQuery-bound handlers only — a
        // vanilla listener is never called and the grid silently stops
        // reloading. See docs/new-design-index-page.md §2.
        $(userTypeSelect).on('change', function () { loadUsers(); });
    }

    if (resetBtn) {
        resetBtn.addEventListener('click', function () {
            if (searchInput) searchInput.value = '';
            // change.select2 repaints the box; a bare .value = '' leaves it
            // still showing the cleared user type.
            if (userTypeSelect) { $(userTypeSelect).val('').trigger('change.select2'); }
            if (perPageHidden) perPageHidden.value = '10';
            loadUsers();
        });
    }

    // Delegated handlers — the table/pagination is replaced on every fetch.
    // Delegated with jQuery for the same reason as the filter above: the
    // per-page select is Select2-backed and its change never reaches a vanilla
    // listener, delegated or not.
    $(container).on('change', '#usersPerPageFooter', function () {
        if (perPageHidden) perPageHidden.value = this.value;
        loadUsers(null, true);
    });
    container.addEventListener('click', function (e) {
        var link = e.target.closest('.users-pagination-links a');
        if (link && link.getAttribute('href')) {
            e.preventDefault();
            loadUsers(link.getAttribute('href'), true);
        }
    });

    /* ---------------- Column hide / show ---------------- */
    // v2: OT Code was inserted at index 2, so indexes saved under v1 would hide the wrong column.
    var columnStorageKey = 'usersGrid:hiddenColumns:v2';
    var hiddenCols = [];
    try {
        var raw = localStorage.getItem(columnStorageKey);
        if (raw) hiddenCols = JSON.parse(raw) || [];
    } catch (e) { hiddenCols = []; }
    if (!Array.isArray(hiddenCols)) hiddenCols = [];

    function persistColumns() {
        try { localStorage.setItem(columnStorageKey, JSON.stringify(hiddenCols)); } catch (e) {}
    }

    // Show/hide each column's header + body cells by index (no DataTables here).
    function applyColumnVisibility() {
        var table = container.querySelector('#zero_config_table');
        if (!table) return;
        var headers = table.querySelectorAll('thead th');
        headers.forEach(function (th, i) {
            th.style.display = hiddenCols.indexOf(i) !== -1 ? 'none' : '';
        });
        table.querySelectorAll('tbody tr').forEach(function (tr) {
            if (tr.children.length <= 1) return; // skip the colspanned empty-state row
            Array.prototype.forEach.call(tr.children, function (td, i) {
                td.style.display = hiddenCols.indexOf(i) !== -1 ? 'none' : '';
            });
        });
    }

    // Build the modal checkboxes once from the table headers.
    function buildColumnsModal() {
        var table = container.querySelector('#zero_config_table');
        var grid = document.getElementById('usersColumnToggleGrid');
        if (!table || !grid) return;
        grid.innerHTML = '';
        table.querySelectorAll('thead th').forEach(function (th, i) {
            var header = (th.textContent || '').trim();
            if (!header) return;
            var id = 'usercolvis_' + i;
            var cell = document.createElement('div');
            cell.className = 'col-12 col-sm-6 col-md-4';
            var label = document.createElement('label');
            label.className = 'colvis-item d-flex align-items-center gap-2 border rounded-3 px-3 py-2 mb-0 w-100';
            label.setAttribute('for', id);
            var cb = document.createElement('input');
            cb.type = 'checkbox';
            cb.className = 'form-check-input m-0';
            cb.id = id;
            cb.checked = hiddenCols.indexOf(i) === -1;
            cb.addEventListener('change', function () {
                var pos = hiddenCols.indexOf(i);
                if (cb.checked) { if (pos !== -1) hiddenCols.splice(pos, 1); }
                else { if (pos === -1) hiddenCols.push(i); }
                persistColumns();
                applyColumnVisibility();
                usersUpdateExportLinks();
            });
            var span = document.createElement('span');
            span.textContent = header;
            label.appendChild(cb);
            label.appendChild(span);
            cell.appendChild(label);
            grid.appendChild(cell);
        });
    }

    buildColumnsModal();
    applyColumnVisibility();

    /* ---------------- Export links ----------------
       Print, Download, Excel and PDF are server-side: one query, one column list,
       every matching row. The old handlers here cloned the rendered <table>,
       which is a single page of 10 rows, so a "complete list" print or download
       quietly stopped at 10 users no matter how many actually matched.

       All four have to be re-stamped whenever the search, the user-type filter or
       the visible columns change, or a download would carry the state the page
       was FIRST loaded with. */

    /* Header index -> the export key the server understands
       (UserController::adminUsersExportColumns()). Positional: null marks a
       column that is not in the export list at all — S. No., which the export
       generates itself, and Action.
       ⚠️ Adding a column to _table.blade.php means adding an entry here too. */
    var USERS_EXPORT_COLUMN_KEYS = [null, 'username', 'ot_code', 'name', 'email', 'mobile', 'usertype', 'roles', null];
    var USERS_EXPORT_KEY_COUNT = USERS_EXPORT_COLUMN_KEYS.filter(Boolean).length;

    function usersUpdateExportLinks() {
        var keys = [];
        USERS_EXPORT_COLUMN_KEYS.forEach(function (key, index) {
            if (key && hiddenCols.indexOf(index) === -1) { keys.push(key); }
        });

        var searchValue = searchInput ? searchInput.value.trim() : '';
        var typeValue = userTypeSelect ? userTypeSelect.value : '';

        ['usersCsvLink', 'usersExcelLink', 'usersPdfLink', 'usersPrintLink'].forEach(function (id) {
            var link = document.getElementById(id);
            if (!link) { return; }
            var base = link.href.split('?')[0];
            var params = new URLSearchParams(link.href.split('?')[1] || '');

            params.delete('search');
            if (searchValue !== '') { params.set('search', searchValue); }

            params.delete('User_type');
            if (typeValue !== '') { params.set('User_type', typeValue); }

            params.delete('columns');
            // Omit ?columns= entirely while nothing is hidden — the server reads
            // "no columns" as "every column".
            if (keys.length !== USERS_EXPORT_KEY_COUNT) { params.set('columns', keys.join(',')); }

            var qs = params.toString();
            link.href = base + (qs ? '?' + qs : '');
        });
    }

    usersUpdateExportLinks();
});
</script>
@endpush
