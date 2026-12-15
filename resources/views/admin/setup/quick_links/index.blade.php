@extends('admin.layouts.master')
@section('title', 'Quick Links')

@push('styles')
<style>
    /* Quick Links drag-and-drop visuals */
    #quickLinksTable tbody tr.dragging-quicklink-row {
        opacity: 0.55;
    }

    #quickLinksTable tbody tr.drag-over-quicklink-row {
        outline: 2px solid var(--ds-primary);
        outline-offset: -2px;
    }

    #quickLinksTable .quicklink-drag-handle {
        user-select: none;
        cursor: grab;
    }

    /* URL is column 3, which the global table rule does not wrap — truncate it instead. */
    #quickLinksTable .ql-url {
        max-width: 360px;
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
    }
</style>
@endpush

@section('setup_content')
    <div class="container-fluid">
        <x-breadcrum title="Quick Links">
            <div class="d-flex flex-wrap align-items-center gap-2">
                <button type="button" class="btn btn-outline-primary rounded-1 d-inline-flex align-items-center gap-2" id="quickLinksSaveOrder" disabled>
                    Save Order
                </button>
                <a href="{{ route('admin.setup.quick_links.create') }}" class="btn btn-primary d-inline-flex align-items-center gap-2 px-4 rounded-1 fw-semibold" id="openCreateQuickLink">
                    <i class="bi bi-plus-lg" aria-hidden="true"></i>
                    <span>Add Quick Link</span>
                </a>
            </div>
        </x-breadcrum>

        <div class="card border-0 shadow-sm rounded-2">
            <div class="card-body">
                <div class="d-flex flex-column flex-lg-row align-items-lg-center justify-content-between gap-3 mb-4 programme-dt-toolbar">
                    <div class="d-flex flex-wrap align-items-center gap-2 ms-lg-auto">
                        <div id="quickLinksDtSearch" class="programme-dt-search" data-dt-search-for="quickLinksTable"></div>
                    </div>
                </div>

                <div class="programme-dt-panel">
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0 w-100 programme-dt-table datatable" id="quickLinksTable" data-export="false">
                            <thead>
                                <tr>
                                    <th scope="col" style="width:70px;">S. No.</th>
                                    <th scope="col">Label</th>
                                    <th scope="col">URL</th>
                                    <th scope="col" style="width:90px;">Order</th>
                                    <th scope="col" style="width:120px;">Open</th>
                                    <th scope="col" class="all" style="width:150px;">Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($quickLinks as $index => $link)
                                    <tr data-quicklink-id="{{ $link->id }}">
                                        <td>{{ $index + 1 }}</td>
                                        <td>{{ $link->label }}</td>
                                        <td class="ql-url" title="{{ $link->url }}">{{ $link->url }}</td>
                                        <td>
                                            <span class="quicklink-drag-handle text-muted" draggable="true" title="Drag to reorder">
                                                <i class="bi bi-grip-horizontal fs-5" aria-hidden="true"></i>
                                                <span class="visually-hidden">Drag to reorder</span>
                                            </span>
                                        </td>
                                        <td>
                                            {{ $link->target_blank ? 'New Tab' : 'Same Tab' }}
                                        </td>
                                        <td>
                                            <div class="ds-act-group" role="group" aria-label="Row actions">
                                                <a href="{{ route('admin.setup.quick_links.edit', encrypt($link->id)) }}"
                                                    class="ds-act ds-act--edit openEditQuickLink" title="Edit">
                                                    <span class="ds-act__icon"><i class="bi bi-pencil" aria-hidden="true"></i></span>
                                                    <span class="ds-act__label">Edit</span>
                                                </a>
                                                <form class="ds-act-form" action="{{ route('admin.setup.quick_links.delete', encrypt($link->id)) }}"
                                                    method="POST"
                                                    onsubmit="return confirm('Delete this quick link?');">
                                                    @csrf
                                                    @method('DELETE')
                                                    <button type="submit" class="ds-act ds-act--del" title="Delete">
                                                        <span class="ds-act__icon"><i class="bi bi-trash" aria-hidden="true"></i></span>
                                                        <span class="ds-act__label">Delete</span>
                                                    </button>
                                                </form>
                                            </div>
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="6" class="text-center text-muted">No Quick Links found.</td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
                <div class="programme-dt-footer d-flex flex-wrap align-items-center justify-content-between gap-3"
                     data-dt-footer-for="quickLinksTable"></div>
            </div>
        </div>
    </div>

    <!-- Modal -->
    <div class="modal fade" id="quickLinksModal" tabindex="-1" aria-hidden="true" data-bs-backdrop="static">
        <div class="modal-dialog modal-md modal-dialog-centered">
            <div class="modal-content ds-modal border-0 shadow">
                <div class="modal-header">
                    <h5 class="modal-title">Quick Link</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="text-center py-4 placeholder-loading">
                        <div class="spinner-border text-primary" role="status">
                            <span class="visually-hidden">Loading...</span>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', () => {
    const modalEl = document.getElementById('quickLinksModal');
    const modalBody = modalEl.querySelector('.modal-body');
    const modalTitle = modalEl.querySelector('.modal-title');
    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
    const bulkReorderUrl = "{{ route('admin.setup.quick_links.bulk-reorder') }}";

    const quickLinksTable = document.getElementById('quickLinksTable');
    const quickLinksSaveOrder = document.getElementById('quickLinksSaveOrder');

    // Drag & drop ordering (pick and drop).
    if (quickLinksTable && quickLinksSaveOrder) {
        const tbody = quickLinksTable.querySelector('tbody');
        let draggedRow = null;
        let initialOrder = [];

        const setDirty = (dirty) => {
            quickLinksSaveOrder.disabled = !dirty;
        };

        setDirty(false);

        tbody.addEventListener('dragstart', (e) => {
            const handle = e.target.closest('.quicklink-drag-handle');
            if (!handle) return;
            draggedRow = handle.closest('tr[data-quicklink-id]');
            if (!draggedRow) return;

            // Capture initial order ids when drag starts.
            initialOrder = Array.from(tbody.querySelectorAll('tr[data-quicklink-id]'))
                .map(tr => parseInt(tr.dataset.quicklinkId, 10))
                .filter(Boolean);

            e.dataTransfer.effectAllowed = 'move';
            e.dataTransfer.setData('text/plain', draggedRow.dataset.quicklinkId);
            draggedRow.classList.add('dragging-quicklink-row');
        });

        tbody.addEventListener('dragend', () => {
            if (draggedRow) draggedRow.classList.remove('dragging-quicklink-row');
            draggedRow = null;
            // Dirty state is set only after an actual drop.
        });

        tbody.addEventListener('dragover', (e) => {
            e.preventDefault();
            const overRow = e.target.closest('tr[data-quicklink-id]');
            if (!overRow || !draggedRow) return;
            overRow.classList.add('drag-over-quicklink-row');
        });

        tbody.addEventListener('dragleave', (e) => {
            const row = e.target.closest('tr[data-quicklink-id]');
            if (row) row.classList.remove('drag-over-quicklink-row');
        });

        tbody.addEventListener('drop', (e) => {
            e.preventDefault();
            const dropRow = e.target.closest('tr[data-quicklink-id]');

            if (!draggedRow) return;

            // Remove highlights
            tbody.querySelectorAll('tr.drag-over-quicklink-row').forEach(r => r.classList.remove('drag-over-quicklink-row'));

            if (!dropRow || dropRow === draggedRow) return;

            const rect = dropRow.getBoundingClientRect();
            if (e.clientY > rect.top + rect.height / 2) {
                dropRow.after(draggedRow);
            } else {
                dropRow.before(draggedRow);
            }

            // Enable Save Order only if order changed.
            const newOrder = Array.from(tbody.querySelectorAll('tr[data-quicklink-id]'))
                .map(tr => parseInt(tr.dataset.quicklinkId, 10))
                .filter(Boolean);

            const changed = initialOrder.length &&
                JSON.stringify(initialOrder) !== JSON.stringify(newOrder);

            setDirty(!!changed);
        });

        quickLinksSaveOrder.addEventListener('click', async () => {
            if (!tbody) return;
            const order = Array.from(tbody.querySelectorAll('tr[data-quicklink-id]'))
                .map(tr => parseInt(tr.dataset.quicklinkId, 10))
                .filter(Boolean);

            if (order.length < 2) return;

            quickLinksSaveOrder.disabled = true;
            quickLinksSaveOrder.textContent = 'Saving...';

            try {
                const res = await fetch(bulkReorderUrl, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                        'X-CSRF-TOKEN': csrfToken
                    },
                    body: JSON.stringify({ order })
                });

                if (!res.ok) {
                    const msg = await res.text();
                    throw new Error(msg || 'Failed to save order');
                }

                location.reload();
            } catch (err) {
                quickLinksSaveOrder.disabled = false;
                quickLinksSaveOrder.textContent = 'Save Order';
                alert(err.message || 'Save Order failed');
            }
        });
    }

    function loadForm(url, title) {
        modalTitle.textContent = title || 'Quick Link';
        modalBody.innerHTML = '<div class="text-center py-4"><div class="spinner-border text-primary" role="status"><span class="visually-hidden">Loading...</span></div></div>';

        fetch(url, { headers: { 'X-Requested-With': 'XMLHttpRequest' } })
            .then(r => r.text())
            .then(html => { modalBody.innerHTML = html; })
            .catch(() => {
                modalBody.innerHTML = '<div class="alert alert-danger">Failed to load form.</div>';
            });

        (new bootstrap.Modal(modalEl)).show();
    }

    document.getElementById('openCreateQuickLink')?.addEventListener('click', e => {
        e.preventDefault();
        loadForm(e.currentTarget.getAttribute('href'), 'Create Quick Link');
    });

    document.querySelectorAll('.openEditQuickLink').forEach(link => {
        link.addEventListener('click', e => {
            e.preventDefault();
            loadForm(e.currentTarget.getAttribute('href'), 'Edit Quick Link');
        });
    });
});
</script>
@endpush

