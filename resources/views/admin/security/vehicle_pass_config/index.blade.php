@extends('admin.layouts.master')
@section('title', 'Vehicle Pass Configuration - Security Management')
@section('setup_content')
<div class="container-fluid">
    <x-breadcrum title="Vehicle Pass Configuration">
        <a href="{{ route('admin.security.vehicle_pass_config.create') }}" class="btn btn-primary d-inline-flex align-items-center gap-2 px-4 rounded-1 fw-semibold">
            <i class="bi bi-plus-lg" aria-hidden="true"></i>
            <span>Add Configuration</span>
        </a>
    </x-breadcrum>

    <div class="alert alert-info d-flex align-items-center gap-2">
        <i class="bi bi-info-circle" aria-hidden="true"></i>
        <span>This page displays all vehicle pass configurations and allows you to manage them.</span>
    </div>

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
                    <table class="table table-hover align-middle mb-0 w-100 programme-dt-table" id="vehiclePassConfigTable">
                        <thead>
                            <tr>
                                <th scope="col" style="width:70px;">S. No.</th>
                                <th scope="col">Vehicle Type</th>
                                <th scope="col" style="width:120px;">Charges (₹)</th>
                                <th scope="col" style="width:140px;">Start Counter</th>
                                <th scope="col" style="width:180px;">Preview</th>
                                <th scope="col" style="width:120px;">Status</th>
                                <th scope="col" style="width:220px;">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($configs as $index => $config)
                                @php $isActive = $config->active_inactive == 1; @endphp
                                <tr data-pk="{{ $config->pk }}">
                                    <td>{{ $configs->firstItem() + $index }}</td>
                                    <td>
                                        @if($config->vehicleType)
                                            {{ $config->vehicleType->vehicle_type }}
                                        @else
                                            <span class="text-muted">--</span>
                                        @endif
                                    </td>
                                    <td>{{ number_format($config->charges, 2) }}</td>
                                    <td>{{ $config->start_counter }}</td>
                                    <td>
                                        <span class="ds-status ds-status--info">
                                            VP{{ now()->format('Ymd') }}{{ str_pad($config->start_counter, 4, '0', STR_PAD_LEFT) }}
                                        </span>
                                    </td>
                                    <td><span class="ds-status {{ $isActive ? 'ds-status--success' : 'ds-status--danger' }}">{{ $isActive ? 'Active' : 'Inactive' }}</span></td>
                                    <td>
                                        <div class="ds-act-group" role="group" aria-label="Row actions">
                                            <a href="{{ route('admin.security.vehicle_pass_config.edit', encrypt($config->pk)) }}" class="ds-act ds-act--edit">
                                                <span class="ds-act__icon"><i class="bi bi-pencil" aria-hidden="true"></i></span>
                                                <span class="ds-act__label">Edit</span>
                                            </a>
                                            <label class="ds-act ds-act--toggle">
                                                <span class="ds-act__icon">
                                                    <input class="form-check-input plain-status-toggle vehicle-pass-config-status-toggle" type="checkbox" role="switch"
                                                        data-url="{{ route('admin.security.vehicle_pass_config.toggle.status', encrypt($config->pk)) }}"
                                                        @checked($isActive)>
                                                </span>
                                                <span class="ds-act__label">{{ $isActive ? 'Deactivate' : 'Activate' }}</span>
                                            </label>
                                            <form class="ds-act-form" action="{{ route('admin.security.vehicle_pass_config.delete', encrypt($config->pk)) }}" method="POST" onsubmit="return confirm('Delete this configuration?')">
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
                                    <td colspan="7">
                                        <div class="ds-empty-state">
                                            <i class="bi bi-inbox" aria-hidden="true"></i>
                                            <p class="mb-0">No configurations found. Please add one.</p>
                                        </div>
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="programme-dt-footer d-flex flex-wrap align-items-center justify-content-between gap-3 mt-3">
                <div class="programme-dt-pagination">{{ $configs->links('vendor.pagination.custom') }}</div>
                @if($configs->total())
                    <div class="ds-footer-count ms-lg-auto">Showing {{ $configs->firstItem() }}–{{ $configs->lastItem() }} of {{ number_format($configs->total()) }} items</div>
                @endif
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
$(document).ready(function() {
    // Status toggle
    $('.vehicle-pass-config-status-toggle').on('change', function() {
        const url = $(this).data('url');
        const checkbox = $(this);
        const isChecked = checkbox.is(':checked');

        $.ajax({
            url: url,
            type: 'POST',
            data: {
                _token: '{{ csrf_token() }}',
                status: isChecked ? 1 : 0
            },
            success: function(response) {
                toastr.success(response.message || 'Status updated successfully');
                // Badge and caption are server-drawn; reload so they match the DB.
                setTimeout(function () { window.location.reload(); }, 600);
            },
            error: function(xhr) {
                checkbox.prop('checked', !isChecked);
                toastr.error(xhr.responseJSON?.message || 'Error updating status');
            }
        });
    });
});
</script>
@endpush
