@extends('admin.layouts.master')
@section('title', 'Card Sub Type Master - Security')
@section('setup_content')
<div class="container-fluid">
    <x-breadcrum title="ID Card - Sub Types">
        <a href="{{ route('admin.security.idcard_sub_type.create') }}" class="btn btn-primary d-inline-flex align-items-center gap-2 px-4 rounded-1 fw-semibold" id="openCreateSubType">
            <i class="bi bi-plus-lg" aria-hidden="true"></i>
            <span>Add Sub Type</span>
        </a>
    </x-breadcrum>

    @if(session('success'))
        <div class="alert alert-success alert-dismissible fade show" role="alert">
            {{ session('success') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    @endif
    @if(session('error'))
        <div class="alert alert-danger alert-dismissible fade show" role="alert">
            {{ session('error') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    @endif

    <div class="card border-0 shadow-sm rounded-2">
        <div class="card-body">
            <div class="programme-dt-panel">
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0 w-100 programme-dt-table" id="subTypeTable">
                        <thead>
                            <tr>
                                <th scope="col" style="width:70px;">S. No.</th>
                                <th scope="col">Card Type</th>
                                <th scope="col">Employee Category</th>
                                <th scope="col">Sub Type</th>
                                <th scope="col" style="width:120px;">Status</th>
                                <th scope="col" style="width:220px;">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($subTypes as $index => $st)
                                @php $subIsActive = (int) ($st->active_inactive ?? 1) === 1; @endphp
                                <tr>
                                    <td>{{ $subTypes->firstItem() + $index }}</td>
                                    <td>{{ $st->sec_card_name }}</td>
                                    <td>
                                        @if($st->card_name === 'p')
                                            <span class="ds-status ds-status--info">Permanent</span>
                                        @elseif($st->card_name === 'c')
                                            <span class="ds-status ds-status--warning">Contractual</span>
                                        @else
                                            <span class="ds-status">{{ $st->card_name }}</span>
                                        @endif
                                    </td>
                                    <td>{{ $st->config_name }}</td>
                                    <td><span class="ds-status {{ $subIsActive ? 'ds-status--success' : 'ds-status--danger' }}">{{ $subIsActive ? 'Active' : 'Inactive' }}</span></td>
                                    <td>
                                        <div class="ds-act-group" role="group" aria-label="Row actions">
                                            <a href="{{ route('admin.security.idcard_sub_type.edit', encrypt($st->pk)) }}" class="ds-act ds-act--edit openEditSubType">
                                                <span class="ds-act__icon"><i class="bi bi-pencil" aria-hidden="true"></i></span>
                                                <span class="ds-act__label">Edit</span>
                                            </a>
                                            <label class="ds-act ds-act--toggle">
                                                <span class="ds-act__icon">
                                                    <input class="form-check-input status-toggle" type="checkbox" role="switch" data-reload-page
                                                           data-table="sec_id_cardno_config_map"
                                                           data-column="active_inactive"
                                                           data-id="{{ $st->pk }}"
                                                           data-id_column="pk"
                                                           @checked($subIsActive)>
                                                </span>
                                                <span class="ds-act__label">{{ $subIsActive ? 'Deactivate' : 'Activate' }}</span>
                                            </label>
                                            @if($subIsActive)
                                                <button type="button" class="ds-act ds-act--del" disabled aria-disabled="true"
                                                        title="Cannot delete while active. Set status to inactive first.">
                                                    <span class="ds-act__icon"><i class="bi bi-trash" aria-hidden="true"></i></span>
                                                    <span class="ds-act__label">Delete</span>
                                                </button>
                                            @else
                                                <form class="ds-act-form" action="{{ route('admin.security.idcard_sub_type.delete', encrypt($st->pk)) }}" method="POST" onsubmit="return confirm('Delete this Sub Type mapping?');">
                                                    @csrf
                                                    @method('DELETE')
                                                    <button type="submit" class="ds-act ds-act--del">
                                                        <span class="ds-act__icon"><i class="bi bi-trash" aria-hidden="true"></i></span>
                                                        <span class="ds-act__label">Delete</span>
                                                    </button>
                                                </form>
                                            @endif
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="6">
                                        <div class="ds-empty-state">
                                            <i class="bi bi-inbox" aria-hidden="true"></i>
                                            <p class="mb-0">No Sub Types found.</p>
                                        </div>
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="programme-dt-footer d-flex flex-wrap align-items-center justify-content-between gap-3 mt-3">
                <div class="programme-dt-pagination">{{ $subTypes->links('vendor.pagination.custom') }}</div>
                @if($subTypes->total())
                    <div class="ds-footer-count ms-lg-auto">Showing {{ $subTypes->firstItem() }}–{{ $subTypes->lastItem() }} of {{ number_format($subTypes->total()) }} items</div>
                @endif
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="subTypeModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content ds-modal border-0 shadow" id="subTypeModalContent">
            <!-- Loaded via AJAX -->
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
$(document).ready(function () {
    $('#openCreateSubType').on('click', function (e) {
        e.preventDefault();
        $.get($(this).attr('href'), function (data) {
            $('#subTypeModalContent').html(data);
            $('#subTypeModal').modal('show');
        });
    });

    // Edit: open modal via AJAX (controller returns _form only for AJAX)
    $(document).on('click', '.openEditSubType', function (e) {
        e.preventDefault();
        $.get($(this).attr('href'), function (data) {
            $('#subTypeModalContent').html(data);
            $('#subTypeModal').modal('show');
        });
    });

    // After status toggle success (global custom.js posts to /admin/toggle-status),
    // reload the page so Active/Inactive UI + delete restrictions match DB.
    $(document).ajaxSuccess(function (event, xhr, settings) {
        if (!settings || !settings.url) return;

        var url = String(settings.url);
        var isToggleRequest = url.includes('toggle-status') || url.includes('toggleStatus');
        if (!isToggleRequest) return;

        var tableName = null;
        var data = settings.data;

        if (typeof data === 'string') {
            var m = data.match(/[&?]table=([^&]+)/);
            if (m && m[1]) tableName = decodeURIComponent(m[1]);
        } else if (data && typeof data === 'object') {
            tableName = data.table ?? null;
        }

        if (window.location.pathname.includes('idcard-sub-type') || tableName === 'sec_id_cardno_config_map') {
            window.location.reload();
        }
    });
});
</script>
@endpush

