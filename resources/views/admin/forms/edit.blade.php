@extends('admin.layouts.master')
@section('title', 'Edit: ' . $form->form_name)

@section('setup_content')
<div class="container-fluid">
    {{-- Flash messages --}}
    @if(session('success'))
        <div class="alert alert-success alert-dismissible fade show" role="alert">
            {{ session('success') }}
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
    <x-breadcrum :title="$form->form_name">
        <a href="{{ route('fc-reg.forms.dashboard', $form) }}" class="btn btn-sm btn-outline-primary" target="_blank" rel="noopener">
            <i class="bi bi-eye me-1" aria-hidden="true"></i>User View
        </a>
    </x-breadcrum>

    {{-- Form Settings Card --}}
    <div class="ds-form-section">
        <h2 class="ds-form-section-title">Form Settings</h2>
        <div>
            <form method="POST" action="{{ route('fc-reg.admin.forms.update', $form) }}" class="fc-form-settings">
                @csrf @method('PUT')

                {{-- Single row: Name | Icon | Consolidation | Active + Save --}}
                <div class="row g-3 g-lg-4 align-items-start fc-form-settings__main-row">
                    <div class="col-xl-3 col-lg-6">
                        <label class="ds-form-label" for="fcEditFormName">Form Name <span class="ds-req" aria-hidden="true">*</span></label>
                        <input type="text" name="form_name" id="fcEditFormName" class="form-control ds-control fc-form-settings__field" value="{{ $form->form_name }}" required aria-required="true">
                        <small class="text-muted d-block mt-2 pt-2 border-top border-light-subtle">Slug: <code class="user-select-all">{{ $form->form_slug }}</code></small>
                    </div>
                    <div class="col-xl-3 col-lg-6">
                        @include('admin.forms.partials.fc-form-icon-picker', [
                            'selectedIcon' => old('icon', $form->icon ?: 'bi-file-text'),
                            'selectId' => 'fcEditFormIcon',
                            'formSelect' => '',
                            'label' => 'Form icon',
                            'labelClass' => 'ds-form-label',
                            'showHelp' => false,
                            'wrapperClass' => 'mb-0',
                            'toggleClass' => 'fc-form-settings__field',
                        ])
                        <small class="text-muted d-block mt-2 pt-2 border-top border-light-subtle">User ID Column: <code class="user-select-all">{{ $form->user_identifier }}</code></small>
                    </div>
                    <div class="col-xl-3 col-lg-6">
                        <label class="ds-form-label" for="fcEditCourseMasterPk">Linked Programme (Course Master)</label>
                        <select name="course_master_pk" id="fcEditCourseMasterPk" class="form-select ds-control fc-form-settings__field @error('course_master_pk') is-invalid @enderror">
                            <option value="">-- Not linked --</option>
                            @foreach($courses ?? [] as $pk => $name)
                                <option value="{{ $pk }}" {{ (int) old('course_master_pk', $form->course_master_pk) === (int) $pk ? 'selected' : '' }}>{{ $name }}</option>
                            @endforeach
                        </select>
                        @error('course_master_pk') <div class="invalid-feedback d-block">{{ $message }}</div> @enderror
                        <small class="text-muted d-block mt-2 pt-2 border-top border-light-subtle">
                            @if($form->courseMaster)
                                Programme: <strong>{{ $form->courseMaster->course_name }}</strong>
                            @else
                                <span class="text-warning">Required before activating this form.</span>
                            @endif
                        </small>
                    </div>
                    <div class="col-xl-3 col-lg-6">
                        <label class="ds-form-label" for="fcEditConsolidationTable">Consolidation / Tracking Table</label>
                        <select name="consolidation_table" id="fcEditConsolidationTable" class="form-select ds-control fc-form-settings__field" {{ config('fc.form_tracking_table_enabled') ? '' : 'disabled' }}>
                            <option value="">-- None (no step tracking) --</option>
                            @foreach($tables as $table)
                                <option value="{{ $table }}" {{ $form->consolidation_table === $table ? 'selected' : '' }}>{{ $table }}</option>
                            @endforeach
                        </select>
                        <small class="text-muted d-block mt-2 pt-2 border-top border-light-subtle">
                            @if(config('fc.form_tracking_table_enabled'))
                                Existing table to track step completion. Leave blank if not needed.
                            @else
                                <i class="bi bi-lock-fill me-1"></i>Locked — repointing this makes every trainee's step progress read from a different table.
                            @endif
                        </small>
                    </div>
                    <div class="col-xl-3 col-lg-6">
                        <label class="ds-form-label" for="formRequiresAllSteps">Registration Complete When</label>
                        <div class="d-flex align-items-center gap-2 flex-wrap fc-form-settings__field">
                            <div class="form-check form-switch mb-0 flex-shrink-0">
                                <input class="form-check-input" type="checkbox" name="registration_requires_all_steps" value="1"
                                       id="formRequiresAllSteps" {{ $form->registration_requires_all_steps ? 'checked' : '' }}
                                       {{ config('fc.form_completion_rule_enabled') ? '' : 'disabled' }}>
                                <label class="form-check-label small fw-semibold" for="formRequiresAllSteps">All steps done</label>
                            </div>
                        </div>
                        <small class="text-muted d-block mt-2 pt-2 border-top border-light-subtle">
                            Off (default): a trainee counts as registered after the first two steps.
                            On: only after every step that applies to them — steps marked “not applicable” are excluded.
                            Affects who appears in Migrate Students. Leave off for existing courses.
                            @unless(config('fc.form_completion_rule_enabled'))
                                <span class="d-block mt-1"><i class="bi bi-lock-fill me-1"></i>Locked.</span>
                            @endunless
                        </small>
                    </div>
                    <div class="col-xl-3 col-lg-6">
                        <label class="ds-form-label" for="formActive">Status</label>
                        <div class="d-flex align-items-center gap-2 flex-wrap fc-form-settings__field fc-form-settings__actions-cell">
                            <div class="form-check form-switch mb-0 flex-shrink-0">
                                <input class="form-check-input" type="checkbox" name="is_active" value="1" id="formActive" {{ $form->is_active ? 'checked' : '' }}
                                       {{ config('fc.form_activate_enabled') ? '' : 'disabled' }}>
                                <label class="form-check-label small fw-semibold" for="formActive">Active</label>
                            </div>
                            <button type="submit" class="btn ds-btn-submit text-nowrap">
                                Save changes
                            </button>
                        </div>
                        @unless(config('fc.form_activate_enabled'))
                            <small class="text-muted d-block mt-2 pt-2 border-top border-light-subtle">
                                <i class="bi bi-lock-fill me-1"></i>Locked — switching this off removes the form from every trainee at once.
                            </small>
                        @endunless
                    </div>
                </div>

                {{-- Description full width --}}
                <div class="row mt-3">
                    <div class="col-12">
                        <label class="ds-form-label" for="fcEditFormDescription">Description</label>
                        <textarea name="description" id="fcEditFormDescription" class="form-control ds-control" rows="3" placeholder="Brief description of this form">{{ $form->description }}</textarea>
                    </div>
                </div>
            </form>
        </div>
    </div>

    {{-- Steps Section --}}
    <div class="card border-0 shadow-sm mb-4">
        <div class="card-header bg-white d-flex justify-content-between align-items-center py-3">
            <h6 class="mb-0 text-uppercase small fw-bold text-muted">Steps ({{ $form->steps->count() }})</h6>
            @if(config('fc.form_step_add_enabled'))
                <button class="btn btn-sm btn-primary" data-bs-toggle="modal" data-bs-target="#addStepModal">
                    <i class="bi bi-plus-circle me-1"></i>Add Step
                </button>
            @else
                <span class="small text-muted"><i class="bi bi-lock-fill me-1"></i>Adding steps is locked</span>
            @endif
        </div>
        <div class="card-body p-0">
            @if($form->steps->isEmpty())
                <div class="text-center py-5 text-muted">
                    <i class="bi bi-layers display-4"></i>
                    <p class="mt-3 mb-0">No steps yet. Click "Add Step" to add the first step.</p>
                </div>
            @else
                <div class="px-3 pt-3 pb-2 border-bottom border-light">
                    <p class="small text-muted mb-0">
                        <i class="bi bi-info-circle me-1 text-primary"></i>
                        Trainees see steps <strong>in order</strong>: a step is only shown as <strong>Completed</strong> after every earlier step is finished (even if <code>step2_done</code> or detail completion columns are already set in the database).
                        Set <strong>Consolidation / Tracking Table</strong> in Form Settings (e.g. <code>student_masters</code>) so tracker columns match where flags are stored.
                    </p>
                </div>
                <div class="table-responsive">
                    <table class="table table-hover mb-0">
                        <thead>
                            <tr class="small text-muted">
                                <th style="width:50px;">#</th>
                                <th>Step Name</th>
                                <th>Slug</th>
                                <th>Target Table</th>
                                <th>Tracker</th>
                                <th>Active</th>
                                <th style="width:280px;">
                                    Actions
                                    @unless(config('fc.form_step_actions_enabled'))
                                        <i class="bi bi-lock-fill text-muted ms-1" title="Editing a step and its fields is locked"></i>
                                    @endunless
                                </th>
                            </tr>
                        </thead>
                        <tbody id="stepsList">
                            @foreach($form->steps as $step)
                                @php
                                    $stepEditJson = json_encode([
                                        'u' => route('fc-reg.admin.forms.step.update', $step),
                                        'step_number' => $step->step_number,
                                        'step_name' => $step->step_name,
                                        'step_slug' => $step->step_slug,
                                        'target_table' => $step->target_table,
                                        'completion_column' => $step->completion_column,
                                        'tracker_column' => $step->tracker_column,
                                        'applicability_rule' => $step->applicability_rule,
                                        'description' => $step->description,
                                        'icon' => $step->icon ?: 'bi-file-text',
                                        'is_active' => (bool) $step->is_active,
                                    ], JSON_INVALID_UTF8_SUBSTITUTE);
                                    $stepEditJson = $stepEditJson === false ? '{}' : $stepEditJson;
                                    $stepEditB64 = base64_encode($stepEditJson);
                                @endphp
                                <tr data-id="{{ $step->id }}">
                                    <td class="text-muted">{{ $step->step_number }}</td>
                                    <td>
                                        <i class="bi {{ $step->icon ?? 'bi-file-text' }} me-1 text-primary"></i>
                                        <span class="fw-semibold">{{ $step->step_name }}</span>
                                    </td>
                                    <td><code class="small">{{ $step->step_slug }}</code></td>
                                    <td><code class="small">{{ $step->target_table }}</code></td>
                                    <td><code class="small">{{ $step->tracker_column ?? '—' }}</code></td>
                                    <td>
                                        @if($step->is_active)
                                            <span class="badge bg-success">Yes</span>
                                        @else
                                            <span class="badge bg-secondary">No</span>
                                        @endif
                                    </td>
                                    <td>
                                        @if(config('fc.form_step_actions_enabled'))
                                            <button type="button"
                                                class="btn btn-sm btn-outline-secondary py-0 px-2"
                                                title="Edit step name, slug, tables, tracker…"
                                                data-bs-toggle="modal"
                                                data-bs-target="#editStepModal"
                                                data-step-b64="{{ $stepEditB64 }}">
                                                <i class="bi bi-gear me-1"></i>Step
                                            </button>
                                            <a href="{{ route('fc-reg.admin.form-builder.step', $step) }}" class="btn btn-sm btn-outline-primary py-0 px-2" title="Edit fields for this step">
                                                <i class="bi bi-pencil me-1"></i>Fields
                                            </a>
                                        @endif
                                        @if(config('fc.form_step_reorder_enabled'))
                                            <button class="btn btn-sm btn-outline-secondary py-0 px-1" onclick="moveStep({{ $step->id }}, 'up')" title="Move Up">
                                                <i class="bi bi-arrow-up"></i>
                                            </button>
                                            <button class="btn btn-sm btn-outline-secondary py-0 px-1" onclick="moveStep({{ $step->id }}, 'down')" title="Move Down">
                                                <i class="bi bi-arrow-down"></i>
                                            </button>
                                        @endif
                                        @if(config('fc.form_builder_delete_enabled'))
                                            <form method="POST" action="{{ route('fc-reg.admin.forms.step.delete', $step) }}" class="d-inline" onsubmit="return confirm('Delete this step and all its fields?')">
                                                @csrf @method('DELETE')
                                                <button class="btn btn-sm btn-outline-danger py-0 px-1" title="Delete"><i class="bi bi-trash"></i></button>
                                            </form>
                                        @endif
                                        @unless(config('fc.form_step_actions_enabled') || config('fc.form_step_reorder_enabled') || config('fc.form_builder_delete_enabled'))
                                            {{-- Every control in this cell is locked. Say so: a blank Actions
                                                 cell reads as a rendering fault, not a deliberate lock. --}}
                                            <span class="text-muted small"><i class="bi bi-lock-fill me-1"></i>Locked</span>
                                        @endunless
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    </div>

    {{-- Quick Access: URLs for users (same layout for both) --}}
    <div class="card border-0 shadow-sm">
        <div class="card-body">
            <label for="formUrl" class="ds-form-label">Form URL for Users</label>
            <div class="input-group mb-3">
                <span class="input-group-text"><i class="bi bi-link-45deg"></i></span>
                <input type="text" class="form-control ds-control" readonly value="{{ route('fc-reg.forms.dashboard', $form) }}" id="formUrl">
                <button type="button" class="btn btn-outline-secondary" onclick="copyInputToClipboard('formUrl', this)">
                    <i class="bi bi-clipboard"></i> Copy
                </button>
            </div>

            <label for="landingUrl" class="ds-form-label">Landing Page URL for Users</label>
            <p class="ds-form-help mt-0 mb-2">
                Share <strong>this</strong> link for <strong>{{ $form->form_name }}</strong>. The public page shows
                “Programme link recognised … {{ $form->form_name }}” only when candidates open a URL that includes
                this form token — not the generic “User Landing Page” menu link.
            </p>
            <div class="input-group">
                <span class="input-group-text"><i class="bi bi-link-45deg"></i></span>
                <input type="text" class="form-control ds-control" readonly value="{{ route('frontpage.index', ['form' => $form->getRouteKey()]) }}" id="landingUrl">
                <button type="button" class="btn btn-outline-secondary" onclick="copyInputToClipboard('landingUrl', this)">
                    <i class="bi bi-clipboard"></i> Copy
                </button>
            </div>
        </div>
    </div>
