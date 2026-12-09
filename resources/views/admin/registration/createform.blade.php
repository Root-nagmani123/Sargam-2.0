@extends('admin.layouts.master')

@section('title', 'Create New Form')
@section('css')
    <link href="{{ asset('css/forms.css') }}" rel="stylesheet">
    <style>
        .form-builder-page .section-entry .card-header {
            border-bottom: 1px solid var(--bs-border-color-translucent);
        }
        .form-builder-page .field-entry .card-body,
        .form-builder-page .table-entry .card-body {
            padding: 1rem 1.25rem;
        }
        @media (min-width: 576px) {
            .form-builder-page .field-toolbar,
            .form-builder-page .section-toolbar {
                flex-wrap: nowrap;
            }
        }
    </style>
@endsection
@push('styles')
    {{-- Select2 is initialised on each generated "Field name" select; the page never loaded its CSS. --}}
    @include('admin.layouts.partials.select2-assets')
@endpush
@section('setup_content')
    <div class="container-fluid form-builder-page">
        <x-breadcrum title="Create New Form" />

        @if (session('success') || session('error'))
            <div class="alert alert-{{ session('success') ? 'success' : 'danger' }} alert-dismissible fade show" role="alert">
                {{ session('success') ?? session('error') }}
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        @endif

        <form method="POST" action="{{ route('forms.save', ['formid' => $formid]) }}">
            @csrf

            <div id="sections-container" class="vstack gap-4">
                <!-- Sections will be added here -->
            </div>

            <div class="ds-form-section text-center">
                <p class="ds-form-help mt-0 mb-3">Add sections, then fields and tables inside each section.</p>
                <button type="button" class="btn btn-outline-primary d-inline-flex align-items-center gap-2" onclick="addSection()">
                    <i class="bi bi-plus-circle" aria-hidden="true"></i>
                    <span>Add new section</span>
                </button>
            </div>

            <div class="ds-form-footer">
                <a href="{{ route('forms.index') }}" class="btn ds-btn-cancel">Cancel</a>
                <button type="submit" class="btn ds-btn-submit">Save form</button>
            </div>
        </form>
    </div>
@endsection

