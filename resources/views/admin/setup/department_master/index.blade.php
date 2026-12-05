@extends('admin.layouts.master')
@section('title', 'Department Master')
@section('setup_content')
<div class="container-fluid">
    <x-breadcrum title="Departments">
        <a href="{{ route('admin.setup.department_master.create') }}" class="btn btn-primary d-inline-flex align-items-center gap-2 px-4 rounded-1 fw-semibold" id="openCreateDepartmentMaster">
            <i class="bi bi-plus-lg" aria-hidden="true"></i>
            <span>Add Department Master</span>
        </a>
    </x-breadcrum>

    <div class="card border-0 shadow-sm rounded-2">
        <div class="card-body">
            <div class="programme-dt-panel">
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0 w-100 programme-dt-table" id="departmentMasterTable">
                        <thead>
                            <tr>
                                <th scope="col" style="width:70px;">S. No.</th>
                                <th scope="col">Department Name</th>
                                <th scope="col" style="width:120px;">Status</th>
                                <th scope="col" style="width:220px;">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($departments as $index => $dept)
                                @php $isActive = $dept->active_inactive == 1; @endphp
                                <tr data-pk="{{ $dept->pk }}">
                                    <td>{{ $departments->firstItem() + $index }}</td>
                                    <td>{{ $dept->department_name }}</td>
                                    <td><span class="ds-status {{ $isActive ? 'ds-status--success' : 'ds-status--danger' }}">{{ $isActive ? 'Active' : 'Inactive' }}</span></td>
                                    <td>
                                        <div class="ds-act-group" role="group" aria-label="Row actions">
                                            <a href="{{ route('admin.setup.department_master.edit', encrypt($dept->pk)) }}" class="ds-act ds-act--edit openEditDepartmentMaster">
                                                <span class="ds-act__icon"><i class="bi bi-pencil" aria-hidden="true"></i></span>
                                                <span class="ds-act__label">Edit</span>
                                            </a>
                                            <label class="ds-act ds-act--toggle">
                                                <span class="ds-act__icon">
                                                    <input class="form-check-input status-toggle" type="checkbox" role="switch" data-reload-page
                                                        data-table="department_master" data-column="active_inactive" data-id="{{ $dept->pk }}" @checked($isActive)>
                                                </span>
                                                <span class="ds-act__label">{{ $isActive ? 'Deactivate' : 'Activate' }}</span>
                                            </label>
                                            <form class="ds-act-form" action="{{ route('admin.setup.department_master.delete', encrypt($dept->pk)) }}" method="POST" onsubmit="return confirm('Delete this Department?')">
                                                @csrf
                                                @method('DELETE')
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
                                    <td colspan="4">
                                        <div class="ds-empty-state">
                                            <i class="bi bi-inbox" aria-hidden="true"></i>
                                            <p class="mb-0">No Departments found.</p>
                                        </div>
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="programme-dt-footer d-flex flex-wrap align-items-center justify-content-between gap-3 mt-3">
                <div class="programme-dt-pagination">{{ $departments->links('vendor.pagination.custom') }}</div>
                @if($departments->total())
                    <div class="ds-footer-count ms-lg-auto">Showing {{ $departments->firstItem() }}–{{ $departments->lastItem() }} of {{ number_format($departments->total()) }} items</div>
                @endif
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="departmentMasterModal" tabindex="-1" aria-labelledby="departmentMasterModalTitle" aria-hidden="true" data-bs-backdrop="static">
    <div class="modal-dialog modal-md modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content ds-modal border-0 shadow">
            <div class="modal-header">
                <h5 class="modal-title" id="departmentMasterModalTitle">Department</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="text-center py-4 placeholder-loading d-none">
                    <div class="spinner-border text-primary" role="status"><span class="visually-hidden">Loading...</span></div>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', () => {
    const modalEl = document.getElementById('departmentMasterModal');
    const modalBody = modalEl.querySelector('.modal-body');
    const modalTitle = modalEl.querySelector('.modal-title');

    function loadForm(url, title){
        modalTitle.textContent = title || 'Department';
        modalBody.innerHTML = '<div class="text-center py-4"><div class="spinner-border text-primary" role="status"><span class="visually-hidden">Loading...</span></div></div>';
        fetch(url, { headers: { 'X-Requested-With':'XMLHttpRequest' }})
            .then(r => r.text())
            .then(html => { modalBody.innerHTML = html; })
            .catch(()=>{ modalBody.innerHTML = '<div class="alert alert-danger">Failed to load form.</div>'; });
        bootstrap.Modal.getOrCreateInstance(modalEl).show();
    }

    document.getElementById('openCreateDepartmentMaster')?.addEventListener('click', e => {
        e.preventDefault();
        loadForm(e.currentTarget.getAttribute('href'),'Create Department');
    });

    document.querySelectorAll('.openEditDepartmentMaster').forEach(link => {
        link.addEventListener('click', e => {
            e.preventDefault();
            loadForm(e.currentTarget.getAttribute('href'),'Edit Department');
        });
    });

    modalEl.addEventListener('submit', function(e){
        const form = e.target;
        if(form.tagName !== 'FORM') return;
        e.preventDefault();
        const submitBtn = form.querySelector('button[type="submit"]');
        if(submitBtn) submitBtn.disabled = true;
        fetch(form.action, { method: form.method || 'POST', headers:{'X-Requested-With':'XMLHttpRequest'}, body:new FormData(form) })
            .then(async res => {
                if(res.status === 422){
                    // Laravel answers AJAX validation with JSON: show it under the fields.
                    const body = await res.text();
                    if(!window.SargamForm || !SargamForm.showResponseErrors(form, body)) modalBody.innerHTML = body;
                    return;
                }
                if(!res.ok){ throw new Error('Save failed'); }
                const data = await res.json();
                // Reload so the serials, status badge and pager stay server-drawn.
                if(data && data.success){ bootstrap.Modal.getInstance(modalEl)?.hide(); window.location.reload(); }
            })
            .catch(()=>{ modalBody.insertAdjacentHTML('afterbegin','<div class="alert alert-danger">Error saving.</div>'); })
            .finally(()=>{ if(submitBtn) submitBtn.disabled = false; });
    });
});
</script>
@endpush
