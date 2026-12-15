@extends('admin.layouts.master')

@section('title', 'Edit Member Profile')

@section('content')
    @php
        // Keys are the real wizard step numbers (same ones /member/edit-step/{n}/{id}
        // serves), not a 1..N display index — self-service always skips step 6
        // (Employee Grade Pay, admin-only). Step 3 (Role Assignment) is only shown to
        // a Super Admin editing their own profile, matching combinedMemberRules()'s
        // requirement of 'userrole' from exactly that same actor (F-001/F-002):
        // an ordinary employee never sees or posts it, a Super Admin still does.
        $profileSteps = [
            1 => ['title' => 'Personal Details', 'description' => 'Identity and profile basics'],
            2 => ['title' => 'Employment', 'description' => 'Work, department, and access data'],
        ];
        // Decided by MemberController::actingUserCanManageRbacRoles() (F-046).
        if ($canManageRoles ?? false) {
            $profileSteps[3] = ['title' => 'Role Assignment', 'description' => 'Roles granted to this account'];
        }
        $profileSteps[4] = ['title' => 'Contact', 'description' => 'Addresses and communication details'];
        $profileSteps[5] = ['title' => 'Additional', 'description' => 'Uploads and supporting information'];
    @endphp

    <style>
        .profile-page {
            --profile-primary: #274989;
            --profile-primary-soft: #edf4ff;
            --profile-border: #e6edf5;
            --profile-text: #334155;
            --profile-muted: #64748b;
        }

        /* Profile header: who this record is, before the step editor. */
        .profile-head { border-radius: var(--ds-radius-2); box-shadow: var(--ds-shadow); }
        .profile-head .card-body { padding: var(--ds-space-4); }
        .profile-head__photo {
            width: 88px;
            height: 88px;
            flex-shrink: 0;
            border-radius: 50%;
            object-fit: cover;
            border: 1px solid var(--ds-line);
            background: var(--ds-surface-2);
        }
        .profile-head__name { margin: 0; font-size: 1.25rem; font-weight: 700; color: var(--ds-ink); }
        .profile-head__role { margin: var(--ds-space-1) 0 0; color: var(--ds-ink-muted); }
        .profile-head__facts {
            display: flex;
            flex-wrap: wrap;
            gap: var(--ds-space-2) var(--ds-space-5);
            margin: var(--ds-space-3) 0 0;
        }
        .profile-head__facts dt { font-size: 0.75rem; font-weight: 600; color: var(--ds-ink-muted); }
        .profile-head__facts dd { margin: 0; font-weight: 600; color: var(--ds-ink); }

        .profile-card,
        .profile-form-card {
            border-radius: var(--ds-radius-2);
            border: 1px solid var(--profile-border);
            box-shadow: 0 1rem 2.5rem rgba(15, 23, 42, 0.07);
            background: #fff;
        }

        .profile-form-header {
            padding: 1.5rem 1.5rem 0;
        }

        .profile-progress-badge {
            min-width: 220px;
            padding: 0.95rem 1rem;
            border: 1px solid var(--profile-border);
            border-radius: 1rem;
            background: linear-gradient(180deg, #fbfdff 0%, #f5f8fc 100%);
        }

        .profile-tabs-wrapper {
            padding: 1.25rem 1.5rem 0;
        }

        .profile-tabs {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(185px, 1fr));
            gap: 0.75rem;
            border-bottom: 0;
        }

        .profile-tabs .nav-link {
            width: 100%;
            display: flex;
            align-items: center;
            gap: 0.9rem;
            border: 1px solid var(--profile-border);
            color: var(--profile-text);
            padding: 1rem;
            border-radius: 1rem;
            background: #fff;
            transition: all 0.2s ease;
            min-height: 84px;
            text-align: left;
            box-shadow: 0 0.35rem 1rem rgba(15, 23, 42, 0.04);
        }

        .profile-tabs .nav-link.active {
            color: var(--profile-primary);
            border-color: rgba(39, 73, 137, 0.24);
            background: var(--profile-primary-soft);
            box-shadow: inset 0 0 0 1px rgba(39, 73, 137, 0.03);
        }

        .profile-tabs .nav-link:hover {
            border-color: rgba(39, 73, 137, 0.32);
            background: #f8fbff;
            transform: translateY(-1px);
        }

        .profile-tabs .nav-link.is-loading {
            opacity: 0.78;
        }

        .profile-tab-step {
            width: 2.4rem;
            height: 2.4rem;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            border-radius: 50%;
            background: #edf2f8;
            color: var(--profile-primary);
            font-size: 0.84rem;
            font-weight: 700;
            flex-shrink: 0;
        }

        .profile-tabs .nav-link.active .profile-tab-step {
            background: var(--profile-primary);
            color: #fff;
        }

        .profile-tab-content {
            display: flex;
            flex-direction: column;
            gap: 0.15rem;
            min-width: 0;
        }

        .profile-tab-title {
            font-weight: 600;
        }

        .profile-tab-subtitle {
            color: var(--profile-muted);
            font-size: 0.78rem;
            line-height: 1.3;
        }

        .profile-tabs .nav-link.active .profile-tab-subtitle {
            color: rgba(39, 73, 137, 0.78);
        }

        .profile-section-wrapper {
            padding: 1.25rem 1.5rem 0;
        }

        .profile-section-header {
            border: 1px solid var(--profile-border);
            border-bottom: 0;
            border-radius: 1.2rem 1.2rem 0 0;
            padding: 1.25rem 1.5rem;
            background: linear-gradient(180deg, #ffffff 0%, #f9fbfe 100%);
        }

        .profile-step-content {
            border: 1px solid var(--profile-border);
            border-radius: 0 0 1.2rem 1.2rem;
            background: #fff;
            overflow: hidden;
        }

        .profile-step-pane {
            min-height: 420px;
            padding: 1.5rem;
            background: linear-gradient(180deg, #fbfcff 0%, #ffffff 160px);
        }

        .profile-step-pane .row {
            --bs-gutter-x: 1.25rem;
        }

        .profile-step-pane > p {
            margin-bottom: 0.5rem;
            color: var(--profile-primary);
            font-size: 0.78rem;
            letter-spacing: 0.08em;
            font-weight: 700;
            text-transform: uppercase;
        }

        .profile-step-pane hr {
            margin-top: 0;
            margin-bottom: 1.25rem;
            border-color: var(--profile-border);
            opacity: 1;
        }

        .profile-step-pane .mb-3 {
            margin-bottom: 1.25rem !important;
        }

        .profile-step-pane .form-label {
            margin-bottom: 0.5rem;
            color: #1f2937;
            font-weight: 600;
        }

        .profile-step-pane .form-control,
        .profile-step-pane .form-select {
            min-height: 48px;
            border-radius: 0.9rem;
            border-color: #d6dfeb;
            box-shadow: none;
            padding: 0.75rem 0.95rem;
        }

        .profile-step-pane textarea.form-control {
            min-height: 110px;
        }

        .profile-step-pane .form-control:focus,
        .profile-step-pane .form-select:focus {
            border-color: rgba(39, 73, 137, 0.55);
            box-shadow: 0 0 0 0.25rem rgba(39, 73, 137, 0.12);
        }

        .profile-step-pane .form-check {
            min-height: 100%;
            padding: 0.9rem 1rem 0.9rem 2.4rem;
            border: 1px solid var(--profile-border);
            border-radius: 1rem;
            background: #fff;
        }

        .profile-step-pane fieldset .form-check {
            min-height: auto;
            border-style: dashed;
            background: #f8fbff;
        }

        .profile-step-pane .form-check-input {
            margin-top: 0.35rem;
        }

        .profile-step-pane .form-check-input:checked {
            background-color: var(--profile-primary);
            border-color: var(--profile-primary);
        }

        .profile-step-pane .form-check-label {
            color: var(--profile-text);
            font-weight: 500;
        }

        .profile-step-pane small.text-muted {
            display: block;
            margin-top: 0.2rem;
            font-size: 0.8rem;
        }

        .profile-step-pane a.btn {
            margin-top: 0.75rem;
            border-radius: 0.8rem;
            padding-inline: 1rem;
        }

        .profile-step-pane .text-danger {
            font-size: 0.82rem;
        }

        .profile-loading-state {
            min-height: 340px;
            border-radius: 1.2rem;
            border: 1px dashed var(--profile-border);
            background: linear-gradient(180deg, #fcfdff 0%, #f7faff 100%);
            display: flex;
            align-items: center;
            justify-content: center;
            flex-direction: column;
            gap: 0.85rem;
            text-align: center;
            color: var(--profile-muted);
        }

        .profile-loading-spinner {
            width: 3rem;
            height: 3rem;
        }

        .profile-action-row {
            border-top: 1px solid var(--profile-border);
            padding: 1.15rem 1.5rem 1.5rem;
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            background: linear-gradient(180deg, rgba(248, 250, 252, 0) 0%, #fbfcfe 100%);
            gap: 1rem;
        }

        @media (max-width: 991.98px) {
            .profile-form-header,
            .profile-tabs-wrapper,
            .profile-section-wrapper,
            .profile-action-row {
                padding-left: 1.25rem;
                padding-right: 1.25rem;
            }

            .profile-step-pane {
                min-height: 320px;
                padding: 1.25rem;
            }
        }

        @media (max-width: 575.98px) {
            .profile-progress-badge {
                min-width: 100%;
            }

            .profile-section-header {
                padding: 1rem 1.1rem;
            }

            .profile-action-row .btn {
                width: 100%;
            }

            .profile-tabs {
                grid-template-columns: 1fr;
            }
        }
    </style>

    <div class="container-fluid profile-page">
        <x-breadcrum
            title="Edit Profile"
            :items="[
                'Home',
                ['label' => 'General', 'url' => route('admin.dashboard')],
                'Edit Profile',
            ]"
        />
        <x-session_message />

        @php
            // The record being edited, not the signed-in user: an administrator
            // editing someone else must see that person's photo and contacts.
            $memberPhoto = $member->profile_picture ? asset('storage/' . $member->profile_picture) : asset('images/dummypic.jpeg');
            $memberName = trim(implode(' ', array_filter([$member->first_name, $member->middle_name, $member->last_name])));
            $memberPost = collect([$member->designation?->designation_name, $member->department?->department_name])->filter()->implode(' · ');
            $memberEmail = $member->officalemail ?: $member->email;
        @endphp
        <section class="card profile-head border-0 mb-4" aria-label="Profile summary">
            <div class="card-body d-flex flex-column flex-sm-row align-items-sm-center gap-3 gap-sm-4">
                {{-- onerror inline: a handler bound later in the page script runs after a
                     missing photo has already failed, so it never swapped the fallback in. --}}
                <img src="{{ $memberPhoto }}" alt="" width="88" height="88" class="profile-head__photo"
                     onerror="this.onerror=null;this.src='{{ asset('images/dummypic.jpeg') }}';">
                <div class="flex-grow-1 min-w-0">
                    <h2 class="profile-head__name">{{ $memberName }}</h2>
                    @if ($memberPost !== '')
                        <p class="profile-head__role">{{ $memberPost }}</p>
                    @endif
                    <dl class="profile-head__facts">
                        <div><dt>Employee ID</dt><dd>{{ $member->emp_id ?: 'Not assigned' }}</dd></div>
                        <div class="min-w-0"><dt>Official email</dt><dd class="text-break">{{ $memberEmail ?: '—' }}</dd></div>
                        <div><dt>Mobile</dt><dd>{{ $member->mobile ?: '—' }}</dd></div>
                    </dl>
                </div>
            </div>
        </section>

        <div class="row g-4">
            <div class="col-12">
                <form id="member-form" enctype="multipart/form-data">
                    @csrf
                    <input type="hidden" name="emp_id" id="emp_id" value="{{ $member->pk }}">

                    <div class="profile-form-card border-0">
                        <div class="profile-form-header">
                            <div class="d-flex flex-column flex-lg-row justify-content-between align-items-lg-center gap-3">
                                <div>
                                    <h3 class="h5 mb-1">Profile details</h3>
                                    <p class="text-muted mb-0">Work through each section, then save. Anything missing is highlighted in its section.</p>
                                </div>
                                <div class="profile-progress-badge">
                                    <div class="small text-uppercase text-muted mb-1">Current Section</div>
                                    <div class="fw-semibold text-dark" id="profile-current-step">Personal Details</div>
                                    <div class="small text-muted" id="profile-current-step-counter">Step 1 of {{ count($profileSteps) }}</div>
                                </div>
                            </div>
                        </div>

                        <div class="profile-tabs-wrapper">
                            <ul class="nav nav-pills profile-tabs" id="profileTab" role="tablist">
                                @foreach ($profileSteps as $stepNumber => $step)
                                    <li class="nav-item" role="presentation">
                                        <button class="nav-link {{ $loop->first ? 'active' : '' }}" id="profile-step-{{ $stepNumber }}-tab" data-bs-toggle="tab" data-bs-target="#profile-step-{{ $stepNumber }}" type="button" role="tab" aria-controls="profile-step-{{ $stepNumber }}" aria-selected="{{ $loop->first ? 'true' : 'false' }}" data-step-label="{{ $step['title'] }}" data-step-number="{{ $stepNumber }}">
                                            {{-- Shown in order; $stepNumber keeps its key so a hidden step (Role Assignment) leaves no gap. --}}
                                            <span class="profile-tab-step">{{ str_pad((string) $loop->iteration, 2, '0', STR_PAD_LEFT) }}</span>
                                            <span class="profile-tab-content">
                                                <span class="profile-tab-title">{{ $step['title'] }}</span>
                                                <span class="profile-tab-subtitle">{{ $step['description'] }}</span>
                                            </span>
                                        </button>
                                    </li>
                                @endforeach
                            </ul>
                        </div>

                        <div class="profile-section-wrapper">
                            <div class="profile-section-header d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3">
                                <div>
                                    <h5 class="mb-1" id="profile-section-title">Personal Details</h5>
                                    <p class="text-muted mb-0">Update the fields in this section and continue when you are ready. Missing data will be highlighted automatically.</p>
                                </div>
                                <span class="badge rounded-1 bg-light text-primary border px-3 py-2" id="profile-section-badge">Step 1 of {{ count($profileSteps) }}</span>
                            </div>

                            <div class="tab-content profile-step-content">
                                @foreach ($profileSteps as $stepNumber => $step)
                                    <div class="tab-pane fade {{ $loop->first ? 'show active' : '' }} profile-step-pane" id="profile-step-{{ $stepNumber }}" role="tabpanel" aria-labelledby="profile-step-{{ $stepNumber }}-tab">
                                        @if ($loop->first)
                                            <div class="profile-loading-state">
                                                <div class="spinner-border text-primary profile-loading-spinner" role="status">
                                                    <span class="visually-hidden">Loading...</span>
                                                </div>
                                                <div class="fw-semibold text-dark">Loading personal details</div>
                                                <div class="small">Please wait while we prepare the first section.</div>
                                            </div>
                                        @endif
                                    </div>
                                @endforeach
                            </div>
                        </div>

                        <div class="profile-action-row">
                            <div class="small text-muted">Changes are validated across all sections before the profile is finally updated.</div>
                            <div class="d-flex flex-wrap gap-2 ms-auto">
                                <a href="{{ route('member.index') }}" class="btn btn-light border px-4">Cancel</a>
                                <button type="button" id="profile-update-btn" class="btn btn-primary px-4">Update Profile</button>
                            </div>
                        </div>
                    </div>
                </form>
            </div>
        </div>
    </div>
@endsection

@section('scripts')
    <script>
        $(document).ready(function () {
            const form = $("#member-form");
            const empId = $('#emp_id').val();
            const stepNumbers = @json(array_keys($profileSteps));
            const totalSteps = stepNumbers.length;
            let employeePK = empId;
            const loadedSteps = {};
            const loadPromises = {};

            $('.profile-avatar-image').on('error', function () {
                const fallbackSrc = $(this).data('fallback-src');
                if (fallbackSrc && this.src !== fallbackSrc) {
                    this.src = fallbackSrc;
                }
            });

            function getPaneByStep(stepNumber) {
                return $(`#profile-step-${stepNumber}`);
            }

            function getStepButton(stepNumber) {
                return $(`#profileTab button[data-bs-target="#profile-step-${stepNumber}"]`);
            }

            function getStepLabel(stepNumber) {
                return getStepButton(stepNumber).data('step-label') || `Section ${stepNumber}`;
            }

            function updateStepMeta(stepNumber) {
                const stepLabel = getStepLabel(stepNumber);
                // Position, not key: step keys skip 3 when Role Assignment is hidden.
                const position = stepNumbers.indexOf(Number(stepNumber)) + 1 || stepNumber;
                $('#profile-current-step').text(stepLabel);
                $('#profile-current-step-counter').text(`Step ${position} of ${totalSteps}`);
                $('#profile-section-title').text(stepLabel);
                $('#profile-section-badge').text(`Step ${position} of ${totalSteps}`);
            }

            function getLoadingMarkup(stepNumber) {
                const stepLabel = getStepLabel(stepNumber);
                return `
                    <div class="profile-loading-state">
                        <div class="spinner-border text-primary profile-loading-spinner" role="status">
                            <span class="visually-hidden">Loading...</span>
                        </div>
                        <div class="fw-semibold text-dark">Loading ${stepLabel}</div>
                        <div class="small">Please wait while we fetch the latest information for this section.</div>
                    </div>
                `;
            }

            function clearErrors(stepElement) {
                stepElement.find("div.text-danger").remove();
                stepElement.find("div.validation-error").remove();
                stepElement.find(".is-invalid").removeClass("is-invalid");
            }

            function showErrors(stepElement, errors) {
                clearErrors(stepElement);
                $.each(errors, function (field, messages) {
                    const input = stepElement.find(`[name="${field}"]`);
                    const message = messages[0];
                    const errorDiv = $('<div class="text-danger mt-1"></div>').text(message);
                    if (input.length) {
                        input.addClass("is-invalid").first().after(errorDiv);
                    } else {
                        stepElement.prepend(errorDiv);
                    }
                });
            }

            function injectEmpIdToPane(stepPane) {
                if (!stepPane.find('input[name="emp_id"]').length) {
                    stepPane.append(`<input type="hidden" name="emp_id" value="${employeePK}">`);
                } else {
                    stepPane.find('input[name="emp_id"]').val(employeePK);
                }
            }

            function loadStepContent(stepNumber) {
                if (loadedSteps[stepNumber]) {
                    return Promise.resolve();
                }

                if (loadPromises[stepNumber]) {
                    return loadPromises[stepNumber];
                }

                const stepPane = getPaneByStep(stepNumber);
                const stepButton = getStepButton(stepNumber);
                stepPane.html(getLoadingMarkup(stepNumber));
                stepButton.addClass('is-loading');

                loadPromises[stepNumber] = $.ajax({
                    url: `/member/edit-step/${stepNumber}/${employeePK}`,
                    method: "GET",
                    success: function (html) {
                        stepPane.html(html);
                        injectEmpIdToPane(stepPane);
                        loadedSteps[stepNumber] = true;
                    },
                    error: function (xhr) {
                        toastr.error(`Failed to load section ${stepNumber} (HTTP ${xhr.status})`);
                        stepPane.html(`<div class="alert alert-danger">Failed to load section ${stepNumber}</div>`);
                    },
                    complete: function () {
                        stepButton.removeClass('is-loading');
                        delete loadPromises[stepNumber];
                    }
                });

                return loadPromises[stepNumber];
            }

            function validateStep(stepNumber) {
                const stepPane = getPaneByStep(stepNumber);
                let stepData = stepPane.find(':input').serialize();
                stepData += `&emp_id=${employeePK}`;

                return $.ajax({
                    url: `/member/update-validate-step/${stepNumber}/${employeePK}`,
                    method: "POST",
                    data: stepData + '&_token={{ csrf_token() }}',
                    success: function (success) {
                        if (success.pk) {
                            employeePK = success.pk;
                            $('#emp_id').val(employeePK);
                        }
                        clearErrors(stepPane);
                    },
                    error: function (xhr) {
                        const status = xhr.status;
                        const errors = xhr.responseJSON?.errors || {};

                        if (status === 422) {
                            showErrors(stepPane, errors);
                        } else {
                            toastr.error(xhr.responseJSON?.message || `Unexpected error (${status}) occurred.`);
                        }
                    }
                });
            }

            async function saveProfile() {
                const updateButton = $('#profile-update-btn');
                updateButton.prop('disabled', true).text('Updating...');

                try {
                    for (const step of stepNumbers) {
                        await loadStepContent(step);
                    }

                    for (const step of stepNumbers) {
                        try {
                            await validateStep(step);
                        } catch (e) {
                            $(`#profileTab button[data-bs-target="#profile-step-${step}"]`).tab('show');
                            updateButton.prop('disabled', false).text('Update Profile');
                            return;
                        }
                    }

                    const formData = new FormData(form[0]);
                    formData.set('emp_id', employeePK);

                    // PR #319 review round 3 (R-001). The response used to be discarded
                    // here as well. For an ordinary employee no warning can fire — the
                    // role sync and the payroll write are both admin-only — but an
                    // administrator editing their OWN profile reaches this same handler,
                    // and their save can be partially refused just like the wizard's.
                    const res = await $.ajax({
                        url: "{{ route('member.update') }}",
                        method: "POST",
                        data: formData,
                        contentType: false,
                        processData: false
                    });

                    const warning = res && res.warning;

                    if (warning) {
                        alert("Profile updated, but not everything was saved:\n\n" + warning);
                    } else {
                        toastr.success("Profile updated successfully!");
                    }

                    window.location.href = "{{ Auth::user()->user_id ? route('member.profile.edit', Auth::user()->user_id) : url('/dashboard') }}";
                } catch (e) {
                    const status = e.status;
                    const errors = e.responseJSON?.errors || {};

                    if (status === 422) {
                        showErrors(getPaneByStep(stepNumbers[stepNumbers.length - 1]), errors);
                    } else {
                        toastr.error(e.responseJSON?.message || `Unexpected error (${status || 'N/A'}) occurred.`);
                    }
                    updateButton.prop('disabled', false).text('Update Profile');
                }
            }

            $('button[data-bs-toggle="tab"]').on('shown.bs.tab', function (e) {
                const target = $(e.target).data('bs-target');
                const stepNumber = Number(String(target).replace('#profile-step-', ''));
                if (stepNumber) {
                    updateStepMeta(stepNumber);
                    loadStepContent(stepNumber);
                }
            });

            $('#profile-update-btn').on('click', function () {
                saveProfile();
            });

            updateStepMeta(1);
            loadStepContent(1);
        });
    </script>
@endsection
