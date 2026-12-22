@extends('admin.layouts.master')

@section('title', 'Book Acquisition Requests')
@section('page_title', 'Book Acquisition Requests')
@section('page_subtitle', 'Request books and track their availability')

@section('setup_content')
  <div class="container-fluid">
    <x-breadcrum
        title="Book Acquisition Requests"
        :items="['Home', 'Library', 'My Requests']"
    />

    @if (session('success'))
      <div class="alert alert-success" role="status">{{ session('success') }}</div>
    @endif

    <div class="card">
      <div class="card-body">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-3">
          <h5 class="mb-0">My book requests</h5>
          <button type="button" class="btn btn-primary" id="add-acquisition-button">
            Request a book
          </button>
        </div>
        <div class="d-flex flex-wrap justify-content-end align-items-center gap-2 mb-3">
          <select id="library-requests-status-filter" class="form-select w-auto" aria-label="Filter requests by status">
            <option value="">All statuses</option>
            @foreach ($statuses as $value => $label)
              <option value="{{ $value }}">{{ $label }}</option>
            @endforeach
          </select>
          <div class="programme-dt-search" data-dt-search-for="library-requests-table"></div>
        </div>
        <div class="table-responsive">
          <x-data-table.table
              :columns="[
                  ['title' => 'No.', 'data' => 'DT_RowIndex', 'orderable' => false, 'searchable' => false],
                  ['title' => 'Book name', 'data' => 'book_name'],
                  ['title' => 'Author', 'data' => 'author'],
                  ['title' => 'Publish year', 'data' => 'publish_year'],
                  ['title' => 'Status', 'data' => 'status'],
                  ['title' => 'Action', 'data' => 'action', 'orderable' => false, 'searchable' => false],
              ]"
              :filters="[]"
              :initial-order="[]"
              :ajax-route="route('library-acquisition.index')"
              id="library-requests-table"
          />
        </div>
        <div class="programme-dt-footer d-flex flex-wrap align-items-center justify-content-between gap-3"
            data-dt-footer-for="library-requests-table"></div>
      </div>
    </div>
    @include('libraryacquisition::partials.details-modal')

    <div class="modal fade" id="acquisition-modal" tabindex="-1" aria-labelledby="acquisition-modal-title" aria-hidden="true">
      <div class="modal-dialog modal-md modal-dialog-centered">
        <div class="modal-content">
          <form id="acquisition-form" method="POST" novalidate action="{{ route('library-acquisition.requests.store') }}"
              data-update-template="{{ route('library-acquisition.requests.update', ['acquisition' => '__ACQUISITION_ID__']) }}">
            @csrf
            <input type="hidden" name="_method" id="acquisition-method" value="PUT" disabled>
            <input type="hidden" name="request_form_mode" id="request-form-mode" value="{{ old('request_form_mode', 'create') }}">
            <input type="hidden" name="acquisition_id" id="acquisition-id" value="{{ old('acquisition_id') }}">
            <div class="modal-header">
              <h5 class="modal-title" id="acquisition-modal-title">Request a book</h5>
              <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
              <div id="acquisition-form-loading" class="d-none text-center py-4" role="status">
                <span class="spinner-border spinner-border-sm" aria-hidden="true"></span>
                <span class="ms-2">Loading request details...</span>
              </div>
              <div id="acquisition-form-load-error" class="alert alert-danger d-none" role="alert"></div>
              <div id="acquisition-form-fields" class="row g-3">
                <div class="col-md-6">
                  <label for="book_name" class="form-label">Book name <span class="text-danger">*</span></label>
                  <input id="book_name" name="book_name" value="{{ old('book_name') }}" required maxlength="255"
                      class="form-control @error('book_name') is-invalid @enderror">
                  @error('book_name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="col-md-6">
                  <label for="author" class="form-label">Author <span class="text-danger">*</span></label>
                  <input id="author" name="author" value="{{ old('author') }}" required maxlength="255"
                      class="form-control @error('author') is-invalid @enderror">
                  @error('author')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="col-md-6">
                  <label for="publish_year" class="form-label">Publish year</label>
                  <input id="publish_year" name="publish_year" type="number" min="1000" max="{{ now()->year }}"
                      value="{{ old('publish_year') }}" class="form-control @error('publish_year') is-invalid @enderror">
                  @error('publish_year')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="col-md-12">
                  <label for="remark" class="form-label">Remark</label>
                  <textarea id="remark" name="remark" rows="2" maxlength="2000"
                      class="form-control @error('remark') is-invalid @enderror">{{ old('remark') }}</textarea>
                  @error('remark')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
              </div>
            </div>
            <div class="modal-footer">
              <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
              <button type="submit" class="btn btn-primary" id="acquisition-submit-button">Submit Request</button>
            </div>
          </form>
        </div>
      </div>
    </div>
  </div>
@endsection

@push('scripts')
  <script>
    $(function () {
      var table = $('#library-requests-table').DataTable();
      table.on('preXhr.dt', function (event, settings, data) {
        data.status = $('#library-requests-status-filter').val();
      });
      $('#library-requests-status-filter').on('change', function () {
        table.draw();
      });

      var modalElement = document.getElementById('acquisition-modal');
      var modal = bootstrap.Modal.getOrCreateInstance(modalElement);
      var form = document.getElementById('acquisition-form');
      var updateTemplate = form.dataset.updateTemplate;
      var methodField = document.getElementById('acquisition-method');
      var editRequest = null;

      function abortEditRequest() {
        if (editRequest) {
          editRequest.abort();
          editRequest = null;
        }
      }

      function showEditLoading() {
        $('#acquisition-form-fields').addClass('d-none');
        $('#acquisition-form-load-error').addClass('d-none').text('');
        $('#acquisition-form-loading').removeClass('d-none');
        $('#acquisition-submit-button')
          .prop('disabled', true)
          .attr('aria-busy', 'true')
          .text('Loading...');
      }

      function showFormFields() {
        $('#acquisition-form-loading, #acquisition-form-load-error').addClass('d-none');
        $('#acquisition-form-fields').removeClass('d-none');
        $('#acquisition-submit-button').removeClass('d-none');
      }

      function clearValidation() {
        var $form = $(form);
        if ($form.data('validator')) {
          $form.validate().resetForm();
        }
        $form.find('.is-invalid, .is-valid').removeClass('is-invalid is-valid');
        $(form).find('.invalid-feedback').remove();
      }

      function setEditMode(data) {
        form.action = data.updateUrl;
        methodField.disabled = false;
        showFormFields();
        $('#acquisition-submit-button').prop('disabled', false).removeAttr('aria-busy');
        document.getElementById('request-form-mode').value = 'edit';
        document.getElementById('acquisition-id').value = data.id;
        document.getElementById('acquisition-modal-title').textContent = 'Edit book request';
        document.getElementById('acquisition-submit-button').textContent = 'Save changes';
        document.getElementById('book_name').value = data.bookName;
        document.getElementById('author').value = data.author;
        document.getElementById('publish_year').value = data.publishYear;
        document.getElementById('remark').value = data.remark;
      }

      $('#acquisition-form').validate({
        rules: {
          book_name: { required: true, maxlength: 255 },
          author: { required: true, maxlength: 255 },
          publish_year: { number: true, min: 1000, max: {{ now()->year }} },
          remark: { maxlength: 2000 }
        },
        messages: {
          book_name: {
            required: 'Please enter a book name.',
            maxlength: 'Book name cannot exceed 255 characters.'
          },
          author: {
            required: 'Please enter the author name.',
            maxlength: 'Author cannot exceed 255 characters.'
          },
          publish_year: {
            number: 'Enter a valid publish year.',
            min: 'Publish year must be 1000 or later.',
            max: 'Publish year cannot be in the future.'
          },
          remark: { maxlength: 'Remark cannot exceed 2000 characters.' }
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
          var isEdit = $('#request-form-mode').val() === 'edit';
          $('#acquisition-submit-button')
            .prop('disabled', true)
            .attr('aria-busy', 'true')
            .text(isEdit ? 'Saving...' : 'Submitting...');
          form.submit();
          return false;
        }
      });

      $('#add-acquisition-button').on('click', function () {
        abortEditRequest();
        clearValidation();
        form.reset();
        form.action = '{{ route('library-acquisition.requests.store') }}';
        methodField.disabled = true;
        showFormFields();
        $('#acquisition-submit-button').prop('disabled', false).removeAttr('aria-busy');
        document.getElementById('request-form-mode').value = 'create';
        document.getElementById('acquisition-id').value = '';
        document.getElementById('acquisition-modal-title').textContent = 'Request a book';
        document.getElementById('acquisition-submit-button').textContent = 'Submit request';
        document.getElementById('book_name').value = '';
        document.getElementById('author').value = '';
        document.getElementById('publish_year').value = '';
        document.getElementById('remark').value = '';
        modal.show();
      });

      $(document).on('click', '.js-acquisition-delete-button', function (event) {
        event.preventDefault();
        var button = this;
        if (button.disabled) {
          return;
        }

        var form = button.form;
        button.disabled = true;
        button.setAttribute('aria-busy', 'true');
        button.textContent = 'Confirming...';

        Swal.fire({
          title: 'Delete this request?',
          text: 'This in-progress request will be permanently deleted.',
          icon: 'warning',
          showCancelButton: true,
          confirmButtonText: 'Delete request',
          cancelButtonText: 'Cancel',
          confirmButtonColor: '#dc3545',
          reverseButtons: true
        }).then(function (result) {
          if (!result.isConfirmed) {
            button.disabled = false;
            button.removeAttribute('aria-busy');
            button.textContent = 'Delete';
            return;
          }

          if (typeof form.requestSubmit === 'function') {
            button.disabled = false;
            button.removeAttribute('aria-busy');
            form.requestSubmit(button);
            return;
          }

          button.disabled = true;
          button.setAttribute('aria-busy', 'true');
          button.textContent = 'Deleting...';
          form.submit();
        });
      });

      $(document).on('submit', '.js-acquisition-delete-form', function (event) {
        var $button = $(this).find('[type="submit"]');
        if ($button.prop('disabled')) {
          event.preventDefault();
          return;
        }

        $button.prop('disabled', true).attr('aria-busy', 'true').text('Deleting...');
      });

      $(document).on('click', '.js-edit-acquisition', function () {
        abortEditRequest();
        clearValidation();
        var button = this;
        form.reset();
        form.action = button.dataset.updateUrl;
        methodField.disabled = false;
        document.getElementById('request-form-mode').value = 'edit';
        document.getElementById('acquisition-id').value = button.dataset.acquisitionId;
        document.getElementById('acquisition-modal-title').textContent = 'Loading book request';
        showEditLoading();
        modal.show();

        var request = $.ajax({
          url: button.dataset.detailsUrl,
          method: 'GET',
          dataType: 'json',
          cache: false
        });
        editRequest = request;

        request.done(function (details) {
          if (editRequest !== request) {
            return;
          }
          editRequest = null;
          setEditMode({
            id: button.dataset.acquisitionId,
            updateUrl: button.dataset.updateUrl,
            bookName: details.book_name || '',
            author: details.author || '',
            publishYear: details.publish_year || '',
            remark: details.remark || ''
          });
        }).fail(function (xhr, status) {
          if (status === 'abort' || editRequest !== request) {
            return;
          }
          editRequest = null;
          $('#acquisition-form-loading').addClass('d-none');
          $('#acquisition-form-load-error')
            .text('Unable to load request details. Please close this window and try again.')
            .removeClass('d-none');
          $('#acquisition-modal-title').text('Unable to load request');
          $('#acquisition-submit-button').addClass('d-none');
        });
      });

      modalElement.addEventListener('hide.bs.modal', abortEditRequest);

      @if ($errors->any())
        @if (old('request_form_mode') === 'edit' && old('acquisition_id'))
          setEditMode({
            id: @json(old('acquisition_id')),
            updateUrl: updateTemplate.replace('__ACQUISITION_ID__', encodeURIComponent(@json(old('acquisition_id')))),
            bookName: @json(old('book_name')),
            author: @json(old('author')),
            publishYear: @json(old('publish_year')),
            remark: @json(old('remark'))
          });
        @endif
        modal.show();
      @endif
    });
  </script>
@endpush
