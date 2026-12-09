{{--
    Add / Edit popup for a "name + status" master, saved over AJAX.
    Expects:
      $entity     e.g. 'ECM Group'           (modal title, button labels)
      $nameField  e.g. 'group_name'          (input name, matches the request rules)
      $nameLabel  e.g. 'Group Name'
      $storeUrl   route for POST (add)
      $tableId    DataTable id to reload after save
      $statuses   [value => label] from the model's STATUSES
    Optional:
      $groupTypes [pk => type_name]: adds a required Group Type field (group_type_pk)
    Rows open it in edit mode through partials.edit-button (.js-ecm-edit).
--}}
@php($defaultStatus = array_key_first($statuses))
@php($groupTypes = $groupTypes ?? null)

<div class="modal fade" id="ecmModal" tabindex="-1" aria-labelledby="ecmModalTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form id="ecmForm" class="modal-content rounded-3 border-0 shadow" novalidate>
            @csrf
            <input type="hidden" name="_method" value="POST">

            <div class="modal-header">
                <h5 class="modal-title fw-bold" id="ecmModalTitle">Add {{ $entity }}</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>

            <div class="modal-body">
                @if ($groupTypes !== null)
                    <div class="mb-3">
                        <label for="ecmGroupType" class="form-label fw-semibold">
                            Group Type <span class="text-danger" aria-hidden="true">*</span>
                        </label>
                        <select name="group_type_pk" id="ecmGroupType" class="form-select" required>
                            <option value="">Select group type</option>
                            @foreach ($groupTypes as $pk => $typeName)
                                <option value="{{ $pk }}">{{ $typeName }}</option>
                            @endforeach
                        </select>
                        <div class="invalid-feedback" data-error-for="group_type_pk"></div>
                    </div>
                @endif

                <div class="mb-3">
                    <label for="ecmName" class="form-label fw-semibold">
                        {{ $nameLabel }} <span class="text-danger" aria-hidden="true">*</span>
                    </label>
                    <input type="text" name="{{ $nameField }}" id="ecmName" class="form-control"
                           maxlength="150" required placeholder="Enter {{ strtolower($nameLabel) }}">
                    <div class="invalid-feedback" data-error-for="{{ $nameField }}"></div>
                </div>

                <div>
                    <label for="ecmStatus" class="form-label fw-semibold">
                        Status <span class="text-danger" aria-hidden="true">*</span>
                    </label>
                    <select name="status" id="ecmStatus" class="form-select" required>
                        @foreach ($statuses as $value => $label)
                            <option value="{{ $value }}">{{ $label }}</option>
                        @endforeach
                    </select>
                    <div class="invalid-feedback" data-error-for="status"></div>
                </div>
            </div>

            <div class="modal-footer">
                <button type="button" class="btn btn-outline-primary px-4" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary px-4" id="ecmSubmit">Save</button>
            </div>
        </form>
    </div>
</div>

@push('scripts')
<script>
    $(function () {
        const config = {
            entity: @json($entity),
            storeUrl: @json($storeUrl),
            tableId: @json($tableId),
            defaultStatus: @json((string) $defaultStatus),
        };
        const $modal = $('#ecmModal');
        const modal = bootstrap.Modal.getOrCreateInstance($modal[0]);
        const $form = $('#ecmForm');
        const $name = $('#ecmName');
        const $submit = $('#ecmSubmit');

        function clearErrors() {
            $form.find('.is-invalid').removeClass('is-invalid');
            $form.find('[data-error-for]').text('');
        }

        function openModal(data) {
            const isEdit = !!data;
            clearErrors();
            $form.attr('action', isEdit ? data.url : config.storeUrl);
            $form.find('[name="_method"]').val(isEdit ? 'PUT' : 'POST');
            $name.val(isEdit ? data.name : '');
            $('#ecmGroupType').val(isEdit && data.groupType ? String(data.groupType) : '');
            $('#ecmStatus').val(isEdit ? String(data.status) : config.defaultStatus);
            $('#ecmModalTitle').text((isEdit ? 'Edit ' : 'Add ') + config.entity);
            $submit.text(isEdit ? 'Update' : 'Save');
            modal.show();
        }

        function showAlert(message, type) {
            const $alert = $('<div class="alert alert-dismissible fade show" role="alert">')
                .addClass('alert-' + type).text(message)
                .append('<button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>');
            $('#ecmAlert').empty().append($alert);
        }

        $('#ecmAddBtn').on('click', () => openModal(null));

        $(document).on('click', '.js-ecm-edit', function () {
            const $btn = $(this);
            openModal({ url: $btn.data('url'), name: $btn.attr('data-name'), groupType: $btn.attr('data-group-type'), status: $btn.data('status') });
        });

        $modal.on('shown.bs.modal', () => $name.trigger('focus'));

        $form.on('submit', function (e) {
            e.preventDefault();
            clearErrors();
            $submit.prop('disabled', true);

            $.ajax({ url: $form.attr('action'), type: 'POST', data: $form.serialize(), headers: { Accept: 'application/json' } })
                .done(function (response) {
                    modal.hide();
                    showAlert(response.message, 'success');
                    $('#' + config.tableId).DataTable().ajax.reload(null, false);
                })
                .fail(function (xhr) {
                    if (xhr.status === 422 && xhr.responseJSON?.errors) {
                        $.each(xhr.responseJSON.errors, function (field, messages) {
                            $form.find('[name="' + field + '"]').addClass('is-invalid');
                            $form.find('[data-error-for="' + field + '"]').text(messages[0]);
                        });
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