</div>

{{-- ADD STEP MODAL --}}
<div class="modal fade" id="addStepModal" tabindex="-1" aria-labelledby="addStepModalTitle" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <form method="POST" action="{{ route('fc-reg.admin.forms.step.store', $form) }}" class="modal-content ds-modal">
            @csrf
            <div class="modal-header">
                <h5 class="modal-title" id="addStepModalTitle">Add Step to {{ $form->form_name }}</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="row g-3">
                    <div class="col-md-6">
                        <label for="addStepName" class="ds-form-label">Step Name <span class="ds-req" aria-hidden="true">*</span></label>
                        <input type="text" name="step_name" id="addStepName" class="form-control ds-control" required aria-required="true" placeholder="e.g. Personal Details">
                    </div>
                    <div class="col-md-6">
                        <label for="addStepSlug" class="ds-form-label">Step Slug <span class="ds-req" aria-hidden="true">*</span></label>
                        <input type="text" name="step_slug" id="addStepSlug" class="form-control ds-control" required aria-required="true" placeholder="e.g. personal-details">
                        <div class="ds-form-help">Unique slug (lowercase, hyphens, underscores only)</div>
                    </div>
                    <div class="col-md-6">
                        <label for="addStepTargetTable" class="ds-form-label">Target Table <span class="ds-req" aria-hidden="true">*</span></label>
                        <select name="target_table" id="addStepTargetTable" class="form-select ds-control" required aria-required="true">
                            <option value="">-- Select existing table --</option>
                            @foreach($tables as $table)
                                <option value="{{ $table }}" {{ (isset($referenceSteps[$nextStepNumber]) && $referenceSteps[$nextStepNumber] === $table) ? 'selected' : '' }}>{{ $table }}</option>
                            @endforeach
                        </select>
                        <div class="ds-form-help">Auto-selected based on step {{ $nextStepNumber }} reference table. You can change it.</div>
                    </div>
                    <div class="col-md-6">
                        @include('admin.forms.partials.fc-form-icon-picker', [
                            'selectedIcon' => old('icon', 'bi-file-text'),
                            'selectId' => 'fcAddStepIcon',
                            'formSelect' => 'form-select-sm',
                            'label' => 'Step icon',
                            'labelClass' => 'ds-form-label',
                        ])
                    </div>
                    <div class="col-md-6">
                        <label for="addStepCompletionCol" class="ds-form-label">Completion Column</label>
                        <input type="text" name="completion_column" id="addStepCompletionCol" class="form-control ds-control" placeholder="e.g. step1_completed">
                        <div class="ds-form-help">Existing column in target table marked as 1 when step is done</div>
                    </div>
                    <div class="col-md-6">
                        <label for="addStepTrackerCol" class="ds-form-label">Tracker Column</label>
                        <input type="text" name="tracker_column" id="addStepTrackerCol" class="form-control ds-control" placeholder="e.g. step1_done">
                        <div class="ds-form-help">Existing column in consolidation table to track completion</div>
                    </div>
                    <div class="col-md-6">
                        <label for="addStepApplicability" class="ds-form-label">Applies To</label>
                        <select name="applicability_rule" id="addStepApplicability" class="form-select ds-control">
                            <option value="">Every trainee</option>
                            <option value="ph_value_present">Only trainees with a PH value on the roster</option>
                        </select>
                        <div class="ds-form-help">A step that does not apply is shown disabled, is skipped in the flow, and is left out of that trainee's progress count</div>
                    </div>
                    <div class="col-12">
                        <label for="addStepDescription" class="ds-form-label">Description</label>
                        <textarea name="description" id="addStepDescription" class="form-control ds-control" rows="2" placeholder="Brief description of what this step collects"></textarea>
                    </div>
                    <div class="col-md-6">
                        <div class="form-check form-switch mt-3">
                            <input class="form-check-input" type="checkbox" name="has_groups" value="1" id="hasGroups">
                            <label class="form-check-label small" for="hasGroups">
                                This step uses field groups (tabs with repeatable rows, like Step 3)
                            </label>
                        </div>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn ds-btn-cancel" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn ds-btn-submit">Add Step</button>
            </div>
        </form>
    </div>
