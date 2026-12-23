<div class="modal fade" id="drive-delete-confirm-modal" tabindex="-1"
    aria-labelledby="drive-delete-confirm-title" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow">
            <div class="modal-header">
                <h5 class="modal-title" id="drive-delete-confirm-title">Confirm deletion</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="d-flex gap-3 align-items-start">
                    <div class="text-danger fs-4"><i class="bi bi-exclamation-triangle" aria-hidden="true"></i></div>
                    <p class="mb-0" id="drive-delete-confirm-message"></p>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" id="drive-delete-cancel"
                    data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-danger" id="drive-delete-confirm-action">Delete</button>
            </div>
        </div>
    </div>
</div>

@push('scripts')
    <script>
        (function () {
            function initializeDeleteConfirmation() {
                var modalElement = document.getElementById('drive-delete-confirm-modal');
                if (!modalElement) return;

                var modal = bootstrap.Modal.getOrCreateInstance(modalElement);
                var title = document.getElementById('drive-delete-confirm-title');
                var message = document.getElementById('drive-delete-confirm-message');
                var cancelButton = document.getElementById('drive-delete-cancel');
                var confirmButton = document.getElementById('drive-delete-confirm-action');
                var pendingForm = null;
                var blocked = false;

                function showFeedback(text, type) {
                    var feedback = document.getElementById('drive-action-feedback');
                    if (!feedback) return;
                    feedback.textContent = text;
                    feedback.className = 'alert alert-' + type;
                    feedback.scrollIntoView({ behavior: 'smooth', block: 'center' });
                }

                document.addEventListener('submit', function (event) {
                    var form = event.target.closest('form.js-confirm-delete');
                    if (!form) return;
                    event.preventDefault();
                    pendingForm = form;
                    blocked = form.dataset.confirmBlocked === 'true';
                    title.textContent = form.dataset.confirmTitle || 'Confirm deletion';
                    message.textContent = form.dataset.confirmMessage || 'This action cannot be undone.';
                    confirmButton.classList.toggle('d-none', blocked);
                    cancelButton.textContent = blocked ? 'Close' : 'Cancel';
                    modal.show();
                });

                confirmButton.addEventListener('click', async function () {
                    if (!pendingForm || blocked) return;

                    confirmButton.disabled = true;
                    confirmButton.textContent = 'Deleting...';
                    try {
                        var token = pendingForm.querySelector('input[name="_token"]').value;
                        var response = await fetch(pendingForm.action, {
                            method: 'POST',
                            headers: {
                                'Accept': 'application/json',
                                'X-CSRF-TOKEN': token
                            },
                            body: new FormData(pendingForm)
                        });
                        var result = await response.json().catch(function () { return {}; });
                        if (!response.ok) {
                            modal.hide();
                            showFeedback(result.message || 'Unable to delete this item.', 'danger');
                            return;
                        }

                        modal.hide();
                        if (window.jQuery && $('#drive-category-files-table').length) {
                            showFeedback(result.message || 'Deleted successfully.', 'success');
                            window.setTimeout(function () { window.location.reload(); }, 700);
                        } else if (window.jQuery && $('#drive-category-table').length) {
                            showFeedback(result.message || 'Deleted successfully.', 'success');
                            $('#drive-category-table').DataTable().ajax.reload(null, false);
                        } else {
                            window.location.reload();
                        }
                    } catch (error) {
                        modal.hide();
                        showFeedback('Unable to complete the delete request. Please try again.', 'danger');
                    } finally {
                        confirmButton.disabled = false;
                        confirmButton.textContent = 'Delete';
                        pendingForm = null;
                    }
                });

                modalElement.addEventListener('hidden.bs.modal', function () {
                    pendingForm = null;
                    blocked = false;
                    confirmButton.classList.remove('d-none');
                    cancelButton.textContent = 'Cancel';
                });
            }

            if (document.readyState === 'loading') {
                document.addEventListener('DOMContentLoaded', initializeDeleteConfirmation);
            } else {
                initializeDeleteConfirmation();
            }
        })();
    </script>
@endpush
