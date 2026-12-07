@extends('admin.layouts.master')
@section('title', 'Edit Step: ' . $step->step_name)

@push('styles')
<style>
    .fc-fb-actions-col { width: 1%; white-space: nowrap; }
    .fc-fb-actions {
        display: inline-flex;
        align-items: center;
        flex-wrap: nowrap;
        gap: 0.25rem;
    }
    .fc-fb-actions .btn { flex-shrink: 0; }
    .fc-fb-actions__form { display: inline-flex; margin: 0; padding: 0; }
    .fc-field-form-section .border { border-color: var(--bs-border-color) !important; }
</style>
@endpush

@section('setup_content')
<div class="container-fluid">
    {{-- Flash messages --}}
    @if(session('success'))
        <div class="alert alert-success alert-dismissible fade show" role="alert">
            {{ session('success') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    @endif
    @if(session('error'))
        <div class="alert alert-danger alert-dismissible fade show" role="alert">
            {{ session('error') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    @endif
    @if($errors->any())
        <div class="alert alert-danger alert-dismissible fade show" role="alert">
            <strong>Validation errors:</strong>
            <ul class="mb-0 mt-1">
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    @endif

    {{-- Header --}}
    <x-breadcrum :title="$step->step_name">
        <div class="d-flex flex-wrap align-items-center gap-2">
            @if($step->form)
                <a href="{{ route('fc-reg.admin.forms.edit', $step->form) }}" class="btn btn-sm btn-outline-primary">
                    <i class="bi bi-arrow-left me-1" aria-hidden="true"></i>{{ $step->form->form_name }}
                </a>
            @endif
            <a href="{{ route('fc-reg.admin.form-builder.preview', $step) }}" class="btn btn-sm btn-outline-primary">
                <i class="bi bi-eye me-1" aria-hidden="true"></i>Preview
            </a>
        </div>
    </x-breadcrum>

    {{-- Step Settings Card --}}
    <div class="ds-form-section">
        <h2 class="ds-form-section-title">Step Settings</h2>
        <div>
            <form method="POST" action="{{ route('fc-reg.admin.form-builder.step.update', $step) }}">
                @csrf @method('PUT')
                <div class="row g-3">
                    <div class="col-md-3">
                        <label for="stepSettingsName" class="ds-form-label">Step Name</label>
                        <input type="text" name="step_name" id="stepSettingsName" class="form-control ds-control" value="{{ $step->step_name }}">
                    </div>
                    <div class="col-md-4">
                        @include('admin.forms.partials.fc-form-icon-picker', [
                            'selectedIcon' => old('icon', $step->icon ?: 'bi-file-text'),
                            'selectId' => 'fcFormBuilderStepIcon',
                            'formSelect' => 'form-select-sm',
                            'label' => 'Step icon',
                            'labelClass' => 'ds-form-label',
                        ])
                    </div>
                    <div class="col-md-3">
                        <label for="stepSettingsDescription" class="ds-form-label">Description</label>
                        <input type="text" name="description" id="stepSettingsDescription" class="form-control ds-control" value="{{ $step->description }}">
                    </div>
                    <div class="col-md-2 d-flex flex-wrap align-items-end gap-2">
                        <div class="form-check form-switch">
                            <input class="form-check-input" type="checkbox" name="is_active" value="1" id="stepActive" {{ $step->is_active ? 'checked' : '' }}>
                            <label class="form-check-label small" for="stepActive">Active</label>
                        </div>
                        <button type="submit" class="btn ds-btn-submit">Save</button>
                    </div>
                </div>
                <div class="row mt-2">
                    <div class="col-md-4">
                        <small class="text-muted">Target: <code>{{ $step->target_table }}</code></small>
                    </div>
                    <div class="col-md-4">
                        <small class="text-muted">Completion: <code>{{ $step->completion_column ?? '—' }}</code></small>
                    </div>
                    <div class="col-md-4">
                        <small class="text-muted">Tracker: <code>{{ $step->tracker_column ?? '—' }}</code></small>
                    </div>
                </div>
            </form>
        </div>
    </div>

    {{-- FIELDS SECTION (flat fields + documents step — not step 3 groups) --}}
    @if(! $step->usesFieldGroups())
    @if($step->isDocumentsStep())
        <div class="alert alert-info small d-flex align-items-start gap-2 mb-3">
            <i class="bi bi-info-circle mt-1"></i>
            <div>
                <strong>Joining Documents step.</strong> Add each document as a <strong>File</strong> field — its storage
                column is created automatically (named after the Field Name). Set the <em>Section</em> (e.g.
                <code>Administration Section Related Documents</code> / <code>Accounts Section Related Documents</code>) to group it.
                To show a downloadable sample, add a row in <strong>Documents → Sample Document Master</strong> using the
                <em>same Field Name</em>.
            </div>
        </div>
    @endif
    <div class="card border-0 shadow-sm mb-4">
        <div class="card-header bg-white d-flex justify-content-between align-items-center py-3">
            <h6 class="mb-0 text-uppercase small fw-bold text-muted" id="fcFieldsCountLabel">{{ $step->isDocumentsStep() ? 'Documents' : 'Fields' }} ({{ $step->fields->count() }})</h6>
            <div class="d-flex gap-2">
                @php
                    // Sections are the distinct section_heading strings on this step's fields —
                    // there is no sections table, so this list IS the set of sections.
                    $fcSections = $step->fields
                        ->pluck('section_heading')
                        ->map(fn ($s) => trim((string) $s))
                        ->filter()
                        ->unique()
                        ->sort()
                        ->values();
                @endphp
                @if($fcSections->isNotEmpty())
                    <button type="button" class="btn btn-sm btn-outline-secondary"
                        data-bs-toggle="modal" data-bs-target="#renameSectionModal"
                        title="Rename a section across all its fields at once">
                        <i class="bi bi-pencil me-1"></i>Rename Section
                    </button>
                @endif
                <button class="btn btn-sm btn-primary" data-bs-toggle="modal" data-bs-target="#addFieldModal">
                    <i class="bi bi-plus-circle me-1"></i>{{ $step->isDocumentsStep() ? 'Add Document' : 'Add Field' }}
                </button>
            </div>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover mb-0">
                    <thead>
                        <tr class="small text-muted">
                            <th style="width:40px;">#</th>
                            <th>Label</th>
                            <th>Field Name</th>
                            <th>Type</th>
                            <th>Target Column</th>
                            <th>Section</th>
                            <th>Required</th>
                            <th>Active</th>
                            <th class="fc-fb-actions-col">Actions</th>
                        </tr>
                    </thead>
                    <tbody id="fieldsList">
                        @foreach($step->fields as $field)
                            @include('admin.form-builder.partials.field-row', ['field' => $field])
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    @endif

    {{-- LEGACY DOCUMENT CHECKLIST (retired): joining documents are now managed as File fields above,
         which auto-create their storage column. Kept disabled to avoid editing the unused legacy master. --}}
    @if(false)
    <div class="card border-0 shadow-sm mb-4">
        <div class="card-header bg-white d-flex justify-content-between align-items-center py-3">
            <h6 class="mb-0 text-uppercase small fw-bold text-muted">Document Checklist ({{ $docMasters->count() }})</h6>
            <button class="btn btn-sm btn-primary" data-bs-toggle="modal" data-bs-target="#addDocMasterModal">
                <i class="bi bi-plus-circle me-1"></i>Add Document
            </button>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover mb-0">
                    <thead>
                        <tr class="small text-muted">
                            <th style="width:40px;">#</th>
                            <th>Document Name</th>
                            <th>Code</th>
                            <th>Mandatory</th>
                            <th>Active</th>
                            <th class="fc-fb-actions-col">Actions</th>
                        </tr>
                    </thead>
                    <tbody id="docMastersList">
                        @foreach($docMasters as $doc)
                            <tr data-id="{{ $doc->id }}">
                                <td class="text-muted small">{{ $doc->display_order }}</td>
                                <td class="fw-semibold small">{{ $doc->document_name }}</td>
                                <td><code class="small">{{ $doc->document_code }}</code></td>
                                <td>
                                    @if($doc->is_mandatory)
                                        <span class="badge bg-danger">Yes</span>
                                    @else
                                        <span class="badge bg-secondary">No</span>
                                    @endif
                                </td>
                                <td>
                                    @if($doc->is_active)
                                        <span class="badge bg-success">Yes</span>
                                    @else
                                        <span class="badge bg-secondary">No</span>
                                    @endif
                                </td>
                                <td class="fc-fb-actions-col">
                                    <div class="fc-fb-actions">
                                        <button type="button" class="btn btn-sm btn-outline-primary py-0 px-1" onclick="editDocMaster({{ json_encode($doc) }})" title="Edit">
                                            <i class="bi bi-pencil"></i>
                                        </button>
                                        <button type="button" class="btn btn-sm btn-outline-secondary py-0 px-1" onclick="moveDocMaster({{ $doc->id }}, 'up')" title="Move Up">
                                            <i class="bi bi-arrow-up"></i>
                                        </button>
                                        <button type="button" class="btn btn-sm btn-outline-secondary py-0 px-1" onclick="moveDocMaster({{ $doc->id }}, 'down')" title="Move Down">
                                            <i class="bi bi-arrow-down"></i>
                                        </button>
                                        @if(config('fc.form_builder_delete_enabled'))
                                            <form method="POST" action="{{ route('fc-reg.admin.form-builder.doc-master.delete', $doc) }}" class="fc-fb-actions__form" onsubmit="return confirm('Delete this document?')">
                                                @csrf @method('DELETE')
                                                <button type="submit" class="btn btn-sm btn-outline-danger py-0 px-1" title="Delete"><i class="bi bi-trash"></i></button>
                                            </form>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    @endif

    {{-- GROUPED STEP: same flat Fields table as step 1; groups managed separately --}}
    @if($step->usesFieldGroups())
    @php
        $groupedFieldCount = $step->fieldGroups->sum(fn ($g) => $g->groupFields->count());
    @endphp
    <div class="card border-0 shadow-sm mb-4">
        <div class="card-header bg-white d-flex justify-content-between align-items-center py-3">
            <h6 class="mb-0 text-uppercase small fw-bold text-muted" id="fcGroupFieldsCountLabel">Fields ({{ $groupedFieldCount }})</h6>
            <div class="d-flex gap-2">
                <button type="button" id="fcManageGroupsBtn" class="btn btn-sm btn-outline-secondary" onclick="toggleManageGroups()">
                    <i class="bi bi-collection me-1"></i>Manage Groups ({{ $step->fieldGroups->count() }})
                </button>
                <button type="button" class="btn btn-sm btn-primary" onclick="openAddGroupFieldModal()">
                    <i class="bi bi-plus-circle me-1"></i>Add Field
                </button>
            </div>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover mb-0">
                    <thead>
                        <tr class="small text-muted">
                            <th style="width:40px;">#</th>
                            <th>Label</th>
                            <th>Field Name</th>
                            <th>Type</th>
                            <th>Target Column</th>
                            <th>Section</th>
                            <th>Required</th>
                            <th>Active</th>
                            <th class="fc-fb-actions-col">Actions</th>
                        </tr>
                    </thead>
                    <tbody id="groupFieldsList">
                        @php $hasAnyGroupField = false; @endphp
                        @foreach($step->fieldGroups as $group)
                            @foreach($group->groupFields as $field)
                                @php $hasAnyGroupField = true; @endphp
                                @include('admin.form-builder.partials.group-field-row', compact('group', 'field'))
                            @endforeach
                        @endforeach
                        @if(! $hasAnyGroupField)
                            <tr>
                                <td colspan="9" class="text-center text-muted small py-4">
                                    @if($step->fieldGroups->isEmpty())
                                        No field groups yet. Use <strong>Manage Groups</strong> to add one, then <strong>Add Field</strong>.
                                    @else
                                        No fields yet. Use <strong>Add Field</strong> to add fields to a group.
                                    @endif
                                </td>
                            </tr>
                        @endif
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="modal fade" id="fcManageGroups" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-xl modal-dialog-scrollable">
            <div class="modal-content ds-modal">
                <div class="modal-header">
                    <h5 class="modal-title mb-0">Field Groups ({{ $step->fieldGroups->count() }})</h5>
                    <button type="button" class="btn btn-sm btn-primary ms-3 me-auto" onclick="fcShowModalFrom('fcManageGroups','addGroupModal')">
                        <i class="bi bi-plus-circle me-1"></i>Add Group
                    </button>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body p-0">
                    <div class="table-responsive">
                    <table class="table table-hover mb-0">
                        <thead>
                            <tr class="small text-muted">
                                <th style="width:40px;">#</th>
                                <th>Group Label</th>
                                <th>Slug</th>
                                <th>Target Table</th>
                                <th>Save Mode</th>
                                <th>Min / Max</th>
                                <th>Fields</th>
                                <th>Active</th>
                                <th class="fc-fb-actions-col">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($step->fieldGroups as $group)
                                <tr>
                                    <td class="text-muted small">{{ $group->display_order }}</td>
                                    <td class="fw-semibold small">{{ $group->group_label }}</td>
                                    <td><code class="small">{{ $group->group_name }}</code></td>
                                    <td><code class="small">{{ $group->target_table }}</code></td>
                                    <td class="small">{{ $group->save_mode === 'upsert' ? 'Upsert' : 'Replace All' }}</td>
                                    <td class="small text-muted">{{ $group->min_rows }} / {{ $group->max_rows }}</td>
                                    <td><span class="badge bg-secondary">{{ $group->groupFields->count() }}</span></td>
                                    <td>
                                        @if($group->is_active)
                                            <span class="badge bg-success">Yes</span>
                                        @else
                                            <span class="badge bg-secondary">No</span>
                                        @endif
                                    </td>
                                    <td class="fc-fb-actions-col">
                                        <div class="fc-fb-actions">
                                            <button type="button" class="btn btn-sm btn-outline-primary py-0 px-1 btn-edit-group" data-group='@json($group)' title="Edit group">
                                                <i class="bi bi-pencil"></i>
                                            </button>
                                            @if(config('fc.form_builder_delete_enabled'))
                                                <form method="POST" action="{{ route('fc-reg.admin.form-builder.group.delete', $group) }}" class="fc-fb-actions__form" onsubmit="return confirm('Delete this group and all its fields?')">
                                                    @csrf @method('DELETE')
                                                    <button type="submit" class="btn btn-sm btn-outline-danger py-0 px-1" title="Delete"><i class="bi bi-trash"></i></button>
                                                </form>
                                            @endif
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="9" class="text-center text-muted small py-4">No groups yet.</td>
                                </tr>
                            @endforelse
                        </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
    @endif
</div>

{{-- ═══════════════════════════════════════════════════════════════════ --}}
{{-- RENAME SECTION MODAL --}}
{{-- Renames one section across every field of this step. Sections are the distinct
     section_heading strings on the fields — editing them one by one is what this replaces. --}}
{{-- ═══════════════════════════════════════════════════════════════════ --}}
@if(!empty($fcSections) && $fcSections->isNotEmpty())
<div class="modal fade" id="renameSectionModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <form method="POST" action="{{ route('fc-reg.admin.form-builder.section.rename', $step) }}" class="modal-content ds-modal">
            @csrf
            <div class="modal-header">
                <h5 class="modal-title">Rename Section</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <p class="text-muted small">
                    Renames the heading on every field of this step that currently uses it.
                    Field data, order and settings are not touched.
                </p>

                <div class="mb-3">
                    <label class="ds-form-label" for="renameSectionOld">Section to rename <span class="ds-req" aria-hidden="true">*</span></label>
                    <select name="old_section_heading" id="renameSectionOld" class="form-select ds-control" required aria-required="true">
                        @foreach($fcSections as $sectionName)
                            @php
                                $sectionCount = $step->fields
                                    ->filter(fn ($f) => trim((string) $f->section_heading) === $sectionName)
                                    ->count();
                            @endphp
                            <option value="{{ $sectionName }}">{{ $sectionName }} — {{ $sectionCount }} field{{ $sectionCount === 1 ? '' : 's' }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="mb-2">
                    <label class="ds-form-label" for="renameSectionNew">New name <span class="ds-req" aria-hidden="true">*</span></label>
                    <input type="text" name="new_section_heading" id="renameSectionNew" class="form-control ds-control"
                        maxlength="200" required aria-required="true" placeholder="e.g. Contact Details">
                    <div class="ds-form-help">
                        Typing the name of an existing section merges the two — use that to repair a
                        section split by a typo.
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn ds-btn-cancel" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn ds-btn-submit">Rename Section</button>
            </div>
        </form>
    </div>
</div>
@endif

{{-- ═══════════════════════════════════════════════════════════════════ --}}
{{-- ADD FIELD MODAL --}}
{{-- ═══════════════════════════════════════════════════════════════════ --}}
<div class="modal fade" id="addFieldModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <form method="POST" id="addFieldForm" action="{{ route('fc-reg.admin.form-builder.field.store', $step) }}" class="modal-content ds-modal">
            @csrf
            <div class="modal-header">
                <h5 class="modal-title">Add Field</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div id="addFieldFormAlert" class="alert py-2 small mb-3 d-none" role="alert"></div>
                @include('admin.form-builder._field-form', ['prefix' => 'add', 'field' => null, 'showTargetTable' => true])
            </div>
            <div class="modal-footer">
                <button type="button" class="btn ds-btn-cancel" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn ds-btn-submit" id="addFieldSubmitBtn">Add Field</button>
            </div>
        </form>
    </div>
</div>

{{-- EDIT FIELD MODAL --}}
<div class="modal fade" id="editFieldModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <form method="POST" id="editFieldForm" class="modal-content ds-modal">
            @csrf @method('PUT')
            <div class="modal-header">
                <h5 class="modal-title">Edit Field</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                @include('admin.form-builder._field-form', ['prefix' => 'edit', 'field' => null, 'showTargetTable' => true])
            </div>
            <div class="modal-footer">
                <button type="button" class="btn ds-btn-cancel" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn ds-btn-submit">Update Field</button>
            </div>
        </form>
    </div>
</div>

{{-- ADD GROUP MODAL (Step 3) --}}
<div class="modal fade" id="addGroupModal" tabindex="-1">
    <div class="modal-dialog">
        <form method="POST" action="{{ route('fc-reg.admin.form-builder.group.store', $step) }}" class="modal-content ds-modal">
            @csrf
            <div class="modal-header"><h5 class="modal-title">Add Field Group</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
            <div class="modal-body">
                <div class="mb-3"><label for="addGroupName" class="ds-form-label">Group Name (slug) <span class="ds-req" aria-hidden="true">*</span></label><input type="text" name="group_name" id="addGroupName" class="form-control ds-control" required aria-required="true" placeholder="e.g. qualifications"></div>
                <div class="mb-3"><label for="addGroupLabel" class="ds-form-label">Group Label <span class="ds-req" aria-hidden="true">*</span></label><input type="text" name="group_label" id="addGroupLabel" class="form-control ds-control" required aria-required="true" placeholder="e.g. Educational Qualifications"></div>
                <div class="mb-3"><label for="addGroupTargetTable" class="ds-form-label">Target Table <span class="ds-req" aria-hidden="true">*</span></label><input type="text" name="target_table" id="addGroupTargetTable" class="form-control ds-control" required aria-required="true" placeholder="e.g. student_master_qualification_details"></div>
                <div class="row g-3">
                    <div class="col-md-4"><label for="addGroupSaveMode" class="ds-form-label">Save Mode</label><select name="save_mode" id="addGroupSaveMode" class="form-select ds-control"><option value="replace_all">Replace All</option><option value="upsert">Upsert</option></select></div>
                    <div class="col-md-4"><label for="addGroupMinRows" class="ds-form-label">Min Rows</label><input type="number" name="min_rows" id="addGroupMinRows" class="form-control ds-control" value="0" min="0"></div>
                    <div class="col-md-4"><label for="addGroupMaxRows" class="ds-form-label">Max Rows</label><input type="number" name="max_rows" id="addGroupMaxRows" class="form-control ds-control" value="20" min="1"></div>
                </div>
            </div>
            <div class="modal-footer"><button type="button" class="btn ds-btn-cancel" data-bs-dismiss="modal">Cancel</button><button type="submit" class="btn ds-btn-submit">Add Group</button></div>
        </form>
    </div>
</div>

{{-- EDIT GROUP MODAL --}}
<div class="modal fade" id="editGroupModal" tabindex="-1">
    <div class="modal-dialog">
        <form method="POST" id="editGroupForm" class="modal-content ds-modal">
            @csrf @method('PUT')
            <div class="modal-header"><h5 class="modal-title">Edit Field Group</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
            <div class="modal-body">
                <div class="mb-3"><label for="editGroupLabel" class="ds-form-label">Group Label <span class="ds-req" aria-hidden="true">*</span></label><input type="text" name="group_label" id="editGroupLabel" class="form-control ds-control" required aria-required="true"></div>
                <div class="mb-3"><label for="editGroupTargetTable" class="ds-form-label">Target Table <span class="ds-req" aria-hidden="true">*</span></label><input type="text" name="target_table" id="editGroupTargetTable" class="form-control ds-control" required aria-required="true"></div>
                <div class="row g-3">
                    <div class="col-md-4"><label for="editGroupSaveMode" class="ds-form-label">Save Mode</label><select name="save_mode" id="editGroupSaveMode" class="form-select ds-control"><option value="replace_all">Replace All</option><option value="upsert">Upsert</option></select></div>
                    <div class="col-md-4"><label for="editGroupMinRows" class="ds-form-label">Min Rows</label><input type="number" name="min_rows" id="editGroupMinRows" class="form-control ds-control" min="0"></div>
                    <div class="col-md-4"><label for="editGroupMaxRows" class="ds-form-label">Max Rows</label><input type="number" name="max_rows" id="editGroupMaxRows" class="form-control ds-control" min="1"></div>
                </div>
                <div class="form-check form-switch mt-3">
                    <input class="form-check-input" type="checkbox" name="is_active" value="1" id="editGroupActive">
                    <label class="form-check-label small" for="editGroupActive">Active</label>
                </div>
            </div>
            <div class="modal-footer"><button type="button" class="btn ds-btn-cancel" data-bs-dismiss="modal">Cancel</button><button type="submit" class="btn ds-btn-submit">Save Group</button></div>
        </form>
    </div>
</div>

{{-- ADD/EDIT GROUP FIELD MODAL --}}
<div class="modal fade" id="groupFieldModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <form method="POST" id="groupFieldForm" class="modal-content ds-modal">
            @csrf
            <input type="hidden" name="_method" id="gfMethod" value="POST">
            <div class="modal-header">
                <h5 class="modal-title" id="groupFieldModalTitle">Add Field</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3" id="gfGroupSelectWrap">
                    <label for="gfGroupSelect" class="ds-form-label">Section (field group) <span class="ds-req" aria-hidden="true">*</span></label>
                    <select id="gfGroupSelect" class="form-select ds-control" required aria-required="true">
                        <option value="">-- Select group --</option>
                        @foreach($step->fieldGroups as $group)
                            <option value="{{ $group->id }}">{{ $group->group_label }}</option>
                        @endforeach
                    </select>
                </div>
                @include('admin.form-builder._field-form', ['prefix' => 'gf', 'field' => null, 'showTargetTable' => false, 'showConditional' => true])
            </div>
            <div class="modal-footer">
                <button type="button" class="btn ds-btn-cancel" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn ds-btn-submit" id="gfSubmitBtn">Add Field</button>
            </div>
        </form>
    </div>
</div>

{{-- ADD DOCUMENT MASTER MODAL --}}
<div class="modal fade" id="addDocMasterModal" tabindex="-1">
    <div class="modal-dialog">
        <form method="POST" action="{{ route('fc-reg.admin.form-builder.doc-master.store') }}" class="modal-content ds-modal">
            @csrf
            <div class="modal-header">
                <h5 class="modal-title">Add Document</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3">
                    <label for="addDocName" class="ds-form-label">Document Name <span class="ds-req" aria-hidden="true">*</span></label>
                    <input type="text" name="document_name" id="addDocName" class="form-control ds-control" required aria-required="true" placeholder="e.g. Aadhaar Card">
                </div>
                <div class="mb-3">
                    <label for="addDocCode" class="ds-form-label">Document Code <span class="ds-req" aria-hidden="true">*</span></label>
                    <input type="text" name="document_code" id="addDocCode" class="form-control ds-control" required aria-required="true" placeholder="e.g. AADHAAR">
                    <div class="ds-form-help">Unique code for this document type</div>
                </div>
                <div class="d-flex gap-4">
                    <div class="form-check form-switch">
                        <input class="form-check-input" type="checkbox" name="is_mandatory" value="1" id="addDocMandatory">
                        <label class="form-check-label small" for="addDocMandatory">Mandatory</label>
                    </div>
                    <div class="form-check form-switch">
                        <input class="form-check-input" type="checkbox" name="is_active" value="1" id="addDocActive" checked>
                        <label class="form-check-label small" for="addDocActive">Active</label>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn ds-btn-cancel" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn ds-btn-submit">Add Document</button>
            </div>
        </form>
    </div>
</div>

{{-- EDIT DOCUMENT MASTER MODAL --}}
<div class="modal fade" id="editDocMasterModal" tabindex="-1">
    <div class="modal-dialog">
        <form method="POST" id="editDocMasterForm" class="modal-content ds-modal">
            @csrf @method('PUT')
            <div class="modal-header">
                <h5 class="modal-title">Edit Document</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3">
                    <label for="editDocName" class="ds-form-label">Document Name <span class="ds-req" aria-hidden="true">*</span></label>
                    <input type="text" name="document_name" id="editDocName" class="form-control ds-control" required aria-required="true">
                </div>
                <div class="mb-3">
                    <label for="editDocCode" class="ds-form-label">Document Code <span class="ds-req" aria-hidden="true">*</span></label>
                    <input type="text" name="document_code" id="editDocCode" class="form-control ds-control" required aria-required="true">
                </div>
                <div class="d-flex gap-4">
                    <div class="form-check form-switch">
                        <input class="form-check-input" type="checkbox" name="is_mandatory" value="1" id="editDocMandatory">
                        <label class="form-check-label small" for="editDocMandatory">Mandatory</label>
                    </div>
                    <div class="form-check form-switch">
                        <input class="form-check-input" type="checkbox" name="is_active" value="1" id="editDocActive">
                        <label class="form-check-label small" for="editDocActive">Active</label>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn ds-btn-cancel" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn ds-btn-submit">Update Document</button>
            </div>
        </form>
    </div>
</div>
@endsection

@push('scripts')
<script>
const STEP_TARGET_TABLE = '{{ $step->target_table }}';

function syncTargetColumnFromFieldName(form) {
    const nameInput = form.querySelector('.field-name-input');
    const hidden = form.querySelector('.target-column-sync');
    if (nameInput && hidden) {
        hidden.value = (nameInput.value || '').trim();
    }
}

function bindFieldNameSync(form) {
    const nameInput = form.querySelector('.field-name-input');
    if (!nameInput || nameInput.dataset.syncBound === '1') {
        return;
    }
    nameInput.dataset.syncBound = '1';
    nameInput.addEventListener('input', function() {
        syncTargetColumnFromFieldName(form);
    });
    nameInput.addEventListener('blur', function() {
        syncTargetColumnFromFieldName(form);
        const labelInput = form.querySelector('[name="label"]');
        const raw = (nameInput.value || '').trim();
        if (labelInput && !labelInput.value && raw) {
            labelInput.value = raw.replace(/_/g, ' ').replace(/\bid\b/gi, 'ID')
                .replace(/\b\w/g, function(c) { return c.toUpperCase(); });
        }
    });
}

function fcOptionsJsonToCommaList(jsonStr) {
    if (!jsonStr || !String(jsonStr).trim()) return '';
    try {
        var arr = JSON.parse(jsonStr);
        if (!Array.isArray(arr)) return String(jsonStr).trim();
        return arr.map(function (item) {
            if (item && typeof item === 'object') {
                var v = item.label != null ? item.label : item.value;
                return v != null ? String(v).trim() : '';
            }
            return String(item).trim();
        }).filter(Boolean).join(', ');
    } catch (e) {
        return String(jsonStr).trim();
    }
}

function fcCommaListToOptionsJson(commaStr) {
    var parts = String(commaStr || '').split(',').map(function (s) { return s.trim(); }).filter(Boolean);
    if (!parts.length) return '';
    return JSON.stringify(parts.map(function (p) { return { value: p, label: p }; }));
}

function syncOptionsJsonFromList(form) {
    var visible = form.querySelector('.fc-options-list-input');
    var hidden = form.querySelector('.fc-options-json-input');
    if (!hidden) return;
    hidden.value = visible ? fcCommaListToOptionsJson(visible.value) : '';
}

function syncOptionsListFromJson(form, jsonStr) {
    var visible = form.querySelector('.fc-options-list-input');
    var hidden = form.querySelector('.fc-options-json-input');
    if (!hidden) return;
    hidden.value = jsonStr || '';
    if (visible) visible.value = fcOptionsJsonToCommaList(jsonStr);
}

function getFcChoiceSource(form) {
    var checked = form.querySelector('.fc-choice-source-input:checked');
    return checked ? checked.value : 'fixed';
}

function setFcChoiceSource(form, source) {
    var radio = form.querySelector('.fc-choice-source-input[value="' + source + '"]');
    if (radio) radio.checked = true;
}

function detectFcChoiceSourceFromForm(form) {
    var lookupTable = form.querySelector('[name="lookup_table"]');
    if (lookupTable && String(lookupTable.value || '').trim()) {
        return 'lookup';
    }
    return 'fixed';
}

function clearInactiveChoiceFields(form) {
    var typeEl = form.querySelector('[name="field_type"]');
    if (!typeEl) return;
    var type = typeEl.value;
    if (['select', 'radio', 'checkbox'].indexOf(type) === -1) return;

    var source = type === 'select' ? getFcChoiceSource(form) : 'fixed';
    if (source === 'fixed') {
        ['lookup_table', 'lookup_value_column', 'lookup_label_column', 'lookup_order_column'].forEach(function (name) {
            var el = form.querySelector('[name="' + name + '"]');
            if (el) el.value = '';
        });
    } else {
        var hidden = form.querySelector('.fc-options-json-input');
        var visible = form.querySelector('.fc-options-list-input');
        if (hidden) hidden.value = '';
        if (visible) visible.value = '';
    }
}

function toggleFcFieldFormSections(form) {
    if (!form) return;
    var typeEl = form.querySelector('[name="field_type"]');
    if (!typeEl) return;
    var type = typeEl.value;
    var needsChoices = ['select', 'radio', 'checkbox'].indexOf(type) !== -1;
    var showPicker = type === 'select';
    var showFile = type === 'file';

    if (needsChoices && type !== 'select') {
        setFcChoiceSource(form, 'fixed');
    }

    var source = type === 'select' ? getFcChoiceSource(form) : 'fixed';
    var showStatic = needsChoices && source === 'fixed';
    var showLookup = type === 'select' && source === 'lookup';

    form.querySelectorAll('[data-fc-field-section="choice-picker"]').forEach(function (el) {
        el.classList.toggle('d-none', !showPicker);
    });
    form.querySelectorAll('[data-fc-field-section="choice-static"]').forEach(function (el) {
        el.classList.toggle('d-none', !showStatic);
    });
    form.querySelectorAll('[data-fc-field-section="choice-lookup"]').forEach(function (el) {
        el.classList.toggle('d-none', !showLookup);
    });
    form.querySelectorAll('[data-fc-field-section="file"]').forEach(function (el) {
        el.classList.toggle('d-none', !showFile);
    });

    if (showFile) {
        var maxKb = form.querySelector('[name="file_max_kb"]');
        var ext = form.querySelector('[name="file_extensions"]');
        if (maxKb && !String(maxKb.value || '').trim()) maxKb.value = '500';
        if (ext && !String(ext.value || '').trim()) ext.value = 'jpeg,jpg,png,pdf';
    }
}

function bindFcFieldTypeVisibility(form) {
    var typeEl = form.querySelector('[name="field_type"]');
    if (!typeEl) return;
    if (typeEl.dataset.fcTypeBound !== '1') {
        typeEl.dataset.fcTypeBound = '1';
        typeEl.addEventListener('change', function () {
            toggleFcFieldFormSections(form);
        });
    }
    form.querySelectorAll('.fc-choice-source-input').forEach(function (radio) {
        if (radio.dataset.fcSourceBound === '1') return;
        radio.dataset.fcSourceBound = '1';
        radio.addEventListener('change', function () {
            toggleFcFieldFormSections(form);
        });
    });
    toggleFcFieldFormSections(form);
}

function showAddFieldAlert(message, type) {
    var alertEl = document.getElementById('addFieldFormAlert');
    if (!alertEl) return;
    alertEl.className = 'alert py-2 small mb-3 alert-' + (type || 'success');
    alertEl.textContent = message;
    alertEl.classList.remove('d-none');
}

function hideAddFieldAlert() {
    var alertEl = document.getElementById('addFieldFormAlert');
    if (alertEl) alertEl.classList.add('d-none');
}

function resetAddFieldForm(form) {
    if (!form) return;
    form.reset();
    form.querySelectorAll('.target-column-sync').forEach(function (el) { el.value = ''; });
    form.querySelectorAll('.fc-options-json-input, .fc-options-list-input').forEach(function (el) { el.value = ''; });
    ['lookup_table', 'lookup_value_column', 'lookup_label_column', 'lookup_order_column'].forEach(function (name) {
        var el = form.querySelector('[name="' + name + '"]');
        if (el) el.value = '';
    });
    var typeEl = form.querySelector('[name="field_type"]');
    if (typeEl) typeEl.value = 'text';
    setFcChoiceSource(form, 'fixed');
    var css = form.querySelector('[name="css_class"]');
    if (css) css.value = 'col-md-6';
    var active = form.querySelector('[name="is_active"]');
    if (active) active.checked = true;
    var req = form.querySelector('[name="is_required"]');
    if (req) req.checked = false;
    toggleFcFieldFormSections(form);
    var nameInput = form.querySelector('.field-name-input');
    if (nameInput) nameInput.focus();
}

function bindOptionsListSync(form) {
    var optionsInput = form.querySelector('.fc-options-list-input');
    if (!optionsInput || optionsInput.dataset.fcOptionsBound === '1') return;
    optionsInput.dataset.fcOptionsBound = '1';
    optionsInput.addEventListener('input', function () { syncOptionsJsonFromList(form); });
    optionsInput.addEventListener('blur', function () { syncOptionsJsonFromList(form); });
}

document.querySelectorAll('#editFieldModal form, #groupFieldModal form').forEach(function (form) {
    bindFieldNameSync(form);
    bindFcFieldTypeVisibility(form);
    bindOptionsListSync(form);
    form.addEventListener('submit', function () {
        syncTargetColumnFromFieldName(form);
        syncOptionsJsonFromList(form);
        clearInactiveChoiceFields(form);
    });
});

var addFieldForm = document.getElementById('addFieldForm');
if (addFieldForm) {
    bindFieldNameSync(addFieldForm);
    bindFcFieldTypeVisibility(addFieldForm);
    bindOptionsListSync(addFieldForm);

    addFieldForm.addEventListener('submit', function (e) {
        e.preventDefault();
        syncTargetColumnFromFieldName(addFieldForm);
        syncOptionsJsonFromList(addFieldForm);
        clearInactiveChoiceFields(addFieldForm);

        var submitBtn = document.getElementById('addFieldSubmitBtn');
        var originalHtml = submitBtn ? submitBtn.innerHTML : 'Add Field';
        if (submitBtn) {
            submitBtn.disabled = true;
            submitBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Saving…';
        }

        fetch(addFieldForm.action, {
            method: 'POST',
            headers: {
                'Accept': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-TOKEN': '{{ csrf_token() }}'
            },
            body: new FormData(addFieldForm)
        })
        .then(function (res) {
            return res.json().then(function (data) {
                return { ok: res.ok, data: data };
            });
        })
        .then(function (result) {
            if (!result.ok) {
                var msg = result.data.message || 'Could not add field.';
                if (result.data.errors) {
                    msg = Object.values(result.data.errors).flat().join(' ');
                }
                showAddFieldAlert(msg, 'danger');
                return;
            }
            showAddFieldAlert(result.data.message || 'Field added successfully.', 'success');
            var tbody = document.getElementById('fieldsList');
            if (tbody && result.data.row_html) {
                tbody.insertAdjacentHTML('beforeend', result.data.row_html);
            }
            var countEl = document.getElementById('fcFieldsCountLabel');
            if (countEl && result.data.fields_count != null) {
                countEl.textContent = 'Fields (' + result.data.fields_count + ')';
            }
            resetAddFieldForm(addFieldForm);
        })
        .catch(function () {
            showAddFieldAlert('Could not add field. Please try again.', 'danger');
        })
        .finally(function () {
            if (submitBtn) {
                submitBtn.disabled = false;
                submitBtn.innerHTML = originalHtml;
            }
        });
    });
}

var addFieldModalEl = document.getElementById('addFieldModal');
if (addFieldModalEl) {
    addFieldModalEl.addEventListener('shown.bs.modal', function () {
        if (addFieldForm) bindFcFieldTypeVisibility(addFieldForm);
    });
    addFieldModalEl.addEventListener('hidden.bs.modal', function () {
        hideAddFieldAlert();
        resetAddFieldForm(addFieldForm);
    });
}

['editFieldModal', 'groupFieldModal'].forEach(function (modalId) {
    var modalEl = document.getElementById(modalId);
    if (!modalEl) return;
    modalEl.addEventListener('shown.bs.modal', function () {
        var form = modalEl.querySelector('form');
        if (form) bindFcFieldTypeVisibility(form);
    });
});

function normalizeFieldColumnLayout(value) {
    var allowed = ['col-md-3', 'col-md-6', 'col-md-9', 'col-md-12'];
    var v = (value || '').trim();
    if (allowed.indexOf(v) !== -1) return v;
    if (v === 'col-12' || v === 'col-md-12') return 'col-md-12';
    if (v === 'col-md-4' || v === 'col-3' || v === 'col-md-3') return 'col-md-3';
    if (v === 'col-9' || v === 'col-md-9') return 'col-md-9';
    if (v === 'col-6' || v === 'col-md-6') return 'col-md-6';
    return 'col-md-6';
}

// ── Edit field ─────────────────────────────────────────────────────
function editField(field) {
    const form = document.getElementById('editFieldForm');
    form.action = '{{ url("fc-reg/admin/form-builder/fields") }}/' + field.id;

    const inputs = {
        field_name: field.field_name,
        label: field.label, field_type: field.field_type,
        target_table: field.target_table, target_column: field.target_column,
        validation_rules: field.validation_rules, placeholder: field.placeholder,
        help_text: field.help_text, default_value: field.default_value,
        lookup_table: field.lookup_table,
        lookup_value_column: field.lookup_value_column, lookup_label_column: field.lookup_label_column,
        lookup_order_column: field.lookup_order_column, section_heading: field.section_heading,
        file_max_kb: field.file_max_kb, file_extensions: field.file_extensions,
        form_template: field.form_template
    };
    for (const [k, v] of Object.entries(inputs)) {
        const el = form.querySelector(`[name="${k}"]`);
        if (el) el.value = v || '';
    }
    const cssEl = form.querySelector('[name="css_class"]');
    if (cssEl) cssEl.value = normalizeFieldColumnLayout(field.css_class);
    syncOptionsListFromJson(form, field.options_json || '');
    setFcChoiceSource(form, (field.lookup_table && String(field.lookup_table).trim()) ? 'lookup' : 'fixed');
    syncTargetColumnFromFieldName(form);
    form.querySelector('[name="is_required"]').checked = !!field.is_required;
    form.querySelector('[name="is_active"]').checked = field.is_active !== false && field.is_active !== 0;
    toggleFcFieldFormSections(form);

    new bootstrap.Modal(document.getElementById('editFieldModal')).show();
}

function moveField(fieldId, direction) {
    const rows = [...document.querySelectorAll('#fieldsList tr')];
    const ids = rows.map(r => parseInt(r.dataset.id));
    const idx = ids.indexOf(fieldId);
    if (direction === 'up' && idx > 0) { [ids[idx-1], ids[idx]] = [ids[idx], ids[idx-1]]; }
    else if (direction === 'down' && idx < ids.length - 1) { [ids[idx], ids[idx+1]] = [ids[idx+1], ids[idx]]; }
    else return;

    fetch('{{ route("fc-reg.admin.form-builder.field.reorder") }}', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': '{{ csrf_token() }}' },
        body: JSON.stringify({ order: ids })
    }).then(() => location.reload());
}

// Toggle the "Manage Groups" panel explicitly (the Bootstrap data-API is not
// active in this admin theme, which is why modals here are opened via `new bootstrap.*`).
// Open the "Manage Groups" panel as a modal popup.
function toggleManageGroups() {
    var el = document.getElementById('fcManageGroups');
    if (el) new bootstrap.Modal(el).show();
}

// Smoothly switch from one open modal to another: hide the current one (if open),
// then show the target once the hide animation has finished. Avoids stacked backdrops.
function fcShowModalFrom(sourceId, targetId) {
    var targetEl = document.getElementById(targetId);
    if (!targetEl) return;
    var sourceEl = document.getElementById(sourceId);
    var sourceInst = sourceEl ? bootstrap.Modal.getInstance(sourceEl) : null;
    if (sourceInst && sourceEl.classList.contains('show')) {
        sourceEl.addEventListener('hidden.bs.modal', function () {
            new bootstrap.Modal(targetEl).show();
        }, { once: true });
        sourceInst.hide();
    } else {
        new bootstrap.Modal(targetEl).show();
    }
}

// Conditional display: the "Depends on field" dropdown lists the OTHER fields of the
// selected section, so an admin picks a real field_name instead of typing one.
const FC_GROUP_FIELD_NAMES = @json($step->fieldGroups->mapWithKeys(fn ($g) => [
    (string) $g->id => $g->groupFields->map(fn ($f) => ['name' => $f->field_name, 'label' => $f->label])->values(),
]));

function fcPopulateConditionFields(form, groupId, selectedName, selfFieldName) {
    const select = form.querySelector('.fc-condition-field-select');
    if (!select) return;
    const fields = FC_GROUP_FIELD_NAMES[String(groupId)] || [];
    select.innerHTML = '';
    const none = document.createElement('option');
    none.value = '';
    none.textContent = 'Always show';
    select.appendChild(none);
    fields.forEach(function (f) {
        if (selfFieldName && f.name === selfFieldName) return;   // a field cannot depend on itself
        const opt = document.createElement('option');
        opt.value = f.name;
        opt.textContent = f.label + ' (' + f.name + ')';
        select.appendChild(opt);
    });
    select.value = selectedName || '';
}

function openAddGroupFieldModal(groupId) {
    const form = document.getElementById('groupFieldForm');
    const groupSelect = document.getElementById('gfGroupSelect');
    const groupSelectWrap = document.getElementById('gfGroupSelectWrap');
    const selectedGroupId = groupId || (groupSelect ? groupSelect.value : '');

    if (!selectedGroupId) {
        form.action = '#';
        document.getElementById('gfMethod').value = 'POST';
        document.getElementById('groupFieldModalTitle').textContent = 'Add Field';
        document.getElementById('gfSubmitBtn').textContent = 'Add Field';
        if (groupSelectWrap) groupSelectWrap.classList.remove('d-none');
        if (groupSelect) groupSelect.required = true;
        form.querySelectorAll('input[type=text], input[type=number], textarea').forEach(el => el.value = '');
        form.querySelectorAll('.fc-options-json-input').forEach(el => { el.value = ''; });
        form.querySelectorAll('.target-column-sync').forEach(el => { el.value = ''; });
        form.querySelectorAll('input[type=checkbox]').forEach(el => el.checked = false);
        form.querySelector('[name="css_class"]').value = 'col-md-6';
        var typeEl = form.querySelector('[name="field_type"]');
        if (typeEl) typeEl.value = 'text';
        setFcChoiceSource(form, 'fixed');
        fcPopulateConditionFields(form, '', '', '');
        const isActiveEl = form.querySelector('[name="is_active"]');
        if (isActiveEl) isActiveEl.checked = true;
        toggleFcFieldFormSections(form);
        new bootstrap.Modal(document.getElementById('groupFieldModal')).show();
        return;
    }

    form.action = '{{ url("fc-reg/admin/form-builder/groups") }}/' + selectedGroupId + '/fields';
    document.getElementById('gfMethod').value = 'POST';
    document.getElementById('groupFieldModalTitle').textContent = 'Add Field';
    document.getElementById('gfSubmitBtn').textContent = 'Add Field';
    if (groupSelect) groupSelect.value = String(selectedGroupId);
    if (groupSelect) groupSelect.required = true;
    if (groupSelectWrap) groupSelectWrap.classList.remove('d-none');
    form.querySelectorAll('input[type=text], input[type=number], textarea').forEach(el => el.value = '');
    form.querySelectorAll('.fc-options-json-input').forEach(el => { el.value = ''; });
    form.querySelectorAll('.target-column-sync').forEach(el => { el.value = ''; });
    form.querySelectorAll('input[type=checkbox]').forEach(el => el.checked = false);
    form.querySelector('[name="css_class"]').value = 'col-md-6';
    var typeEl = form.querySelector('[name="field_type"]');
    if (typeEl) typeEl.value = 'text';
    setFcChoiceSource(form, 'fixed');
    fcPopulateConditionFields(form, selectedGroupId, '', '');
    const isActiveEl = form.querySelector('[name="is_active"]');
    if (isActiveEl) isActiveEl.checked = true;
    toggleFcFieldFormSections(form);

    new bootstrap.Modal(document.getElementById('groupFieldModal')).show();
}

function moveGroupField(fieldId, groupId, direction) {
    const rows = [...document.querySelectorAll('#groupFieldsList tr[data-group-id="' + groupId + '"]')];
    const ids = rows.map(r => parseInt(r.dataset.id));
    const idx = ids.indexOf(fieldId);
    if (direction === 'up' && idx > 0) { [ids[idx-1], ids[idx]] = [ids[idx], ids[idx-1]]; }
    else if (direction === 'down' && idx < ids.length - 1) { [ids[idx], ids[idx+1]] = [ids[idx+1], ids[idx]]; }
    else return;

    fetch('{{ route("fc-reg.admin.form-builder.group-field.reorder") }}', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': '{{ csrf_token() }}' },
        body: JSON.stringify({ order: ids })
    }).then(() => location.reload());
}

function editGroup(group) {
    const form = document.getElementById('editGroupForm');
    form.action = '{{ url("fc-reg/admin/form-builder/groups") }}/' + group.id;
    document.getElementById('editGroupLabel').value = group.group_label || '';
    document.getElementById('editGroupTargetTable').value = group.target_table || '';
    document.getElementById('editGroupSaveMode').value = group.save_mode || 'replace_all';
    document.getElementById('editGroupMinRows').value = group.min_rows ?? 0;
    document.getElementById('editGroupMaxRows').value = group.max_rows ?? 20;
    document.getElementById('editGroupActive').checked = group.is_active !== false && group.is_active !== 0;
    fcShowModalFrom('fcManageGroups', 'editGroupModal');
}

function editGroupField(field) {
    const form = document.getElementById('groupFieldForm');
    form.action = '{{ url("fc-reg/admin/form-builder/group-fields") }}/' + field.id;
    document.getElementById('gfMethod').value = 'PUT';
    document.getElementById('groupFieldModalTitle').textContent = 'Edit Field';
    document.getElementById('gfSubmitBtn').textContent = 'Update Field';
    const groupSelectWrap = document.getElementById('gfGroupSelectWrap');
    if (groupSelectWrap) groupSelectWrap.classList.add('d-none');
    // The group is fixed when editing; drop the required constraint so the hidden,
    // unfocusable select can't silently block the form submit (HTML5 validation).
    const gfGroupSelect = document.getElementById('gfGroupSelect');
    if (gfGroupSelect) gfGroupSelect.required = false;
    const inputs = {
        field_name: field.field_name,
        label: field.label, field_type: field.field_type,
        target_column: field.target_column, validation_rules: field.validation_rules,
        placeholder: field.placeholder,
        lookup_table: field.lookup_table, lookup_value_column: field.lookup_value_column,
        lookup_label_column: field.lookup_label_column
    };
    for (const [k, v] of Object.entries(inputs)) {
        const el = form.querySelector(`[name="${k}"]`);
        if (el) el.value = v || '';
    }
    const gfCssEl = form.querySelector('[name="css_class"]');
    if (gfCssEl) gfCssEl.value = normalizeFieldColumnLayout(field.css_class);
    syncOptionsListFromJson(form, field.options_json || '');
    setFcChoiceSource(form, (field.lookup_table && String(field.lookup_table).trim()) ? 'lookup' : 'fixed');
    syncTargetColumnFromFieldName(form);
    fcPopulateConditionFields(form, field.group_id, field.condition_field, field.field_name);
    form.querySelector('[name="is_required"]').checked = !!field.is_required;
    const isActiveEl = form.querySelector('[name="is_active"]');
    if (isActiveEl) isActiveEl.checked = field.is_active !== false && field.is_active !== 0;
    toggleFcFieldFormSections(form);

    new bootstrap.Modal(document.getElementById('groupFieldModal')).show();
}

function editDocMaster(doc) {
    const form = document.getElementById('editDocMasterForm');
    form.action = '{{ url("fc-reg/admin/form-builder/doc-masters") }}/' + doc.id;
    form.querySelector('[name="document_name"]').value = doc.document_name || '';
    form.querySelector('[name="document_code"]').value = doc.document_code || '';
    form.querySelector('[name="is_mandatory"]').checked = !!doc.is_mandatory;
    form.querySelector('[name="is_active"]').checked = doc.is_active !== false && doc.is_active !== 0;
    new bootstrap.Modal(document.getElementById('editDocMasterModal')).show();
}

function moveDocMaster(docId, direction) {
    const rows = [...document.querySelectorAll('#docMastersList tr')];
    const ids = rows.map(r => parseInt(r.dataset.id));
    const idx = ids.indexOf(docId);
    if (direction === 'up' && idx > 0) { [ids[idx-1], ids[idx]] = [ids[idx], ids[idx-1]]; }
    else if (direction === 'down' && idx < ids.length - 1) { [ids[idx], ids[idx+1]] = [ids[idx+1], ids[idx]]; }
    else return;

    fetch('{{ route("fc-reg.admin.form-builder.doc-master.reorder") }}', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': '{{ csrf_token() }}' },
        body: JSON.stringify({ order: ids })
    }).then(() => location.reload());
}

document.querySelectorAll('.btn-edit-group-field').forEach(function(btn) {
    btn.addEventListener('click', function() {
        try {
            editGroupField(JSON.parse(this.getAttribute('data-field') || '{}'));
        } catch (e) {
            console.error('Could not open group field editor', e);
        }
    });
});

document.querySelectorAll('.btn-edit-group').forEach(function(btn) {
    btn.addEventListener('click', function() {
        try {
            editGroup(JSON.parse(this.getAttribute('data-group') || '{}'));
        } catch (e) {
            console.error('Could not open group editor', e);
        }
    });
});

var gfGroupSelectEl = document.getElementById('gfGroupSelect');
if (gfGroupSelectEl) {
    gfGroupSelectEl.addEventListener('change', function () {
        const form = document.getElementById('groupFieldForm');
        const current = form.querySelector('.fc-condition-field-select');
        fcPopulateConditionFields(form, this.value, current ? current.value : '', form.querySelector('[name="field_name"]').value);
    });
}

var groupFieldForm = document.getElementById('groupFieldForm');
if (groupFieldForm) {
    groupFieldForm.addEventListener('submit', function(e) {
        if (document.getElementById('gfMethod').value !== 'POST') {
            return;
        }
        const groupSelect = document.getElementById('gfGroupSelect');
        if (!groupSelect || !groupSelect.value) {
            e.preventDefault();
            alert('Please select a section (field group) first.');
            return;
        }
        groupFieldForm.action = '{{ url("fc-reg/admin/form-builder/groups") }}/' + groupSelect.value + '/fields';
    });
}

@if($step->isDocumentsStep())
// Documents step: default the "Add Document" modal to a File field for convenience.
(function () {
    var modal = document.getElementById('addFieldModal');
    var form = document.getElementById('addFieldForm');
    if (!modal || !form) return;
    modal.addEventListener('show.bs.modal', function () {
        var typeSel = form.querySelector('.fc-field-type-select');
        if (typeSel && !typeSel.value || (typeSel && typeSel.value !== 'file')) {
            // only auto-set when opening fresh (not mid-edit); add modal is always fresh
            typeSel.value = 'file';
            typeSel.dispatchEvent(new Event('change', { bubbles: true }));
        }
    });
})();
@endif
</script>
@endpush