</div>

{{-- EDIT STEP MODAL --}}
<div class="modal fade" id="editStepModal" tabindex="-1" aria-labelledby="editStepModalTitle" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <form method="POST" action="" class="modal-content ds-modal" id="editStepForm">
            @csrf
            @method('PUT')
            <div class="modal-header">
                <h5 class="modal-title" id="editStepModalTitle">Edit step</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <p class="small text-muted mb-3" id="editStepMeta">Step <span id="editStepNumberLabel"></span> — update slug or target table only if you know downstream URLs and data rely on them.</p>
                <div class="row g-3">
                    <div class="col-md-6">
                        <label for="editStepName" class="ds-form-label">Step Name <span class="ds-req" aria-hidden="true">*</span></label>
                        <input type="text" name="step_name" id="editStepName" class="form-control ds-control" required aria-required="true">
                    </div>
                    <div class="col-md-6">
                        <label for="editStepSlug" class="ds-form-label">Step Slug <span class="ds-req" aria-hidden="true">*</span></label>
                        <input type="text" name="step_slug" id="editStepSlug" class="form-control ds-control" required aria-required="true" pattern="[a-z0-9\-_]+" title="Lowercase letters, numbers, hyphens, underscores"
                               {{ config('fc.form_step_structure_enabled') ? '' : 'disabled' }}>
                        <div class="ds-form-help">
                            @if(config('fc.form_step_structure_enabled'))
                                Must stay unique across all forms.
                            @else
                                <i class="bi bi-lock-fill me-1"></i>Locked — changing it breaks bookmarked step URLs.
                            @endif
                        </div>
                    </div>
                    <div class="col-md-6">
                        <label for="editStepTargetTable" class="ds-form-label">Target Table <span class="ds-req" aria-hidden="true">*</span></label>
                        <select name="target_table" id="editStepTargetTable" class="form-select ds-control" required aria-required="true" {{ config('fc.form_step_structure_enabled') ? '' : 'disabled' }}>
                            @foreach($tables as $table)
                                <option value="{{ $table }}">{{ $table }}</option>
                            @endforeach
                        </select>
                        @unless(config('fc.form_step_structure_enabled'))
                            <div class="ds-form-help"><i class="bi bi-lock-fill me-1"></i>Locked — repointing this orphans every answer already collected for the step.</div>
                        @endunless
                    </div>
                    <div class="col-md-6">
                        @include('admin.forms.partials.fc-form-icon-picker', [
                            'selectedIcon' => 'bi-file-text',
                            'selectId' => 'fcEditStepIcon',
                            'formSelect' => 'form-select-sm',
                            'label' => 'Step icon',
                            'labelClass' => 'ds-form-label',
                            'showHelp' => false,
                        ])
                    </div>
                    <div class="col-md-6">
                        <label for="editStepCompletionCol" class="ds-form-label">Completion Column</label>
                        <input type="text" name="completion_column" id="editStepCompletionCol" class="form-control ds-control" placeholder="e.g. step1_completed"
                               {{ config('fc.form_step_tracker_enabled') ? '' : 'disabled' }}>
                        <div class="ds-form-help">Column in target table set when step is done</div>
                    </div>
                    <div class="col-md-6">
                        <label for="editStepTrackerCol" class="ds-form-label">Tracker Column</label>
                        <input type="text" name="tracker_column" id="editStepTrackerCol" class="form-control ds-control" placeholder="e.g. step1_done"
                               {{ config('fc.form_step_tracker_enabled') ? '' : 'disabled' }}>
                        <div class="ds-form-help">
                            @if(config('fc.form_step_tracker_enabled'))
                                Column in consolidation table for completion
                            @else
                                <i class="bi bi-lock-fill me-1"></i>Locked — a name that does not exist yet is created with ALTER TABLE on the tracking table.
                            @endif
                        </div>
                    </div>
                    <div class="col-md-6">
                        <label for="editStepApplicability" class="ds-form-label">Applies To</label>
                        <select name="applicability_rule" id="editStepApplicability" class="form-select ds-control" {{ config('fc.form_step_applicability_enabled') ? '' : 'disabled' }}>
                            <option value="">Every trainee</option>
                            <option value="ph_value_present">Only trainees with a PH value on the roster</option>
                        </select>
                        <div class="ds-form-help">
                            A step that does not apply is shown disabled, is skipped in the flow, and is left out of that trainee's progress count
                            @unless(config('fc.form_step_applicability_enabled'))
                                <span class="d-block mt-1"><i class="bi bi-lock-fill me-1"></i>Locked.</span>
                            @endunless
                        </div>
                    </div>
                    <div class="col-12">
                        <label for="editStepDescription" class="ds-form-label">Description</label>
                        <textarea name="description" id="editStepDescription" class="form-control ds-control" rows="2"></textarea>
                    </div>
                    <div class="col-md-6">
                        <div class="form-check form-switch mt-1">
                            <input class="form-check-input" type="checkbox" name="is_active" value="1" id="editStepActive"
                                   {{ config('fc.form_step_activate_enabled') ? '' : 'disabled' }}>
                            <label class="form-check-label small fw-semibold" for="editStepActive">Step active</label>
                        </div>
                        @unless(config('fc.form_step_activate_enabled'))
                            <div class="ds-form-help"><i class="bi bi-lock-fill me-1"></i>Locked — hiding a step changes every trainee's progress.</div>
                        @endunless
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn ds-btn-cancel" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn ds-btn-submit">Save step</button>
            </div>
        </form>
    </div>
