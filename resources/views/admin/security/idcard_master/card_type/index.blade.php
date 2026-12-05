@extends('admin.layouts.master')
@section('title', 'Card Type Master - Security')

@section('setup_content')
<div class="container-fluid">
    <x-breadcrum title="ID Card - Card Types">
        <a href="{{ route('admin.security.idcard_card_type.create') }}" class="btn btn-primary d-inline-flex align-items-center gap-2 px-4 rounded-1 fw-semibold" id="openCreateCardType">
            <i class="bi bi-plus-lg" aria-hidden="true"></i>
            <span>Add Card Type</span>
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
                    <table class="table table-hover align-middle mb-0 w-100 programme-dt-table" id="cardTypeTable">
                        <thead>
                            <tr>
                                <th scope="col" style="width:70px;">S. No.</th>
                                <th scope="col">Card Type Name</th>
                                <th scope="col" style="width:120px;">Status</th>
                                <th scope="col" style="width:220px;">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($cardTypes as $index => $ct)
                                @php
                                    $hasStatus = property_exists($ct, 'active_inactive');
                                    $isActive = $hasStatus ? ((int) $ct->active_inactive === 1) : true;
                                    $canDeleteCardType = ! $hasStatus || ! $isActive;
                                @endphp
                                <tr>
                                    <td>{{ $cardTypes->firstItem() + $index }}</td>
                                    <td>{{ $ct->sec_card_name }}</td>
                                    <td>
                                        @if($hasStatus)
                                            <span class="ds-status {{ $isActive ? 'ds-status--success' : 'ds-status--danger' }}">{{ $isActive ? 'Active' : 'Inactive' }}</span>
                                        @else
                                            <span class="ds-status">N/A</span>
                                        @endif
                                    </td>
                                    <td>
                                        <div class="ds-act-group" role="group" aria-label="Row actions">
                                            <a href="{{ route('admin.security.idcard_card_type.edit', encrypt($ct->pk)) }}" class="ds-act ds-act--edit openEditCardType">
                                                <span class="ds-act__icon"><i class="bi bi-pencil" aria-hidden="true"></i></span>
                                                <span class="ds-act__label">Edit</span>
                                            </a>
                                            @if($hasStatus)
                                                <label class="ds-act ds-act--toggle">
                                                    <span class="ds-act__icon">
                                                        <input class="form-check-input status-toggle" type="checkbox" role="switch" data-reload-page
                                                               data-table="sec_id_cardno_master"
                                                               data-column="active_inactive"
                                                               data-id="{{ $ct->pk }}"
                                                               data-id_column="pk"
                                                               @checked($isActive)>
                                                    </span>
                                                    <span class="ds-act__label">{{ $isActive ? 'Deactivate' : 'Activate' }}</span>
                                                </label>
                                            @endif
                                            @if($canDeleteCardType)
                                                <form class="ds-act-form" action="{{ route('admin.security.idcard_card_type.delete', encrypt($ct->pk)) }}" method="POST" onsubmit="return confirm('Delete this Card Type?');">
                                                    @csrf
                                                    @method('DELETE')
                                                    <button type="submit" class="ds-act ds-act--del">
                                                        <span class="ds-act__icon"><i class="bi bi-trash" aria-hidden="true"></i></span>
                                                        <span class="ds-act__label">Delete</span>
                                                    </button>
                                                </form>
                                            @else
                                                <span class="ds-act ds-act--del is-disabled" title="Set status to Inactive before delete" aria-disabled="true">
                                                    <span class="ds-act__icon"><i class="bi bi-trash" aria-hidden="true"></i></span>
                                                    <span class="ds-act__label">Delete</span>
                                                </span>
                                            @endif
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="4">
                                        <div class="ds-empty-state">
                                            <i class="bi bi-inbox" aria-hidden="true"></i>
                                            <p class="mb-0">No Card Types found.</p>
                                        </div>
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="programme-dt-footer d-flex flex-wrap align-items-center justify-content-between gap-3 mt-3">
                <div class="programme-dt-pagination">{{ $cardTypes->links('vendor.pagination.custom') }}</div>
                @if($cardTypes->total())
                    <div class="ds-footer-count ms-lg-auto">Showing {{ $cardTypes->firstItem() }}–{{ $cardTypes->lastItem() }} of {{ number_format($cardTypes->total()) }} items</div>
                @endif
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="cardTypeModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content ds-modal border-0 shadow" id="cardTypeModalContent">
            <!-- Loaded via AJAX -->
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
(function () {
    // After status toggle (global custom.js → /admin/toggle-status), reload so delete icons match DB.
    $(document).ajaxSuccess(function (event, xhr, settings) {
        if (!window.location.pathname.includes('idcard-card-type')) {
            return;
        }
        var type = (settings.type || '').toUpperCase();
        if (type !== 'POST') {
            return;
        }
        var url = String(settings.url || '');
        var isCardTypeToggleUrl = url.indexOf('idcard-card-type') !== -1 && url.indexOf('toggle-status') !== -1;
        if (!isCardTypeToggleUrl && url.indexOf('toggle-status') === -1 && url.indexOf('toggleStatus') === -1) {
            return;
        }
        var isCardTypeTable = false;
        var data = settings.data;
        if (isCardTypeToggleUrl) {
            isCardTypeTable = true;
        } else if (typeof data === 'string') {
            isCardTypeTable = data.indexOf('sec_id_cardno_master') !== -1;
        } else if (data && typeof data === 'object' && !(data instanceof FormData)) {
            isCardTypeTable = data.table === 'sec_id_cardno_master';
        }
        if (isCardTypeTable) {
            window.location.reload();
        }
    });
})();

$(document).ready(function () {
    $('#openCreateCardType').on('click', function (e) {
        e.preventDefault();
        $.get($(this).attr('href'), function (data) {
            $('#cardTypeModalContent').html(data);
            $('#cardTypeModal').modal('show');
        });
    });

    // Edit: open same modal via AJAX (controller returns _form only for AJAX)
    $(document).on('click', '.openEditCardType', function (e) {
        e.preventDefault();
        $.get($(this).attr('href'), function (data) {
            $('#cardTypeModalContent').html(data);
            $('#cardTypeModal').modal('show');
        });
    });

});
</script>
@endpush