@push('scripts')
    <script>
        const submissionColumns = @json($submissionColumns);

        function addSection() {
            const container = document.getElementById("sections-container");
            const index = container.children.length;
            const sectionHtml = `
    <div class="section-entry card overflow-hidden" id="section_${index}">
        <div class="card-header bg-body-tertiary border-0 py-3 px-3 px-md-4 d-flex flex-column flex-sm-row align-items-start align-items-sm-center justify-content-between gap-2">
            <h2 class="h6 fw-semibold text-dark mb-0">
                Section ${index + 1}
            </h2>
        </div>
        <div class="card-body p-3 p-md-4">
        <div class="mb-3">
            <label class="ds-form-label" for="section_title_${index}">Section title <span class="ds-req" aria-hidden="true">*</span></label>
            <input type="text" class="form-control ds-control" id="section_title_${index}" name="section_title[]" required aria-required="true" placeholder="e.g. Personal details">
        </div>

        <div class="mb-3">
            <label class="ds-form-label" for="section_layout_${index}">Section layout</label>
            <select class="form-select ds-control" id="section_layout_${index}" name="section_layout[]">
                <option value="col-12">1 column</option>
                <option value="col-6">2 columns</option>
                <option value="col-4">3 columns</option>
                <option value="col-3">4 columns</option>
                <option value="col-2">6 columns</option>
            </select>
        </div>

        <div id="elements-container_${index}" class="vstack gap-3">
        </div>
        <div class="section-toolbar d-flex flex-wrap gap-2 justify-content-center justify-content-md-start mt-4 pt-3 border-top border-secondary border-opacity-10">
            <button type="button" class="btn btn-sm btn-primary px-3 d-inline-flex align-items-center gap-1" onclick="addField(${index})"><i class="bi bi-input-cursor-text"></i> Add field</button>
            <button type="button" class="btn btn-sm btn-outline-primary px-3 d-inline-flex align-items-center gap-1" onclick="addTable(${index})"><i class="bi bi-table"></i> Add table</button>
            <button type="button" class="btn btn-sm btn-outline-danger px-3 d-inline-flex align-items-center gap-1" onclick="removeSection(${index})"><i class="bi bi-trash"></i> Remove section</button>
        </div>
        </div>
    </div>
`;
            container.insertAdjacentHTML("beforeend", sectionHtml);
        }

        const sectionFieldCount = {};

        function addField(sectionIndex) {
            const container = document.getElementById(`elements-container_${sectionIndex}`);
            if (!sectionFieldCount[sectionIndex]) {
                sectionFieldCount[sectionIndex] = 0;
            }
            const index = sectionFieldCount[sectionIndex]++;
            const usedColumns = Array.from(document.querySelectorAll('select[name="field_name[]"]'))
                .map(select => select.value)
                .filter(val => val !== "");

            let columnOptions = '<option value="">Select column</option>';
            submissionColumns.forEach(col => {
                if (!usedColumns.includes(col)) {
                    columnOptions += `<option value="${col}">${col}</option>`;
                }
            });

            const fieldHtml = `
        <div class="field-entry card border" id="field_${sectionIndex}_${index}">
            <div class="card-header bg-body-secondary bg-opacity-50 border-0 py-2 px-3 d-flex align-items-center justify-content-between">
                <h3 class="h6 fw-semibold text-dark mb-0">Field ${index + 1}</h3>
            </div>
            <div class="card-body p-3">
            <input type="hidden" name="field_section[]" value="${sectionIndex}">
            <div class="mb-3">
                <label class="ds-form-label" for="field_name_${sectionIndex}_${index}">Field name <span class="ds-req" aria-hidden="true">*</span></label>
                <select class="form-select ds-control select2" id="field_name_${sectionIndex}_${index}" name="field_name[]" required aria-required="true">
                    ${columnOptions}
                </select>
            </div>
            <div class="mb-3">
                <label class="ds-form-label" for="field_type_${sectionIndex}_${index}">Field type</label>
                <select class="form-select ds-control" id="field_type_${sectionIndex}_${index}" name="field_type[]">
                    <option value="text">Text</option>
                    <option value="checkbox">Checkbox</option>
                    <option value="email">Email</option>
                    <option value="textarea">Textarea</option>
                    <option value="radio">Radio</option>
                    <option value="dropdown">Dropdown</option>
                    <option value="date">Date</option>
                    <option value="file">File</option>
                    <option value="view_download">View/Download</option>
                    <option value="number">Number</option>
                    <option value="time">Time</option>
                </select>
            </div>
    <div class="mb-3 layout-options" id="layout_group_${sectionIndex}_${index}" style="display:none;">
        <label class="ds-form-label" for="field_layout_${sectionIndex}_${index}">Display layout</label>
        <select class="form-select ds-control" id="field_layout_${sectionIndex}_${index}" name="field_layout[]">
            <option value="inline">Horizontal</option>
            <option value="block">Vertical</option>
        </select>
    </div>
            <div class="mb-3">
                <label class="ds-form-label" for="field_label_${sectionIndex}_${index}">Field label <span class="ds-req" aria-hidden="true">*</span></label>
                <input type="text" class="form-control ds-control" id="field_label_${sectionIndex}_${index}" name="field_label[]" required aria-required="true" placeholder="Label shown to users">
            </div>
           <div class="mb-3 field-options" id="field_options_group_${sectionIndex}_${index}" style="display:none;">
                <label class="ds-form-label" for="field_options_${sectionIndex}_${index}">Options (comma separated)</label>
                <input type="text" class="form-control ds-control" id="field_options_${sectionIndex}_${index}" name="field_options[]" placeholder="Option A, Option B">
            </div>
          <div class="mb-3">
    <span class="ds-form-label">Required</span>
    <input type="hidden" name="is_required[${sectionIndex}_${index}]" value="0">
    <div class="form-check form-switch">
        <input class="form-check-input" type="checkbox" role="switch" name="is_required[${sectionIndex}_${index}]" value="1" id="is_required_${sectionIndex}_${index}">
        <label class="form-check-label text-body-secondary small" for="is_required_${sectionIndex}_${index}">Mark this field as required</label>
    </div>
</div>

          <!--  <div class="form-group mb-3">
                <label for="field_layout_${sectionIndex}_${index}">Layout:</label>
                <select class="form-control" id="field_layout_${sectionIndex}_${index}" name="field_layout[]">
                    <option value="vertical">Vertical</option>
                    <option value="horizontal">Horizontal</option>
                </select> -->
            <div class="field-toolbar d-flex flex-wrap gap-2 pt-2 border-top border-secondary border-opacity-10">
            <button type="button" class="btn btn-sm btn-outline-danger d-inline-flex align-items-center gap-1" onclick="removeField(${sectionIndex}, ${index})"><i class="bi bi-trash"></i> Remove field</button>
            </div>
            </div>
        </div>
    `;

            container.insertAdjacentHTML("beforeend", fieldHtml);

            const fieldTypeSelect = document.getElementById(`field_type_${sectionIndex}_${index}`);
            const optionsGroup = document.getElementById(`field_options_group_${sectionIndex}_${index}`);
            const layoutGroup = document.getElementById(`layout_group_${sectionIndex}_${index}`);

            function toggleOptionsField() {
                const val = fieldTypeSelect.value;
                if (val === 'radio' || val === 'checkbox' || val === 'dropdown') {
                    optionsGroup.style.display = 'block';
                } else {
                    optionsGroup.style.display = 'none';
                }
                if (val === 'radio' || val === 'checkbox') {
                    layoutGroup.style.display = 'block';
                } else {
                    layoutGroup.style.display = 'none';
                }
            }

            toggleOptionsField();
            fieldTypeSelect.addEventListener('change', toggleOptionsField);

            document.getElementById(`field_name_${sectionIndex}_${index}`).addEventListener('change',
                updateFieldNameOptions);

                $('.select2').select2()

        }

        function updateFieldNameOptions() {
            const allSelects = document.querySelectorAll('select[name="field_name[]"]');

            const selectedValues = Array.from(allSelects).map(select => select.value).filter(v => v !== '');

            allSelects.forEach(select => {
                const currentValue = select.value;
                while (select.firstChild) {
                    select.removeChild(select.firstChild);
                }

                const defaultOption = document.createElement('option');
                defaultOption.value = '';
                defaultOption.textContent = 'Select column';
                select.appendChild(defaultOption);

                submissionColumns.forEach(col => {
                    if (col === currentValue || !selectedValues.includes(col)) {
                        const option = document.createElement('option');
                        option.value = col;
                        option.textContent = col;
                        select.appendChild(option);
                    }
                });

                if (currentValue !== '') {
                    select.value = currentValue;
                }
            });
        }

        function removeSection(sectionIndex) {
            const section = document.getElementById(`section_${sectionIndex}`);
            if (section) {
                section.remove();
            }
        }

        function removeField(sectionIndex, fieldIndex) {
            const field = document.getElementById(`field_${sectionIndex}_${fieldIndex}`);
            if (field) {
                field.remove();
            }
        }

        function addTable(sectionIndex) {
            const container = document.getElementById(`elements-container_${sectionIndex}`);
            const index = container.children.length;

            const tableHtml = `
                <div class="table-entry card border" id="table_${sectionIndex}_${index}">
                    <div class="card-header bg-body-secondary bg-opacity-50 border-0 py-2 px-3 d-flex align-items-center justify-content-between">
                        <h3 class="h6 fw-semibold text-dark mb-0">Table ${index + 1}</h3>
                    </div>
                    <div class="card-body p-3">
                    <input type="hidden" name="table_section[]" value="${sectionIndex}">
                    <div class="row g-3 mb-3">
                        <div class="col-sm-6">
                            <label class="ds-form-label" for="table_rows_${sectionIndex}_${index}">Number of rows <span class="ds-req" aria-hidden="true">*</span></label>
                            <input type="number" class="form-control ds-control" id="table_rows_${sectionIndex}_${index}" name="table_rows[]" required aria-required="true" min="1" placeholder="e.g. 3">
                        </div>
                        <div class="col-sm-6">
                            <label class="ds-form-label" for="table_columns_${sectionIndex}_${index}">Number of columns <span class="ds-req" aria-hidden="true">*</span></label>
                            <input type="number" class="form-control ds-control" id="table_columns_${sectionIndex}_${index}" name="table_columns[]" required aria-required="true" min="1" placeholder="e.g. 2">
                        </div>
                    </div>
                    <div id="table-container${sectionIndex}_${index}" class="table-responsive border rounded-1 mb-3"></div>
                    <div class="d-flex flex-wrap gap-2">
                    <button type="button" class="btn btn-sm btn-primary d-inline-flex align-items-center gap-1" onclick="generateTable(${sectionIndex}, ${index})"><i class="bi bi-grid-3x3-gap"></i> Generate table</button>
                    <button type="button" class="btn btn-sm btn-outline-danger d-inline-flex align-items-center gap-1" onclick="removeTable(${sectionIndex}, ${index})"><i class="bi bi-trash"></i> Remove table</button>
                    </div>
                    </div>
                </div>
            `;
            container.insertAdjacentHTML("beforeend", tableHtml);
        }

        function generateTable(sectionIndex, tableIndex) {
            const rows = document.getElementById(`table_rows_${sectionIndex}_${tableIndex}`).value;
            const cols = document.getElementById(`table_columns_${sectionIndex}_${tableIndex}`).value;
            const tableContainer = document.getElementById(`table-container${sectionIndex}_${tableIndex}`);

            if (!rows || !cols) {
                tableContainer.innerHTML =
                    '<div class="alert alert-warning mb-0" role="alert"><i class="bi bi-exclamation-triangle me-2"></i>Please specify both number of rows and columns.</div>';
                return;
            }

            let table = '<table class="table table-bordered table-striped table-hover align-middle mb-0">';

            table += '<thead class="table-light"><tr>';
            for (let j = 0; j < cols; j++) {
                table +=
                    `<th class="small"><input type='text' placeholder='Column ${j + 1} heading' class='form-control form-control-sm' aria-label='Column ${j + 1} heading' name="table_column_heading_${sectionIndex}_${tableIndex}[]" required></th>`;
            }
            table += '</tr></thead>';

            for (let i = 0; i < rows; i++) {
                table += '<tr>';
                for (let j = 0; j < cols; j++) {
                    table += `<td class="small">
                <select class="form-select form-select-sm" aria-label="Row ${i + 1}, column ${j + 1} type" onchange="fieldtype(this.value, ${j + 1}, ${i + 1}, ${sectionIndex}, ${tableIndex})" name="table_row${i}_${sectionIndex}_${tableIndex}[]">
                    <option value="">Select type</option>
                    <option value="Label">Label</option>
                    <option value="Text">Text</option>
                    <option value="Date">Date</option>
                    <option value="Email">Email</option>
                    <option value="Textarea">Textarea</option>
                    <option value="Checkbox">Checkbox</option>
                    <option value="Radio Button">Radio Button</option>
                    <option value="Select Box">Select Box</option>
                    <option value="File Upload">File Upload</option>
                    <option value="View/Download">View/Download</option>
                </select>
                <div id="type_label${j + 1}_${i + 1}_${sectionIndex}_${tableIndex}" class="field-options mt-2" style='display:none'>
                    <input type="text" class="form-control form-control-sm" name="table_title${i}_${sectionIndex}_${tableIndex}[]" placeholder='Title' aria-label='Title'>
                </div>
                <div id="type_url${j + 1}_${i + 1}_${sectionIndex}_${tableIndex}" class="field-options mt-2" style='display:none'>
                    <input type="text" class="form-control form-control-sm" name="table_url${i}_${sectionIndex}_${tableIndex}[]" placeholder='URL' aria-label='URL'>
                </div>
                <div id="option${j + 1}_${i + 1}_${sectionIndex}_${tableIndex}" class="field-options mt-2" style='display:none'>
                    <input type="text" class="form-control form-control-sm" name="table_options${i}_${sectionIndex}_${tableIndex}[]" placeholder='Options (comma separated)' aria-label='Options (comma separated)'>
                </div>
                <div id="checkbox_options${j + 1}_${i + 1}_${sectionIndex}_${tableIndex}" class="field-options mt-2" style='display:none'>
                    <input type="text" class="form-control form-control-sm" name="checkbox_options${i}_${sectionIndex}_${tableIndex}[]" placeholder='Checkbox options (comma separated)' aria-label='Checkbox options (comma separated)'>
                </div>
                <div id="radio_options${j + 1}_${i + 1}_${sectionIndex}_${tableIndex}" class="field-options mt-2" style='display:none'>
                    <input type="text" class="form-control form-control-sm" name="radio_options${i}_${sectionIndex}_${tableIndex}[]" placeholder='Radio options (comma separated)' aria-label='Radio options (comma separated)'>
                </div>
            </td>`;
                }
                table += '</tr>';
            }
            table += '</table>';

            tableContainer.innerHTML = table;
        }

        function removeTable(sectionIndex, tableIndex) {
            const table = document.getElementById(`table_${sectionIndex}_${tableIndex}`);
            if (table) {
                table.remove();
            }
        }

        function fieldtype(value, col, row, sectionIndex, tableIndex) {
            const typeLabel = document.getElementById(`type_label${col}_${row}_${sectionIndex}_${tableIndex}`);
            const typeUrl = document.getElementById(`type_url${col}_${row}_${sectionIndex}_${tableIndex}`);
            const option = document.getElementById(`option${col}_${row}_${sectionIndex}_${tableIndex}`);
            const checkboxOptions = document.getElementById(`checkbox_options${col}_${row}_${sectionIndex}_${tableIndex}`);
            const radioOptions = document.getElementById(`radio_options${col}_${row}_${sectionIndex}_${tableIndex}`);

            typeLabel.style.display = value === 'Label' || value === 'View/Download' ? 'block' : 'none';
            typeUrl.style.display = value === 'View/Download' ? 'block' : 'none';
            option.style.display = value === 'Select Box' || value === 'Radio Button' || value === 'Checkbox' ? 'block' :
                'none';
            checkboxOptions.style.display = value === 'Checkbox' ? 'block' : 'none';
            radioOptions.style.display = value === 'Radio Button' ? 'block' : 'none';
        }
    </script>

@endpush
