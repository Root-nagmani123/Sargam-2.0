@extends('admin.layouts.master')
@section('title', 'Sample Document Master')

@section('setup_content')
<div class="container-fluid">
    <x-breadcrum title="Sample Document Master">
        <button type="button" class="btn btn-primary d-inline-flex align-items-center gap-2 px-4 rounded-1 fw-semibold" data-bs-toggle="modal" data-bs-target="#addSampleModal">
            <i class="bi bi-plus-lg" aria-hidden="true"></i>
            <span>Add Sample Document</span>
        </button>
    </x-breadcrum>

    <p class="text-muted small mb-3">
        Manage the downloadable <strong>sample / blank form</strong> shown against each joining document in the
        registration form. Uploading or replacing a file here updates it for every form that uses that document —
        candidate uploads are not affected.
    </p>

    @if(session('success'))
        <div class="alert alert-success py-2 small">{{ session('success') }}</div>
    @endif
    @if(session('error'))
        <div class="alert alert-danger py-2 small">{{ session('error') }}</div>
    @endif
    @if($errors->any())
        <div class="alert alert-danger py-2 small">
            <ul class="mb-0 ps-3">
                @foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach
            </ul>
        </div>
    @endif

    <div class="card border-0 shadow-sm rounded-2">
        <div class="card-body">
            <div class="programme-dt-panel">
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0 w-100 programme-dt-table" id="sampleDocumentsTable">
                        <thead>
                            <tr>
                                <th scope="col" style="width:70px;">Order</th>
                                <th scope="col">Document Title</th>
                                <th scope="col">Field Code</th>
                                <th scope="col">Section</th>
                                <th scope="col">Sample</th>
                                <th scope="col">Status</th>
                                <th scope="col">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($samples as $sample)
                                <tr>
                                    <td>{{ $sample->display_order }}</td>
                                    <td class="fw-semibold">{{ $sample->document_title ?: '—' }}</td>
                                    <td><code class="small">{{ $sample->field_name }}</code></td>
                                    <td class="text-muted">{{ $sample->section ?: '—' }}</td>
                                    <td>
                                        @if($sample->sample_file_path)
                                            <a href="{{ asset(ltrim($sample->sample_file_path, '/')) }}" target="_blank"
                                               rel="noopener" class="ds-act ds-act--view">
                                                <span class="ds-act__icon"><i class="bi bi-file-earmark-text" aria-hidden="true"></i></span>
                                                <span class="ds-act__label">View</span>
                                            </a>
                                        @else
                                            <span class="text-muted small">—</span>
                                        @endif
                                    </td>
                                    <td><span class="ds-status {{ $sample->is_active ? 'ds-status--success' : 'ds-status--danger' }}">{{ $sample->is_active ? 'Active' : 'Inactive' }}</span></td>
                                    <td>
                                        <div class="ds-act-group" role="group" aria-label="Row actions">
                                            <button type="button" class="ds-act ds-act--edit"
                                                    data-bs-toggle="modal" data-bs-target="#editSampleModal{{ $sample->id }}">
                                                <span class="ds-act__icon"><i class="bi bi-pencil" aria-hidden="true"></i></span>
                                                <span class="ds-act__label">Edit</span>
                                            </button>
                                            <form action="{{ route('fc-reg.admin.sample-documents.destroy', $sample) }}"
                                                  method="POST" class="ds-act-form"
                                                  onsubmit="return confirm('Remove this sample document?');">
                                                @csrf @method('DELETE')
                                                <button type="submit" class="ds-act ds-act--del">
                                                    <span class="ds-act__icon"><i class="bi bi-trash" aria-hidden="true"></i></span>
                                                    <span class="ds-act__label">Delete</span>
                                                </button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="7">
                                        <div class="ds-empty-state">
                                            <i class="bi bi-inbox" aria-hidden="true"></i>
                                            <p class="mb-0">No sample documents yet.</p>
                                        </div>
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

            @if($samples->count())
                <div class="programme-dt-footer d-flex flex-wrap align-items-center justify-content-end gap-3 mt-3">
                    <div class="ds-footer-count">Showing {{ number_format($samples->count()) }} items</div>
                </div>
            @endif
        </div>
    </div>
</div>

