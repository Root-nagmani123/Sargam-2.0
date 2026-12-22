@extends('admin.layouts.master')

@section('title', 'Manage Book Requests')
@section('page_title', 'Manage Book Requests')
@section('page_subtitle', 'Review requests and update book availability')

@section('setup_content')
  <div class="container-fluid">
    <x-breadcrum
        title="Manage Book Requests"
        :items="['Home', 'Library', 'Manage Requests']"
    />

    @if (session('success'))
      <div class="alert alert-success" role="status">{{ session('success') }}</div>
    @endif
    @if ($errors->any())
      <div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>
    @endif

    <div class="card">
      <div class="card-body">
        <div class="d-flex flex-wrap justify-content-end align-items-center gap-2 mb-3">
          <select id="library-manage-status-filter" class="form-select w-auto" aria-label="Filter requests by status">
            <option value="">All statuses</option>
            @foreach ($statuses as $value => $label)
              <option value="{{ $value }}" @selected($selectedStatus === $value)>{{ $label }}</option>
            @endforeach
          </select>
          <div class="programme-dt-search" data-dt-search-for="library-manage-table"></div>
        </div>
        <div class="table-responsive">
          <x-data-table.table
              :columns="[
                  ['title' => 'No.', 'data' => 'DT_RowIndex', 'orderable' => false, 'searchable' => false],
                  ['title' => 'Employee', 'data' => 'employee_name'],
                  ['title' => 'Department', 'data' => 'department_name'],
                  ['title' => 'Book name', 'data' => 'book_name'],
                  ['title' => 'Author', 'data' => 'author'],
                  ['title' => 'Publish year', 'data' => 'publish_year'],
                  ['title' => 'Status', 'data' => 'status'],
                  ['title' => 'Action', 'data' => 'action', 'orderable' => false, 'searchable' => false],
              ]"
              :filters="[]"
              :initial-order="[]"
              :ajax-route="route('library-acquisition.manage')"
              id="library-manage-table"
          />
        </div>
        <div class="programme-dt-footer d-flex flex-wrap align-items-center justify-content-between gap-3"
            data-dt-footer-for="library-manage-table"></div>
      </div>
    </div>

    <div class="modal fade" id="library-acquisition-status-modal" tabindex="-1"
        aria-labelledby="library-acquisition-status-title" aria-hidden="true">
      <div class="modal-dialog modal-md modal-dialog-centered">
        <div class="modal-content">
          <form id="library-acquisition-status-form" method="POST" novalidate
              data-update-template="{{ route('library-acquisition.manage.status', ['acquisition' => '__ACQUISITION_ID__']) }}">
            @csrf
            @method('PUT')
            <input type="hidden" name="status_request_id" id="library-acquisition-status-request-id"
                value="{{ old('status_request_id') }}">
            <div class="modal-header">
              <h5 class="modal-title" id="library-acquisition-status-title">Update request status</h5>
              <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
              <div class="mb-3">
                <label for="library-acquisition-status" class="form-label">Status <span class="text-danger">*</span></label>
                <select id="library-acquisition-status" name="status" required class="form-select">
                  <option value="">Select status</option>
                  @foreach ($librarianStatuses as $value => $label)
                    <option value="{{ $value }}" @selected(old('status') === $value)>{{ $label }}</option>
                  @endforeach
                </select>
              </div>
              <div>
                <label for="library-acquisition-status-remark" class="form-label">Librarian remark</label>
                <textarea id="library-acquisition-status-remark" name="status_remark" rows="4" maxlength="2000"
                    class="form-control" placeholder="Add librarian remark">{{ old('status_remark') }}</textarea>
              </div>
            </div>
            <div class="modal-footer">
              <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
              <button type="submit" class="btn btn-primary">Update status</button>
            </div>
          </form>
        </div>
      </div>
    </div>
    @include('libraryacquisition::partials.details-modal')
  </div>
@endsection

@push('scripts')
  <script>
    $(function () {
      var table = $('#library-manage-table').DataTable();
      var statusModal = bootstrap.Modal.getOrCreateInstance(
        document.getElementById('library-acquisition-status-modal')
      );
      var statusForm = document.getElementById('library-acquisition-status-form');
      var statusFormTemplate = statusForm.dataset.updateTemplate;
      var $statusForm = $(statusForm);
      var $statusSubmitButton = $statusForm.find('[type="submit"]');

      table.on('preXhr.dt', function (event, settings, data) {
        data.status = $('#library-manage-status-filter').val();
      });

      $statusForm.validate({
        rules: {
          status: { required: true },
          status_remark: { maxlength: 2000 }
        },
        messages: {
          status: { required: 'Please select the request status.' },
          status_remark: { maxlength: 'Remark cannot exceed 2000 characters.' }
        },
        errorClass: 'is-invalid',
        validClass: 'is-valid',
        errorElement: 'div',
        highlight: function (element) {
          $(element).addClass('is-invalid').removeClass('is-valid');
        },
        unhighlight: function (element) {
          $(element).removeClass('is-invalid').addClass('is-valid');
        },
        errorPlacement: function (error, element) {
          error.addClass('invalid-feedback');
          error.insertAfter(element);
        },
        submitHandler: function (form) {
          $statusSubmitButton
            .prop('disabled', true)
            .attr('aria-busy', 'true')
            .text('Updating...');
          form.submit();
          return false;
        }
      });

      $(document).on('click', '.js-update-acquisition-status', function () {
        if ($statusForm.data('validator')) {
          $statusForm.validate().resetForm();
        }
        $statusForm.find('.is-invalid, .is-valid').removeClass('is-invalid is-valid');
        $statusForm.find('.invalid-feedback').remove();
        statusForm.reset();
        $statusSubmitButton.prop('disabled', false).removeAttr('aria-busy').text('Update status');
        $('#library-acquisition-status').val('');
        $('#library-acquisition-status-remark').val('');
        statusForm.action = this.dataset.statusUrl;
        $('#library-acquisition-status-request-id').val(this.dataset.acquisitionId);
        statusModal.show();
      });

      $('#library-manage-status-filter').on('change', function () {
        table.draw();
      });

      @if ($errors->any() && old('status_request_id'))
        statusForm.action = statusFormTemplate.replace(
          '__ACQUISITION_ID__',
          encodeURIComponent(@json(old('status_request_id')))
        );
        statusModal.show();
      @endif
    });
  </script>
@endpush
