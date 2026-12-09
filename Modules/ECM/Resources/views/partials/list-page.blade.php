{{--
    Body of a "name + status" master list page: header with Add button,
    DataTable, and the Add / Edit popup.
    Expects: $dataTable, $title, $entity, $nameField, $nameLabel, $storeUrl, $tableId, $statuses
    Optional: $groupTypes (adds the Group Type field to the popup, see partials.form-modal)
--}}
<div class="container-fluid">
    <x-breadcrum :title="$title" :showBack="false">
        <button type="button" id="ecmAddBtn"
                class="btn btn-primary d-inline-flex align-items-center gap-2 px-4 rounded-1 fw-semibold shadow-sm">
            <i class="material-icons material-symbols-rounded" style="font-size:18px;" aria-hidden="true">add</i>
            <span>Add {{ $entity }}</span>
        </button>
    </x-breadcrum>

    <x-session_message />
    <div id="ecmAlert" role="status"></div>

    <div class="card overflow-hidden rounded-3">
        <div class="card-body p-3 p-md-4">
            <div class="d-flex justify-content-end mb-4 programme-dt-toolbar">
                <div class="programme-dt-search" data-dt-search-for="{{ $tableId }}"></div>
            </div>

            <div class="programme-dt-panel">
                <div class="table-responsive">
                    {!! $dataTable->table(['class' => 'table table-hover align-middle mb-0 w-100 programme-dt-table']) !!}
                </div>
                <div class="programme-dt-footer d-flex flex-wrap align-items-center justify-content-between gap-3"
                     data-dt-footer-for="{{ $tableId }}"></div>
            </div>
        </div>
    </div>
</div>

@include('ecm::partials.form-modal')

@push('scripts')
{!! $dataTable->scripts() !!}
@endpush
