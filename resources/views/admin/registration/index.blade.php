@extends('admin.layouts.master')

@section('title', 'Forms')

@push('styles')
<style>
    /* Parent forms read as group headers; their child forms expand beneath. */
    .reg-forms-page .programme-dt-table > tbody > tr.parent-row > td {
        background: var(--ds-surface-2);
        font-weight: 600;
    }
    .reg-forms-page .programme-dt-table > tbody > tr.child-row > td:first-child {
        border-left: 3px solid var(--ds-primary);
    }
    .reg-forms-page .programme-dt-table > tbody > tr:hover > td {
        background: var(--ds-canvas);
    }
    .reg-forms-page .toggle-child {
        color: var(--ds-ink-muted);
        line-height: 1;
        transition: transform 0.2s ease;
        user-select: none;
    }
    .reg-forms-page .toggle-child.expanded {
        transform: rotate(90deg);
    }
    .reg-forms-page .reg-template-menu {
        width: 280px;
    }
    .reg-forms-page .reg-template-list {
        max-height: 260px;
        overflow-y: auto;
    }
</style>
@endpush

@section('content')
    <div class="container-fluid reg-forms-page">
        <x-breadcrum title="Registration">
            <div class="d-flex flex-wrap align-items-center gap-2">
                <a href="{{ route('forms.create') }}" class="btn btn-primary d-inline-flex align-items-center gap-2 px-4 rounded-1 fw-semibold">
                    <i class="bi bi-plus-lg" aria-hidden="true"></i>
                    <span>Add Form</span>
                </a>

                <!-- Use Template: Bootstrap dropdown with search -->
                <div class="dropdown">
                    <button class="btn btn-outline-primary rounded-1 dropdown-toggle d-inline-flex align-items-center gap-2" type="button" id="templateDropdownBtn" data-bs-toggle="dropdown" data-bs-auto-close="outside" aria-expanded="false">
                        <i class="bi bi-files" aria-hidden="true"></i>
                        <span>Use Template</span>
                    </button>
                    <div class="dropdown-menu dropdown-menu-end p-2 reg-template-menu" aria-labelledby="templateDropdownBtn">
                        <input type="text" class="form-control form-control-sm mb-2" id="templateSearch" placeholder="Search templates..." autocomplete="off" aria-label="Search templates">
                        <div class="reg-template-list">
                            @foreach ($forms_parent as $form)
                                <a class="dropdown-item template-item" href="{{ route('forms.template.create', ['template' => $form->id]) }}">
                                    {{ $form->name }}
                                </a>
                            @endforeach
                        </div>
                    </div>
                </div>

                <a href="{{ route('forms.inactive') }}" class="btn btn-outline-secondary rounded-1 d-inline-flex align-items-center gap-2">
                    <i class="bi bi-archive" aria-hidden="true"></i>
                    <span>Archived Courses</span>
                </a>
            </div>
        </x-breadcrum>
        <x-session_message />

        <div class="card border-0 shadow-sm rounded-2">
            <div class="card-body">
                <div class="d-flex flex-column flex-lg-row align-items-lg-center justify-content-between gap-3 mb-4 programme-dt-toolbar">
                    <div class="d-flex flex-wrap align-items-center gap-2 ms-lg-auto">
                        {{-- Client-side row filter (page script), dressed like the DataTables search slot. --}}
                        <div class="programme-dt-search">
                            <div class="dataTables_filter">
                                <label class="mb-0">
                                    <input type="search" id="formSearch" class="form-control" placeholder="Search forms..." aria-label="Search forms">
                                </label>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="programme-dt-panel">
                    <div class="table-responsive">
                        <table id="registration_forms" class="table table-hover align-middle mb-0 w-100 programme-dt-table">
                            <thead>
                                <tr>
                                    <th scope="col" style="width:48px;"><span class="visually-hidden">Expand</span></th>
                                    <th scope="col">S. No.</th>
                                    <th scope="col">Form ID</th>
                                    <th scope="col">Course Name</th>
                                    <th scope="col">Form Name</th>
                                    <th scope="col">Status</th>
                                    <th scope="col">Action</th>
                                    <th scope="col">Position</th>
                                </tr>
                            </thead>
                            <tbody>
                                @php $serial = 1; @endphp

                                @foreach ($groupedForms[null] ?? [] as $parent)
                                    {{-- Parent Row --}}
                                    <tr class="parent-row" data-id="{{ $parent->id }}">
                                        <td class="text-center">
                                            @if (isset($groupedForms[$parent->id]) && count($groupedForms[$parent->id]) > 0)
                                                <button type="button" class="toggle-child btn btn-link p-0 border-0" aria-label="Show / hide forms under {{ $parent->name }}">
                                                    <i class="bi bi-chevron-right" aria-hidden="true"></i>
                                                </button>
                                            @endif
                                        </td>
                                        <td>{{ $serial++ }}</td>
                                        <td>{{ $parent->id }}</td>
                                        <td>
                                            <i class="bi bi-folder2 text-muted me-1" aria-hidden="true"></i>
                                            <strong>{{ $parent->name }}</strong>
                                        </td>
                                        <td>{{ $parent->description }}</td>
                                        <td>@include('admin.registration.partials.form-status', ['visible' => $parent->visible])</td>
                                        <td>@include('admin.registration.partials.form-actions', ['form' => $parent])</td>
                                        <td></td>
                                    </tr>

                                    {{-- Child Rows --}}
                                    @if (isset($groupedForms[$parent->id]))
                                        @foreach ($groupedForms[$parent->id] as $index => $child)
                                            <tr class="child-row" data-parent="{{ $parent->id }}"
                                                style="display:none;">
                                                <td></td>
                                                <td>{{ $serial++ }}</td>
                                                <td>{{ $child->id }}</td>
                                                <td>
                                                    <span class="text-muted ms-2" aria-hidden="true">└─</span>
                                                    <i class="bi bi-file-earmark-text text-primary me-1" aria-hidden="true"></i>
                                                    {{ $child->name ?? '' }}
                                                </td>
                                                <td>{{ $child->description }}</td>
                                                <td>@include('admin.registration.partials.form-status', ['visible' => $child->visible])</td>
                                                <td>@include('admin.registration.partials.form-actions', ['form' => $child])</td>
                                                <td class="text-center text-nowrap">
                                                    @if ($index > 0)
                                                        <button type="button" class="btn btn-sm btn-outline-secondary rounded-1 btn-move"
                                                            data-id="{{ $child->id }}" data-direction="up"
                                                            title="Move Up" aria-label="Move Up"><i class="bi bi-arrow-up" aria-hidden="true"></i></button>
                                                    @endif
                                                    @if ($index < count($groupedForms[$parent->id]) - 1)
                                                        <button type="button" class="btn btn-sm btn-outline-secondary rounded-1 btn-move"
                                                            data-id="{{ $child->id }}" data-direction="down"
                                                            title="Move Down" aria-label="Move Down"><i class="bi bi-arrow-down" aria-hidden="true"></i></button>
                                                    @endif
                                                </td>
                                            </tr>
                                        @endforeach
                                    @endif
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection

