@extends('admin.layouts.master')

@section('title', 'Drive Category Master')
@section('page_title', 'Drive Category Master')
@section('page_subtitle', 'Manage drive categories and their status')

@section('setup_content')
    <div class="container-fluid">
        <x-breadcrum title="Drive Category Master" :items="['Home', 'Files Drive', 'Drive Category Master']">
            @can('file-drive.manage_files')
            <button type="button" id="add-drive-category" class="btn btn-primary">
                <i class="bi bi-plus-lg me-1" aria-hidden="true"></i>Add Drive Category
            </button>
            @endcan
        </x-breadcrum>

        <x-session_message />
        <div id="drive-action-feedback" class="alert d-none" role="alert"></div>

        <div class="card">
            <div class="card-body">
                <div class="table-responsive">
                    <x-data-table.table
                        :columns="[
                            ['title' => 'No.', 'data' => 'DT_RowIndex', 'orderable' => false, 'searchable' => false],
                            ['title' => 'Drive name', 'data' => 'drive_name'],
                            ['title' => 'Status', 'data' => 'status_label', 'orderable' => false, 'searchable' => false],
                            ['title' => 'Action', 'data' => 'action', 'orderable' => false, 'searchable' => false],
                        ]"
                        :filters="[]"
                        :initial-order="[]"
                        :ajax-route="route('file-drive.drive-categories.index')"
                        id="drive-category-table"
                    />
                </div>
            </div>
        </div>
    </div>

    @can('file-drive.manage_files')
    <div class="modal fade" id="drive-category-modal" tabindex="-1"
        aria-labelledby="drive-category-modal-title" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <form id="drive-category-form" method="POST" action="{{ route('file-drive.drive-categories.store') }}"
                    data-store-url="{{ route('file-drive.drive-categories.store') }}">
                    @csrf
                    <input type="hidden" name="_method" value="PUT" disabled>
                    <div class="modal-header">
                        <h5 class="modal-title" id="drive-category-modal-title">Add Drive Category</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <div class="mb-3">
                            <label for="drive-category-name" class="form-label">Drive name <span class="text-danger">*</span></label>
                            <input id="drive-category-name" name="drive_name" type="text" maxlength="150" required
                                class="form-control" aria-describedby="drive-category-name-error">
                            <div id="drive-category-name-error" class="invalid-feedback"></div>
                        </div>
                        <div>
                            <label for="drive-category-status" class="form-label">Status <span class="text-danger">*</span></label>
                            <select id="drive-category-status" name="status" required
                                class="form-select" aria-describedby="drive-category-status-error">
                                @foreach ($statuses as $value => $label)
                                    <option value="{{ $value }}">{{ $label }}</option>
                                @endforeach
                            </select>
                            <div id="drive-category-status-error" class="invalid-feedback"></div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary" id="drive-category-save">Save</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    @include('filesdrive::drive-categories.partials.delete-confirmation')
    @endcan
@endsection

@can('file-drive.manage_files')
@push('scripts')
    <script>
        $(function () {
            var modalElement = document.getElementById('drive-category-modal');
            var modal = bootstrap.Modal.getOrCreateInstance(modalElement);
            var form = document.getElementById('drive-category-form');
            var methodOverride = form.querySelector('[name="_method"]');
            var nameInput = document.getElementById('drive-category-name');
            var statusInput = document.getElementById('drive-category-status');
            var saveButton = document.getElementById('drive-category-save');
            var feedback = document.getElementById('drive-action-feedback');

            function clearErrors() {
                [nameInput, statusInput].forEach(function (input) {
                    input.classList.remove('is-invalid');
                });
                document.getElementById('drive-category-name-error').textContent = '';
                document.getElementById('drive-category-status-error').textContent = '';
            }

            function resetForm() {
                form.reset();
                form.action = form.dataset.storeUrl;
                methodOverride.disabled = true;
                document.getElementById('drive-category-modal-title').textContent = 'Add Drive Category';
                saveButton.textContent = 'Save';
                clearErrors();
            }

            function showFieldErrors(errors) {
                Object.keys(errors).forEach(function (field) {
                    var input = field === 'drive_name' ? nameInput : (field === 'status' ? statusInput : null);
                    var error = document.getElementById('drive-category-' + (field === 'drive_name' ? 'name' : field) + '-error');
                    if (input && error) {
                        input.classList.add('is-invalid');
                        error.textContent = errors[field][0];
                    } else {
                        feedback.textContent = errors[field][0];
                        feedback.className = 'alert alert-danger';
                    }
                });
            }

            document.getElementById('add-drive-category').addEventListener('click', function () {
                resetForm();
                feedback.className = 'alert d-none';
                modal.show();
            });

            $(document).on('click', '.js-edit-drive-category', function () {
                resetForm();
                form.action = this.dataset.updateUrl;
                methodOverride.disabled = false;
                nameInput.value = this.dataset.driveName;
                statusInput.value = this.dataset.status;
                document.getElementById('drive-category-modal-title').textContent = 'Edit Drive Category';
                saveButton.textContent = 'Update';
                feedback.className = 'alert d-none';
                modal.show();
            });

            form.addEventListener('submit', async function (event) {
                event.preventDefault();
                clearErrors();
                feedback.className = 'alert d-none';
                saveButton.disabled = true;
                saveButton.textContent = methodOverride.disabled ? 'Saving...' : 'Updating...';

                try {
                    var response = await fetch(form.action, {
                        method: 'POST',
                        headers: {
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': form.querySelector('[name="_token"]').value
                        },
                        body: new FormData(form)
                    });
                    var result = await response.json();

                    if (!response.ok) {
                        if (response.status === 422 && result.errors) {
                            showFieldErrors(result.errors);
                        } else {
                            feedback.textContent = result.message || 'Unable to save the drive category.';
                            feedback.className = 'alert alert-danger';
                        }
                        return;
                    }

                    modal.hide();
                    feedback.textContent = result.message;
                    feedback.className = 'alert alert-success';
                    $('#drive-category-table').DataTable().ajax.reload(null, false);
                } catch (error) {
                    feedback.textContent = 'Unable to reach the server. Please try again.';
                    feedback.className = 'alert alert-danger';
                } finally {
                    saveButton.disabled = false;
                    saveButton.textContent = methodOverride.disabled ? 'Save' : 'Update';
                }
            });
        });
    </script>
@endpush
@endcan
