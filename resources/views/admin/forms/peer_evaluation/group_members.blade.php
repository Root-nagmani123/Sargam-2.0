@extends('admin.layouts.master')
@section('title', 'Group Members - ' . $group->group_name)

@push('styles')
<link rel="stylesheet"
      href="{{ asset('css/peer-evaluation-admin.css') }}?v={{ @filemtime(public_path('css/peer-evaluation-admin.css')) ?: time() }}">
@endpush

@section('setup_content')
@php
    // The member rows as stored, ordered by name. (The controller's $members
    // joins fc_registration_master and drops anyone imported without a
    // registration row, so this page has always read the table directly.)
    $members = DB::table('peer_group_members')
        ->where('group_id', $group->id)
        ->orderBy('user_name')
        ->get();
@endphp
<div class="container-fluid pe-page">
    <x-breadcrum :title="'Group Members: ' . $group->group_name"
                 :items="[
                     ['label' => 'Home', 'url' => route('admin.dashboard')],
                     ['label' => 'Peer Evaluation', 'url' => null],
                     ['label' => 'Manage Groups', 'url' => route('admin.peer.index')],
                     ['label' => 'Group Members', 'url' => null],
                 ]" />

    @foreach (['success' => ['alert-success', 'bi-check-circle-fill'], 'error' => ['alert-danger', 'bi-exclamation-octagon-fill']] as $key => [$class, $icon])
        @if (session($key))
            <div class="alert {{ $class }} alert-dismissible fade show d-flex gap-2 rounded-1 mb-3" role="alert">
                <i class="bi {{ $icon }}" aria-hidden="true"></i>
                <div class="flex-grow-1">{{ session($key) }}</div>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        @endif
    @endforeach

    <div class="d-flex flex-wrap justify-content-end gap-2 mb-3 pe-secondary-actions">
        <a href="{{ route('admin.peer.index') }}" class="btn pe-export-btn">
            <i class="bi bi-arrow-left" aria-hidden="true"></i><span>Back to Groups</span>
        </a>
        <a href="{{ route('admin.peer.group.import', $group->id) }}" class="btn btn-primary d-inline-flex align-items-center gap-2 rounded-1 fw-semibold">
            <i class="bi bi-upload" aria-hidden="true"></i> Import More Users
        </a>
    </div>

    <div class="card overflow-hidden rounded-3">
        <div class="card-body p-3 p-md-4">
            <div class="d-flex flex-column flex-lg-row align-items-lg-center justify-content-between gap-3 mb-4 programme-dt-toolbar">
                <span class="programme-dt-filters-label">Total Members: {{ $members->count() }}</span>
                <div class="programme-dt-search ms-lg-auto" data-dt-search-for="peMembersTable"></div>
            </div>

            <div class="programme-dt-panel">
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0 w-100 programme-dt-table" id="peMembersTable">
                        <thead>
                            <tr>
                                <th scope="col">S. No.</th>
                                <th scope="col">User Name</th>
                                <th scope="col">User ID</th>
                                <th scope="col">OT Code</th>
                                <th scope="col">Course Name</th>
                                <th scope="col">Event Name</th>
                                <th scope="col">Added On</th>
                                <th scope="col">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($members as $member)
                                <tr>
                                    <td>{{ str_pad($loop->iteration, 2, '0', STR_PAD_LEFT) }}</td>
                                    <td>{{ $member->user_name ?? 'Unknown User' }}</td>
                                    <td>{{ $member->user_id ?: '-' }}</td>
                                    <td>{{ $member->ot_code ?: '-' }}</td>
                                    <td>{{ $member->course_name ?? '-' }}</td>
                                    <td>{{ $member->event_name ?? '-' }}</td>
                                    <td data-order="{{ $member->created_at }}">
                                        {{ $member->created_at ? \Carbon\Carbon::parse($member->created_at)->format('d-m-Y') : '-' }}
                                    </td>
                                    <td>
                                        <div class="pe-act-group">
                                            <button type="button" class="pe-act pe-act--del remove-member"
                                                    data-group-id="{{ $group->id }}"
                                                    data-member-pk="{{ $member->member_pk }}"
                                                    data-user-name="{{ $member->user_name }}">
                                                <span class="pe-act__icon"><i class="bi bi-person-dash" aria-hidden="true"></i></span>
                                                <span class="pe-act__label">Remove</span>
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
            <div class="programme-dt-footer d-flex flex-wrap align-items-center justify-content-between gap-3"
                 data-dt-footer-for="peMembersTable"></div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
$(function () {
    $('#peMembersTable').DataTable({
        // The layout defaults every table to Responsive, which folds trailing
        // columns (actions, reflections) into a hidden child row. .table-responsive scrolls instead.
        responsive: false,
        pageLength: 25,
        lengthMenu: [10, 25, 50, 100],
        order: [],
        columnDefs: [{ targets: [0, 7], orderable: false }],
        language: { emptyTable: 'No members found in this group.' },
    });

    // Delegated: DataTables re-renders rows on paging.
    $(document).on('click', '.remove-member', function () {
        const btn = $(this);

        Swal.fire({
            title: 'Remove Member?',
            // text, not html: the name is data, not markup.
            text: `Remove ${btn.data('user-name')} from this group?`,
            icon: 'warning',
            showCancelButton: true,
            confirmButtonColor: '#dc2626',
            confirmButtonText: 'Yes, Remove',
        }).then(result => {
            if (!result.isConfirmed) return;

            Swal.fire({ title: 'Removing...', allowOutsideClick: false, didOpen: () => Swal.showLoading() });

            $.post('{{ url('admin/peer/group') }}/' + btn.data('group-id') + '/remove-member/' + btn.data('member-pk'), {
                _token: '{{ csrf_token() }}'
            }, function () {
                Swal.fire({ icon: 'success', title: 'Removed', text: 'Member has been removed from the group' })
                    .then(() => location.reload());
            }).fail(function (xhr) {
                Swal.fire('Error', 'Failed to remove member: ' + (xhr.responseJSON?.message || 'Unknown error'), 'error');
            });
        });
    });
});
</script>
@endpush
