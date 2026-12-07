@extends('admin.layouts.master')

@section('title', 'ECM Selections')

@section('setup_content')
<div class="container-fluid">
    <x-breadcrum title="ECM Selections" :showBack="false" />

    <x-session_message />
    <div id="ecmAlert" role="status"></div>

    <div class="card overflow-hidden rounded-3">
        <div class="card-body p-3 p-md-4">
            <div class="d-flex justify-content-end mb-4 programme-dt-toolbar">
                <div class="programme-dt-search" data-dt-search-for="ecm-selection-table"></div>
            </div>

            <div class="programme-dt-panel">
                <div class="table-responsive">
                    {!! $dataTable->table(['class' => 'table table-hover align-middle mb-0 w-100 programme-dt-table']) !!}
                </div>
                <div class="programme-dt-footer d-flex flex-wrap align-items-center justify-content-between gap-3"
                     data-dt-footer-for="ecm-selection-table"></div>
            </div>
        </div>
    </div>
</div>

{{-- Change ECM popup --}}
<div class="modal fade" id="ecmChangeModal" tabindex="-1" aria-labelledby="ecmChangeTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form id="ecmChangeForm" class="modal-content rounded-3 border-0 shadow" novalidate>
            @csrf
            @method('PUT')

            <div class="modal-header">
                <div>
                    <h5 class="modal-title fw-bold" id="ecmChangeTitle">Change ECM</h5>
                    <p class="text-muted small mb-0" id="ecmChangeStudent"></p>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>

            <div class="modal-body">
                <label for="ecmChangeSelect" class="form-label fw-semibold">
                    ECM <span class="text-danger" aria-hidden="true">*</span>
                </label>
                <select name="ecm_master_id" id="ecmChangeSelect" class="form-select" required>
                    <option value="">Loading…</option>
                </select>
                <div class="invalid-feedback" data-error-for="ecm_master_id"></div>
                <div class="form-text">Full ECMs cannot be selected.</div>
            </div>

            <div class="modal-footer">
                <button type="button" class="btn btn-outline-primary px-4" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary px-4" id="ecmChangeSubmit">Save</button>
            </div>
        </form>
    </div>
</div>
@endsection

@push('scripts')
{!! $dataTable->scripts() !!}
<script>
    $(function () {
        const $modal = $('#ecmChangeModal');
        const modal = bootstrap.Modal.getOrCreateInstance($modal[0]);
        const $form = $('#ecmChangeForm');
        const $select = $('#ecmChangeSelect');
        const $submit = $('#ecmChangeSubmit');
        let optionsRequest = 0;

        function showAlert(message, type) {
            const $alert = $('<div class="alert alert-dismissible fade show" role="alert">')
                .addClass('alert-' + type).text(message)
                .append('<button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>');
            $('#ecmAlert').empty().append($alert);
        }

        function clearErrors() {
            $select.removeClass('is-invalid');
            $form.find('[data-error-for]').text('');
        }

        $(document).on('click', '.js-ecm-change', function () {
            const $btn = $(this);
            const requestId = ++optionsRequest;

            clearErrors();
            $form.attr('action', $btn.data('update-url'));
            $('#ecmChangeStudent').text($btn.data('student') || '');
            $select.html('<option value="">Loading…</option>').prop('disabled', true);
            $submit.prop('disabled', true);
            modal.show();

            $.getJSON($btn.data('options-url'))
                .done(data => {
                    if (requestId !== optionsRequest) return;
                    $select.empty();
                    (data.options || []).forEach(o => {
                        $select.append($('<option>').val(o.id).text(o.label)
                            .prop('disabled', !o.available)
                            .prop('selected', String(o.id) === String(data.current)));
                    });
                    $select.prop('disabled', false);
                    $submit.prop('disabled', false);
                })
                .fail(() => {
                    if (requestId === optionsRequest) $select.html('<option value="">Unable to load ECMs</option>');
                });
        });

        $form.on('submit', function (e) {
            e.preventDefault();
            clearErrors();
            $submit.prop('disabled', true);

            $.ajax({ url: $form.attr('action'), type: 'POST', data: $form.serialize(), headers: { Accept: 'application/json' } })
                .done(response => {
                    modal.hide();
                    showAlert(response.message, 'success');
                    $('#ecm-selection-table').DataTable().ajax.reload(null, false);
                })
                .fail(xhr => {
                    const message = xhr.responseJSON?.errors?.ecm_master_id?.[0];
                    if (xhr.status === 422 && message) {
                        $select.addClass('is-invalid');
                        $form.find('[data-error-for="ecm_master_id"]').text(message);
                        return;
                    }
                    modal.hide();
                    showAlert('Something went wrong. Please try again.', 'danger');
                })
                .always(() => $submit.prop('disabled', false));
        });
    });
</script>
@endpush
