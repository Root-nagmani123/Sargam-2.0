@extends('admin.layouts.master')
@section('title', 'Vehicle Types - Security Management')
@section('setup_content')
<div class="container-fluid">
    <x-breadcrum title="Vehicle Types">
        <a href="{{ route('admin.security.vehicle_type.create') }}" class="btn btn-primary d-inline-flex align-items-center gap-2 px-4 rounded-1 fw-semibold" id="openCreateVehicleType">
            <i class="bi bi-plus-lg" aria-hidden="true"></i>
            <span>Add Vehicle Type</span>
        </a>
    </x-breadcrum>

    @if(session('success'))
        <div class="alert alert-success alert-dismissible fade show" role="alert">
            {{ session('success') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    @endif

    <div class="card border-0 shadow-sm rounded-2">
        <div class="card-body">
            <div class="programme-dt-panel">
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0 w-100 programme-dt-table" id="vehicleTypeTable">
                        <thead>
                            <tr>
                                <th scope="col" style="width:70px;">S. No.</th>
                                <th scope="col">Vehicle Type</th>
                                <th scope="col">Description</th>
                                <th scope="col" style="width:120px;">Status</th>
                                <th scope="col" style="width:220px;">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($vehicleTypes as $index => $vt)
                                @php $isActive = $vt->active_inactive == 1; @endphp
                                <tr data-pk="{{ $vt->pk }}">
                                    <td>{{ $vehicleTypes->firstItem() + $index }}</td>
                                    <td>{{ $vt->vehicle_type }}</td>
                                    <td class="text-wrap">{{ $vt->description ?? '--' }}</td>
                                    <td><span class="ds-status {{ $isActive ? 'ds-status--success' : 'ds-status--danger' }}">{{ $isActive ? 'Active' : 'Inactive' }}</span></td>
                                    <td>
                                        <div class="ds-act-group" role="group" aria-label="Row actions">
                                            <a href="{{ route('admin.security.vehicle_type.edit', encrypt($vt->pk)) }}" class="ds-act ds-act--edit openEditVehicleType">
                                                <span class="ds-act__icon"><i class="bi bi-pencil" aria-hidden="true"></i></span>
                                                <span class="ds-act__label">Edit</span>
                                            </a>
                                            <label class="ds-act ds-act--toggle">
                                                <span class="ds-act__icon">
                                                    <input class="form-check-input plain-status-toggle vehicle-type-status-toggle" type="checkbox" role="switch"
                                                        data-url="{{ route('admin.security.vehicle_type.toggle.status', encrypt($vt->pk)) }}"
                                                        @checked($isActive)>
                                                </span>
                                                <span class="ds-act__label">{{ $isActive ? 'Deactivate' : 'Activate' }}</span>
                                            </label>
                                            <form class="ds-act-form" action="{{ route('admin.security.vehicle_type.delete', encrypt($vt->pk)) }}" method="POST" onsubmit="return confirm('Delete this Vehicle Type?')">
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
                                    <td colspan="5">
                                        <div class="ds-empty-state">
                                            <i class="bi bi-inbox" aria-hidden="true"></i>
                                            <p class="mb-0">No Vehicle Types found.</p>
                                        </div>
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="programme-dt-footer d-flex flex-wrap align-items-center justify-content-between gap-3 mt-3">
                <div class="programme-dt-pagination">{{ $vehicleTypes->links('vendor.pagination.custom') }}</div>
                @if($vehicleTypes->total())
                    <div class="ds-footer-count ms-lg-auto">Showing {{ $vehicleTypes->firstItem() }}–{{ $vehicleTypes->lastItem() }} of {{ number_format($vehicleTypes->total()) }} items</div>
                @endif
            </div>
        </div>
    </div>
</div>

<!-- Modal for Create/Edit -->
<div class="modal fade" id="vehicleTypeModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content ds-modal border-0 shadow" id="vehicleTypeModalContent">
            <!-- Content loaded via AJAX -->
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
$(document).ready(function() {
    // Open create / edit modal (controller returns _form only for AJAX)
    $(document).on('click', '#openCreateVehicleType, .openEditVehicleType', function(e) {
        e.preventDefault();
        $.get($(this).attr('href'), function(data) {
            $('#vehicleTypeModalContent').html(data);
            $('#vehicleTypeModal').modal('show');
        });
    });

    // Status toggle
    $('.vehicle-type-status-toggle').on('change', function() {
        const url = $(this).data('url');
        $.post(url, {
            _token: '{{ csrf_token() }}'
        }).done(function(response) {
            if(response.success) {
                toastr.success('Status updated successfully');
                // Badge and caption are server-drawn; reload so they match the DB.
                setTimeout(function () { window.location.reload(); }, 600);
            }
        });
    });
});
</script>
@endpush
