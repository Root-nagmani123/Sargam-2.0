{{-- Memo details modal for partials/remark_cell. Keep it outside any container the page swaps by AJAX.
     data-details on the Read more button: [{title, fields: [{label, value, wide?, badge?}]}]. --}}
<div class="modal fade" id="discMemoDetailsModal" tabindex="-1" aria-labelledby="discMemoDetailsLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable modal-fullscreen-sm-down">
        <div class="modal-content ds-modal border-0 shadow">
            <div class="modal-header">
                <h5 class="modal-title d-flex align-items-center gap-2" id="discMemoDetailsLabel">
                    <span class="material-icons material-symbols-rounded disc-memo-icon" aria-hidden="true">description</span>
                    Memo Details
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body" id="discMemoDetailsBody"></div>
            <div class="modal-footer">
                <button type="button" class="btn ds-btn-cancel" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

@push('styles')
<style>
    #discMemoDetailsModal .disc-memo-icon { color: var(--ds-primary); font-size: 1.25rem; }
    #discMemoDetailsModal .ds-form-section:last-child { margin-bottom: 0; }
    #discMemoDetailsModal .disc-memo-grid {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: var(--ds-space-3) var(--ds-space-4);
        margin: 0;
    }
    #discMemoDetailsModal .disc-memo-grid .is-wide { grid-column: 1 / -1; }
    #discMemoDetailsModal .disc-memo-grid dt {
        margin-bottom: var(--ds-space-1);
        font-size: 0.75rem;
        font-weight: 500;
        color: var(--ds-ink-muted);
    }
    #discMemoDetailsModal .disc-memo-grid dd {
        margin: 0;
        font-weight: 600;
        color: var(--ds-ink);
        overflow-wrap: anywhere;
    }
    /* Remarks are prose: normal weight, and keep the line breaks they were typed with. */
    #discMemoDetailsModal .disc-memo-grid .is-wide dd { font-weight: 400; white-space: pre-line; }
    @media (max-width: 575.98px) {
        #discMemoDetailsModal .disc-memo-grid { grid-template-columns: minmax(0, 1fr); }
    }
</style>
@endpush

@push('scripts')
<script>
    document.getElementById('discMemoDetailsModal').addEventListener('show.bs.modal', function (e) {
        if (!e.relatedTarget) return;
        function el(tag, cls) { var n = document.createElement(tag); if (cls) n.className = cls; return n; }
        var body = document.getElementById('discMemoDetailsBody');
        body.replaceChildren();
        JSON.parse(e.relatedTarget.getAttribute('data-details')).forEach(function (section) {
            var box = el('section', 'ds-form-section');
            var title = el('h3', 'ds-form-section-title');
            var grid = el('dl', 'disc-memo-grid');
            title.textContent = section.title;
            section.fields.forEach(function (f) {
                var item = el('div', f.wide ? 'is-wide' : '');
                var dt = el('dt');
                var dd = el('dd');
                var value = f.value === null || f.value === undefined || f.value === '' ? '—' : String(f.value);
                // textContent, not innerHTML: remarks are user-entered text.
                dt.textContent = f.label;
                if (f.badge) {
                    var badge = el('span', 'badge ' + f.badge);
                    badge.textContent = value;
                    dd.append(badge);
                } else {
                    dd.textContent = value;
                }
                item.append(dt, dd);
                grid.append(item);
            });
            box.append(title, grid);
            body.append(box);
        });
    });
</script>
@endpush
