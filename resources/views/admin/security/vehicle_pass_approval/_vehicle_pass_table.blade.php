{{-- @include vars: applications (LengthAwarePaginator) --}}
@php $statusTones = ['success' => 'ds-status--success', 'danger' => 'ds-status--danger', 'warning' => 'ds-status--warning', 'primary' => 'ds-status--info', 'info' => 'ds-status--info']; @endphp
<div class="programme-dt-panel">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0 w-100 programme-dt-table vehicle-pass-approval-table">
            <thead>
                <tr>
                    <th scope="col">Employee Name</th>
                    <th scope="col">Vehicle Number</th>
                    <th scope="col">Vehicle Type</th>
                    <th scope="col">Status</th>
                    <th scope="col">Vehicle Pass No</th>
                    <th scope="col">Employee ID</th>
                    <th scope="col">Applied On</th>
                    <th scope="col">Action</th>
                </tr>
            </thead>
            <tbody>
                @forelse($applications as $app)
                    <tr>
                        <td>{{ $app->employee_name ?? '--' }}</td>
                        <td><strong>{{ $app->vehicle_number ?? '--' }}</strong></td>
                        <td>{{ $app->vehicle_type ?? '--' }}</td>
                        <td>
                            <span class="ds-status {{ $statusTones[$app->status_class ?? ''] ?? '' }}">
                                {{ $app->status ?? '--' }}
                            </span>
                        </td>
                        <td>{{ $app->vehicle_pass_no ?? '--' }}</td>
                        <td>{{ $app->employee_id ?? '--' }}</td>
                        <td>{{ $app->created_date ? \Carbon\Carbon::parse($app->created_date)->format('d-m-Y H:i') : '--' }}</td>
                        <td>
                            @php $encryptId = encrypt($app->id); @endphp
                            <div class="ds-act-group" role="group" aria-label="Row actions">
                                <a href="{{ route('admin.security.vehicle_pass_approval.show', $encryptId) }}" class="ds-act ds-act--view" title="View Details">
                                    <span class="ds-act__icon"><i class="bi bi-eye" aria-hidden="true"></i></span>
                                    <span class="ds-act__label">View</span>
                                </a>
                                @if($app->can_approve ?? false)
                                    <button type="button" class="ds-act text-success btn-veh-approve"
                                            data-encrypted-id="{{ $encryptId }}" title="Approve">
                                        <span class="ds-act__icon"><i class="bi bi-check-circle" aria-hidden="true"></i></span>
                                        <span class="ds-act__label">Approve</span>
                                    </button>
                                    <button type="button" class="ds-act ds-act--del btn-veh-reject"
                                            data-encrypted-id="{{ $encryptId }}" title="Reject">
                                        <span class="ds-act__icon"><i class="bi bi-x-circle" aria-hidden="true"></i></span>
                                        <span class="ds-act__label">Reject</span>
                                    </button>
                                @endif
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="8">
                            <div class="ds-empty-state">
                                <i class="bi bi-inbox" aria-hidden="true"></i>
                                <p class="mb-0">No requests in this category.</p>
                            </div>
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
