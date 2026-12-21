{{-- Full-text modal for partials/remark_cell. Keep it outside any container the page swaps by AJAX. --}}
<div class="modal fade" id="discRemarkModal" tabindex="-1" aria-labelledby="discRemarkModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content border-0 shadow">
            <div class="modal-header">
                <h5 class="modal-title fw-semibold" id="discRemarkModalLabel">Remarks</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body" id="discRemarkModalBody" style="white-space: pre-line; overflow-wrap: anywhere;"></div>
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
        // textContent, not innerHTML: the remark is user-entered text.
        document.getElementById('discRemarkModalLabel').textContent = e.relatedTarget.getAttribute('data-title');
        document.getElementById('discRemarkModalBody').textContent = e.relatedTarget.getAttribute('data-remark');
    });
</script>
@endpush