{{-- Edit modals (kept OUTSIDE the table — modals inside <tbody> break rendering) --}}
@foreach($samples as $sample)
    <div class="modal fade" id="editSampleModal{{ $sample->id }}" tabindex="-1">
        <div class="modal-dialog">
            <form class="modal-content ds-modal border-0 shadow"
                  action="{{ route('fc-reg.admin.sample-documents.update', $sample) }}"
                  method="POST" enctype="multipart/form-data">
                @csrf @method('PUT')
                <div class="modal-header">
                    <h6 class="modal-title">Edit — {{ $sample->field_name }}</h6>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-2">
                        <label class="form-label small">Document Field Code <span class="text-danger">*</span></label>
                        <input type="text" name="field_name" class="form-control form-control-sm"
                               value="{{ $sample->field_name }}" required placeholder="e.g. doc_police_verification">
                        <small class="text-muted">Must match a <code>doc_*</code> field on the form for the sample to show to candidates.</small>
                    </div>
                    <div class="mb-2">
                        <label class="form-label small">Document Title</label>
                        <input type="text" name="document_title" class="form-control form-control-sm"
                               value="{{ $sample->document_title }}">
                    </div>
                    <div class="mb-2">
                        <label class="form-label small">Section</label>
                        <input type="text" name="section" class="form-control form-control-sm"
                               value="{{ $sample->section }}"
                               placeholder="e.g. Administration Section Related Documents">
                    </div>
                    <div class="row g-2">
                        <div class="col-6">
                            <label class="form-label small">Display Order</label>
                            <input type="number" name="display_order" class="form-control form-control-sm"
                                   value="{{ $sample->display_order }}">
                        </div>
                        <div class="col-6">
                            <label class="form-label small">Active</label>
                            <select name="is_active" class="form-select form-select-sm">
                                <option value="1" {{ $sample->is_active ? 'selected' : '' }}>Yes</option>
                                <option value="0" {{ ! $sample->is_active ? 'selected' : '' }}>No</option>
                            </select>
                        </div>
                    </div>
                    <div class="mt-2">
                        <label class="form-label small">Replace Sample File (optional)</label>
                        <input type="file" name="sample_file" class="form-control form-control-sm"
                               accept=".pdf,.jpg,.jpeg,.png,.doc,.docx">
                        <small class="text-muted d-block">PDF / JPG / PNG / DOC, max {{ \App\Rules\SafeUploadedDocument::maxLabel(10240) }}.</small>
                        @if($sample->sample_file_path)
                            <small class="text-muted">Current: {{ $sample->sample_original_name ?: basename($sample->sample_file_path) }}</small>
                        @endif
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn ds-btn-cancel" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn ds-btn-submit">Save</button>
                </div>
            </form>
        </div>
    </div>
@endforeach

{{-- Add modal --}}
<div class="modal fade" id="addSampleModal" tabindex="-1">
    <div class="modal-dialog">
        <form class="modal-content ds-modal border-0 shadow" action="{{ route('fc-reg.admin.sample-documents.store') }}"
              method="POST" enctype="multipart/form-data">
            @csrf
            <div class="modal-header">
                <h6 class="modal-title">Add Sample Document</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="mb-2">
                    <label class="form-label small">Document Field Code <span class="text-danger">*</span></label>
                    <input type="text" name="field_name" id="addFieldName" class="form-control form-control-sm"
                           autocomplete="off" required
                           placeholder="e.g. doc_family_details">
                    <small class="text-muted">Type a document code (matches a <code>doc_*</code> field on the form). Each code can have one sample.</small>
                </div>
                <div class="mb-2">
                    <label class="form-label small">Document Title</label>
                    <input type="text" name="document_title" id="addTitle" class="form-control form-control-sm">
                </div>
                <div class="mb-2">
                    <label class="form-label small">Section</label>
                    <input type="text" name="section" id="addSection" class="form-control form-control-sm"
                           placeholder="e.g. Administration Section Related Documents">
                </div>
                <div class="mb-2">
                    <label class="form-label small">Sample File <span class="text-danger">*</span></label>
                    <input type="file" name="sample_file" class="form-control form-control-sm"
                           accept=".pdf,.jpg,.jpeg,.png,.doc,.docx" required>
                    {{-- Limit comes from php.ini (upload_max_filesize/post_max_size), so the
                         label can never promise more than the server will accept. --}}
                    <small class="text-muted">PDF / JPG / PNG / DOC, max {{ \App\Rules\SafeUploadedDocument::maxLabel(10240) }}.</small>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn ds-btn-cancel" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn ds-btn-submit">Add</button>
            </div>
        </form>
    </div>
</div>

@endsection