</div>
@endsection

@push('styles')
<style>
    /* Match text inputs, selects, and icon trigger to one control height */
    .fc-form-settings .fc-form-settings__field {
        min-height: calc(1.5em + 0.75rem + 2px);
    }
    .fc-form-settings .fc-form-icon-picker [data-fc-icon-toggle].btn.fc-form-settings__field {
        padding-top: 0.375rem;
        padding-bottom: 0.375rem;
    }
    .fc-form-settings .fc-form-settings__actions-cell {
        padding-left: 0.75rem;
        padding-right: 0.75rem;
    }
</style>
@endpush

@push('scripts')
<script>
// Auto-generate slug from step name
document.querySelector('#addStepModal [name="step_name"]').addEventListener('input', function() {
    const slugInput = this.closest('.modal-body').querySelector('[name="step_slug"]');
    if (!slugInput.dataset.manual) {
        slugInput.value = this.value.toLowerCase()
            .replace(/[^a-z0-9\s\-_]/g, '')
            .replace(/\s+/g, '-')
            .replace(/-+/g, '-')
            .trim();
    }
});

(function () {
    const editModal = document.getElementById('editStepModal');
    if (!editModal) return;
    const editForm = document.getElementById('editStepForm');
    const stepsList = document.getElementById('stepsList');
    let stepEditTriggerBtn = null;

    function parseStepPayloadFromB64(b64) {
        if (!b64) return null;
        try {
            const bin = atob(b64.trim());
            const bytes = new Uint8Array(bin.length);
            for (let i = 0; i < bin.length; i++) {
                bytes[i] = bin.charCodeAt(i);
            }
            const text = new TextDecoder('utf-8').decode(bytes);
            return JSON.parse(text);
        } catch (e) {
            return null;
        }
    }

    if (stepsList) {
        stepsList.addEventListener('click', function (e) {
            const b = e.target.closest('button[data-step-b64]');
            if (b) stepEditTriggerBtn = b;
        }, true);
    }

    editModal.addEventListener('show.bs.modal', function (event) {
        const rel = event.relatedTarget;
        const btn = (rel && rel.getAttribute && rel.getAttribute('data-step-b64')) ? rel : stepEditTriggerBtn;
        stepEditTriggerBtn = null;
        const b64 = btn && btn.getAttribute('data-step-b64');
        if (!b64) return;
        const d = parseStepPayloadFromB64(b64);
        if (!d) return;
        editForm.action = d.u;
        document.getElementById('editStepNumberLabel').textContent = d.step_number;
        document.getElementById('editStepName').value = d.step_name || '';
        document.getElementById('editStepSlug').value = d.step_slug || '';
        const tbl = document.getElementById('editStepTargetTable');
        if (tbl) {
            Array.from(tbl.querySelectorAll('option')).forEach(function (o) {
                if (o.textContent.indexOf('(not in list)') !== -1) {
                    o.remove();
                }
            });
            tbl.value = d.target_table || '';
            if (d.target_table && !Array.from(tbl.options).some(function (o) { return o.value === d.target_table; })) {
                const opt = document.createElement('option');
                opt.value = d.target_table;
                opt.textContent = d.target_table + ' (not in list)';
                opt.selected = true;
                tbl.appendChild(opt);
            }
        }
        document.getElementById('editStepCompletionCol').value = d.completion_column || '';
        document.getElementById('editStepTrackerCol').value = d.tracker_column || '';
        document.getElementById('editStepApplicability').value = d.applicability_rule || '';
        document.getElementById('editStepDescription').value = d.description || '';
        document.getElementById('editStepActive').checked = !!d.is_active;

        const icon = d.icon || 'bi-file-text';
        const wrap = editModal.querySelector('[data-fc-icon-picker]');
        if (wrap) {
            const esc = (typeof CSS !== 'undefined' && CSS.escape) ? CSS.escape(icon) : icon.replace(/\\/g, '\\\\').replace(/"/g, '\\"');
            const optBtn = wrap.querySelector('[data-fc-icon-option][data-value="' + esc + '"]');
            if (optBtn) {
                optBtn.click();
            } else {
                const input = wrap.querySelector('[data-fc-icon-input]');
                const iconEl = wrap.querySelector('[data-fc-icon-toggle-icon]');
                const labelEl = wrap.querySelector('[data-fc-icon-current-label]');
                if (input) input.value = icon;
                if (iconEl) iconEl.className = 'bi ' + icon + ' fs-5 text-primary flex-shrink-0';
                if (labelEl) labelEl.textContent = 'Saved: ' + icon;
            }
        }
    });
})();

function copyTextToClipboard(text) {
    if (!text) {
        return Promise.reject(new Error('Nothing to copy'));
    }
    if (navigator.clipboard && window.isSecureContext) {
        return navigator.clipboard.writeText(text);
    }
    return new Promise(function (resolve, reject) {
        var ta = document.createElement('textarea');
        ta.value = text;
        ta.setAttribute('readonly', '');
        ta.style.position = 'fixed';
        ta.style.left = '-9999px';
        ta.style.top = '0';
        document.body.appendChild(ta);
        ta.focus();
        ta.select();
        ta.setSelectionRange(0, text.length);
        try {
            var ok = document.execCommand('copy');
            document.body.removeChild(ta);
            if (ok) {
                resolve();
            } else {
                reject(new Error('Copy failed'));
            }
        } catch (err) {
            document.body.removeChild(ta);
            reject(err);
        }
    });
}

function copyInputToClipboard(inputId, btn) {
    var el = document.getElementById(inputId);
    if (!el) {
        return;
    }
    var defaultHtml = '<i class="bi bi-clipboard"></i> Copy';
    copyTextToClipboard(el.value || '').then(function () {
        btn.innerHTML = '<i class="bi bi-check"></i> Copied';
        setTimeout(function () {
            btn.innerHTML = defaultHtml;
        }, 2000);
    }).catch(function () {
        btn.innerHTML = '<i class="bi bi-x"></i> Failed';
        setTimeout(function () {
            btn.innerHTML = defaultHtml;
        }, 2000);
        window.alert('Could not copy automatically. Select the URL in the box and press Ctrl+C (or Cmd+C).');
    });
}

function moveStep(stepId, direction) {
    const rows = [...document.querySelectorAll('#stepsList tr')];
    const ids = rows.map(r => parseInt(r.dataset.id));
    const idx = ids.indexOf(stepId);
    if (direction === 'up' && idx > 0) { [ids[idx-1], ids[idx]] = [ids[idx], ids[idx-1]]; }
    else if (direction === 'down' && idx < ids.length - 1) { [ids[idx], ids[idx+1]] = [ids[idx+1], ids[idx]]; }
    else return;

    fetch('{{ route("fc-reg.admin.forms.step.reorder") }}', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': '{{ csrf_token() }}' },
        body: JSON.stringify({ order: ids })
    }).then(() => location.reload());
}
</script>
@endpush
