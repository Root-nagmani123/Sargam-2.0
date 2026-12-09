@extends('admin.layouts.master')

@section('title', 'Exemption Master')

@section('setup_content')
<div class="container-fluid">
    <x-breadcrum title="Exemption Master">
        <a href="{{ route('admin.fc_exemption.create') }}" class="btn btn-primary d-inline-flex align-items-center gap-2 px-4 rounded-1 fw-semibold">
            <i class="bi bi-plus-lg" aria-hidden="true"></i>
            <span>Add Exemption</span>
        </a>
    </x-breadcrum>

    <div class="card border-0 shadow-sm rounded-2">
        <div class="card-body">
            <div class="programme-dt-panel">
                <div class="table-responsive">
                    <table id="zero_config" class="table table-hover align-middle mb-0 w-100 programme-dt-table">
                        <thead>
                            <tr>
                                <th scope="col" style="width:70px;">S. No.</th>
                                <th scope="col">Exemption Name</th>
                                <th scope="col">Short Name</th>
                                <th scope="col">Created Date</th>
                                <th scope="col">Created By</th>
                                <th scope="col">Modified By</th>
                                <th scope="col" style="width:220px;">Action</th>
                                <th scope="col" style="width:120px;">Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($exemptions as $index => $exemption)
                                @php $isVisible = $exemption->visible == 1; @endphp
                                <tr>
                                    <td>{{ $index + 1 }}</td>
                                    <td>{{ $exemption->Exemption_name }}</td>
                                    <td>{{ $exemption->Exemption_short_name }}</td>
                                    <td>{{ $exemption->Created_date }}</td>
                                    <td>{{ $exemption->createdByUser->name ?? 'N/A' }}</td>
                                    <td>{{ $exemption->modifiedByUser->name ?? 'N/A' }}</td>
                                    <td>
                                        <div class="ds-act-group" role="group" aria-label="Row actions">
                                            <a href="{{ route('admin.fc_exemption.edit', $exemption->pk) }}" class="ds-act ds-act--edit">
                                                <span class="ds-act__icon"><i class="bi bi-pencil" aria-hidden="true"></i></span>
                                                <span class="ds-act__label">Edit</span>
                                            </a>
                                            <label class="ds-act ds-act--toggle">
                                                <span class="ds-act__icon">
                                                    <input class="form-check-input status-toggle" type="checkbox" role="switch" data-reload-page
                                                        data-table="fc_exemption_master" data-column="visible"
                                                        data-id="{{ $exemption->pk }}" @checked($isVisible)>
                                                </span>
                                                <span class="ds-act__label">{{ $isVisible ? 'Deactivate' : 'Activate' }}</span>
                                            </label>
                                            <form class="ds-act-form" action="{{ route('admin.fc_exemption.destroy', $exemption->pk) }}" method="POST"
                                                onsubmit="return confirm('Are you sure you want to delete this exemption?');">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="ds-act ds-act--del">
                                                    <span class="ds-act__icon"><i class="bi bi-trash" aria-hidden="true"></i></span>
                                                    <span class="ds-act__label">Delete</span>
                                                </button>
                                            </form>
                                        </div>
                                    </td>
                                    <td><span class="ds-status {{ $isVisible ? 'ds-status--success' : 'ds-status--danger' }}">{{ $isVisible ? 'Active' : 'Inactive' }}</span></td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="8">
                                        <div class="ds-empty-state">
                                            <i class="bi bi-inbox" aria-hidden="true"></i>
                                            <p class="mb-0">No exemptions found.</p>
                                        </div>
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

            @if ($exemptions->count())
                <div class="programme-dt-footer d-flex flex-wrap align-items-center justify-content-end gap-3 mt-3">
                    <div class="ds-footer-count">Showing {{ number_format($exemptions->count()) }} items</div>
                </div>
            @endif
        </div>
    </div>
</div>

@endsection
