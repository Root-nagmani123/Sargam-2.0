{{-- @include vars: groups (LengthAwarePaginator), familyMembersQueryString --}}
@php $phaseTones = ['success' => 'ds-status--success', 'danger' => 'ds-status--danger', 'warning' => 'ds-status--warning', 'primary' => 'ds-status--info', 'info' => 'ds-status--info']; @endphp
<div class="programme-dt-panel">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0 w-100 programme-dt-table">
            <thead>
                <tr>
                    <th scope="col">Submitted By</th>
                    <th scope="col">Employee Type</th>
                    <th scope="col">Employee ID</th>
                    <th scope="col">Member Count</th>
                    <th scope="col">Status</th>
                    <th scope="col">Applied On</th>
                    <th scope="col">Action</th>
                </tr>
            </thead>
            <tbody>
                @forelse($groups as $group)
                    <tr>
                        <td><strong>{{ $group->submitted_by ?? '--' }}</strong></td>
                        <td>
                            @if(isset($group->employee_type) && $group->employee_type === 'Contractual Employee')
                                <span class="ds-status ds-status--warning">Contractual</span>
                            @else
                                <span class="ds-status ds-status--info">Permanent</span>
                            @endif
                        </td>
                        <td><code>{{ $group->emp_id_apply ?? '--' }}</code></td>
                        <td>{{ $group->member_count }}</td>
                        <td>
                            <span class="ds-status {{ $phaseTones[$group->phase_class ?? ''] ?? '' }}"
                                  title="{{ $group->phase_label ?? 'Unknown' }}">
                                {{ $group->phase_label ?? 'Unknown' }}
                            </span>
                            @if(($group->status_int ?? 1) === 2 && isset($group->id_card_physical_print_done) && $group->id_card_physical_print_done)
                                <div class="small text-muted mt-1">Card printed</div>
                            @endif
                        </td>
                        <td>{{ $group->created_date ? \Carbon\Carbon::parse($group->created_date)->format('d-m-Y H:i') : '--' }}</td>
                        <td>
                            <div class="ds-act-group" role="group" aria-label="Row actions">
                                <a href="{{ route('admin.family_idcard.members', $group->first_id) }}{{ $familyMembersQueryString }}"
                                   class="ds-act ds-act--view" title="View Members">
                                    <span class="ds-act__icon"><i class="bi bi-eye" aria-hidden="true"></i></span>
                                    <span class="ds-act__label">View</span>
                                </a>
                                @if($group->can_approve ?? false)
                                    <form class="ds-act-form" action="{{ route('admin.security.family_idcard_approval.approve_group', encrypt($group->first_id)) }}" method="POST">
                                        @csrf
                                        <button type="submit" class="ds-act text-success" title="Approve"
                                                onclick="return confirm('Are you sure you want to approve?')">
                                            <span class="ds-act__icon"><i class="bi bi-check-circle" aria-hidden="true"></i></span>
                                            <span class="ds-act__label">Approve</span>
                                        </button>
                                    </form>
                                    <button type="button" class="ds-act ds-act--del" title="Reject"
                                            data-encrypted-id="{{ encrypt($group->first_id) }}"
                                            data-member-count="{{ $group->member_count }}"
                                            onclick="openRejectModal(this)">
                                        <span class="ds-act__icon"><i class="bi bi-x-circle" aria-hidden="true"></i></span>
                                        <span class="ds-act__label">Reject</span>
                                    </button>
                                @endif
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7">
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
