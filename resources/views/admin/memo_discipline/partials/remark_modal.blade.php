{{-- Memo details modal for partials/remark_cell. Keep it outside any container the page swaps by AJAX. --}}
<div class="modal fade" id="discRemarkModal" tabindex="-1" aria-labelledby="discRemarkModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable modal-lg">
        <div class="modal-content border-0 shadow">
            <div class="modal-header">
                <h5 class="modal-title fw-semibold" id="discRemarkModalLabel">Memo Details</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <dl class="row mb-0" id="discRemarkModalBody"></dl>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

@push('scripts')
<script>
    document.getElementById('discRemarkModal').addEventListener('show.bs.modal', function (e) {
        if (!e.relatedTarget) return;
        var list = document.getElementById('discRemarkModalBody');
        list.replaceChildren();
        JSON.parse(e.relatedTarget.getAttribute('data-details')).forEach(function (pair) {
            var dt = document.createElement('dt');
            var dd = document.createElement('dd');
            dt.className = 'col-sm-4 text-muted fw-medium';
            dd.className = 'col-sm-8';
            dd.style.whiteSpace = 'pre-line';
            dd.style.overflowWrap = 'anywhere';
            // textContent, not innerHTML: remarks are user-entered text.
            dt.textContent = pair[0];
            dd.textContent = pair[1] === null || pair[1] === '' ? '—' : String(pair[1]);
            list.append(dt, dd);
        });
    });
</script>
@endpush