@push('scripts')
    <script>
        $(document).ready(function() {
            // Template dropdown search filter
            $('#templateSearch').on('keyup', function() {
                var val = $(this).val().toLowerCase();
                $('.template-item').each(function() {
                    $(this).toggle($(this).text().toLowerCase().indexOf(val) > -1);
                });
            });
            // Auto-focus search when dropdown opens
            $('#templateDropdownBtn').on('shown.bs.dropdown', function() {
                $('#templateSearch').val('').trigger('keyup').focus();
            });

            // Simple search filter — no DataTable overhead for smooth scrolling
            $('#formSearch').on('keyup', function() {
                var val = $(this).val().toLowerCase();
                $('#registration_forms tbody tr.parent-row').each(function() {
                    var row = $(this);
                    var parentId = row.data('id');
                    var text = row.text().toLowerCase();
                    var match = text.indexOf(val) > -1;
                    row.toggle(match);
                    if (!match) {
                        $('tr.child-row[data-parent="' + parentId + '"]').hide();
                        row.find('.toggle-child').removeClass('expanded');
                    }
                });
            });

            // Expand/Collapse child rows
            $('#registration_forms tbody').on('click', '.toggle-child', function(e) {
                e.stopPropagation();
                e.preventDefault();
                var icon = $(this);
                var tr = icon.closest('tr');
                var parentId = tr.data('id');
                var children = $('tr.child-row[data-parent="' + parentId + '"]');
                var isExpanded = icon.hasClass('expanded');

                if (isExpanded) {
                    children.each(function() {
                        $(this).css('display', 'none');
                    });
                    icon.removeClass('expanded');
                } else {
                    children.each(function() {
                        $(this).css('display', 'table-row');
                    });
                    icon.addClass('expanded');
                }
            });

            // Toggle visibility via AJAX
            $(document).on('change', '.toggle-visible-switch', function() {
                var switchEl = $(this);
                var id = switchEl.data('id');
                switchEl.prop('disabled', true);

                $.ajax({
                    url: '/registration/forms/' + id + '/toggle-visible',
                    method: 'POST',
                    headers: { 'X-CSRF-TOKEN': '{{ csrf_token() }}' },
                    contentType: 'application/json',
                    data: JSON.stringify({}),
                    success: function(data) {
                        switchEl.prop('disabled', false);
                        if (!data.success) {
                            switchEl.prop('checked', !switchEl.prop('checked'));
                            alert('Failed to update visibility.');
                            return;
                        }
                        // Badge (Status column) and switch caption follow the saved state.
                        var on = switchEl.prop('checked');
                        switchEl.closest('tr').find('.ds-status')
                            .toggleClass('ds-status--success', on).toggleClass('ds-status--danger', !on)
                            .text(on ? 'Active' : 'Inactive');
                        switchEl.closest('.ds-act').find('.ds-act__label').text(on ? 'Deactivate' : 'Activate');
                    },
                    error: function() {
                        switchEl.prop('disabled', false);
                        switchEl.prop('checked', !switchEl.prop('checked'));
                        alert('An error occurred while updating visibility.');
                    }
                });
            });

            // Move Up / Move Down via AJAX
            $(document).on('click', '.btn-move', function() {
                var btn = $(this);
                var id = btn.data('id');
                var direction = btn.data('direction');
                var url = '/registration/forms/' + id + '/move' + direction;

                btn.prop('disabled', true);

                $.ajax({
                    url: url,
                    method: 'POST',
                    headers: { 'X-CSRF-TOKEN': '{{ csrf_token() }}' },
                    contentType: 'application/json',
                    data: JSON.stringify({}),
                    success: function(data) {
                        if (data.success) {
                            var currentRow = btn.closest('tr');
                            if (direction === 'up') {
                                var prevRow = currentRow.prev('tr.child-row');
                                if (prevRow.length) {
                                    currentRow.insertBefore(prevRow);
                                }
                            } else {
                                var nextRow = currentRow.next('tr.child-row');
                                if (nextRow.length) {
                                    currentRow.insertAfter(nextRow);
                                }
                            }
                            updateMoveButtons(currentRow.data('parent'));
                        } else {
                            alert(data.message || 'Failed to move form.');
                        }
                        btn.prop('disabled', false);
                    },
                    error: function() {
                        alert('An error occurred while moving the form.');
                        btn.prop('disabled', false);
                    }
                });
            });

            function updateMoveButtons(parentId) {
                var children = $('tr.child-row[data-parent="' + parentId + '"]');
                children.each(function(index) {
                    var td = $(this).find('td:last');
                    var childId = $(this).find('.toggle-visible-switch').data('id');
                    td.empty();
                    if (index > 0) {
                        td.append('<button type="button" class="btn btn-sm btn-outline-secondary rounded-1 btn-move" data-id="' + childId + '" data-direction="up" title="Move Up" aria-label="Move Up"><i class="bi bi-arrow-up" aria-hidden="true"></i></button> ');
                    }
                    if (index < children.length - 1) {
                        td.append('<button type="button" class="btn btn-sm btn-outline-secondary rounded-1 btn-move" data-id="' + childId + '" data-direction="down" title="Move Down" aria-label="Move Down"><i class="bi bi-arrow-down" aria-hidden="true"></i></button>');
                    }
                });
            }
        });
    </script>
@endpush
