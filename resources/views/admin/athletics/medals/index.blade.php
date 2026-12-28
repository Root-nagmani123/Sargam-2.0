@extends('admin.layouts.master')

@section('title', 'Medal Master')

@include('admin.athletics.partials.assets')

@section('setup_content')
<div class="container-fluid am-page">
    <x-breadcrum title="Medal Master" :showBack="false">
        <button type="button" class="ux4g-btn-primary ux4g-btn-m d-inline-flex align-items-center gap-2"
                data-am-create data-am-modal="#amMedalModal">
            <span class="material-icons material-symbols-rounded" aria-hidden="true">add</span>
            <span>Create Medal Master</span>
        </button>
    </x-breadcrum>

    <x-session_message />

    <div class="d-flex flex-wrap justify-content-end gap-2 mb-3">
        @include('admin.athletics.partials.export_actions', ['route' => 'admin.athletics.medals.export', 'prefix' => 'amMedal'])
    </div>

    <div class="card overflow-hidden rounded-3">
        <div class="card-body p-3 p-md-4">
            <div class="d-flex flex-column flex-lg-row align-items-lg-center justify-content-end gap-3 mb-4 programme-dt-toolbar">
                @include('admin.athletics.partials.grid_tools', ['table' => 'amMedalTable'])
            </div>

            <div class="programme-dt-panel">
                <div class="table-responsive">
                    <table id="amMedalTable" class="table table-hover align-middle mb-0 w-100 programme-dt-table">
                        <thead>
                            <tr>
                                <th scope="col">S. No.</th>
                                <th scope="col">Medal Name</th>
                                <th scope="col">Marks for Medal</th>
                                <th scope="col">Status</th>
                                <th scope="col">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($medals as $medal)
                                <tr>
                                    <td>{{ $loop->iteration }}</td>
                                    <td>{{ $medal->name }}</td>
                                    <td data-order="{{ (int) $medal->marks }}">{{ (int) $medal->marks }}</td>
                                    <td data-order="{{ (int) $medal->status }}">@include('admin.athletics.partials.status_tag', ['status' => $medal->status])</td>
                                    <td>
                                        @include('admin.athletics.partials.master_actions', [
                                            'modal' => 'amMedalModal',
                                            'updateUrl' => route('admin.athletics.medals.update', $medal),
                                            'values' => $medal->only(['name', 'marks', 'status']),
                                            'table' => 'athletics_medals',
                                            'id' => $medal->id,
                                            'active' => (int) $medal->status === 1,
                                            'name' => $medal->name,
                                            'deleteUrl' => route('admin.athletics.medals.destroy', $medal),
                                            'deleteBlocked' => $inUse->has($medal->id) ? 'Used in a result — deactivate instead' : null,
                                        ])
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <div class="programme-dt-footer d-flex flex-wrap align-items-center justify-content-between gap-3 mt-3"
                     data-dt-footer-for="amMedalTable"></div>
            </div>
        </div>
    </div>
</div>

<div class="modal fade am-modal" id="amMedalModal" tabindex="-1" aria-labelledby="amMedalModalTitle" aria-hidden="true" data-bs-backdrop="static"
     data-store="{{ route('admin.athletics.medals.store') }}"
     data-create-title="Add Medal" data-edit-title="Edit Medal" data-create-submit="Create" data-edit-submit="Update">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content shadow">
            <form method="POST" action="{{ route('admin.athletics.medals.store') }}">
                @csrf
                <input type="hidden" name="_method" value="POST">
                <div class="modal-header">
                    <h5 class="modal-title" id="amMedalModalTitle" data-am-title>Add Medal</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="am-label" for="amMedalName">Medal Name<span class="am-req">*</span></label>
                        <input type="text" class="form-control" id="amMedalName" name="name" maxlength="50" required placeholder="eg. Gold">
                    </div>
                    <div class="mb-3">
                        <label class="am-label" for="amMedalMarks">Marks for Medal<span class="am-req">*</span></label>
                        <input type="number" class="form-control" id="amMedalMarks" name="marks" min="0" max="9999" step="1" required placeholder="eg. 5">
                    </div>
                    <div class="mb-1">
                        <label class="am-label" for="amMedalStatus">Status<span class="am-req">*</span></label>
                        <select class="form-select" id="amMedalStatus" name="status" required data-searchable="true">
                            <option value="1">Active</option>
                            <option value="0">Inactive</option>
                        </select>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="ux4g-btn-outline-danger ux4g-btn-m" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="ux4g-btn-primary ux4g-btn-m" data-am-submit>Create</button>
                </div>
            </form>
        </div>
    </div>
</div>

@include('admin.athletics.partials.colvis_modal', ['table' => 'amMedalTable'])
@endsection

@push('scripts')
<script>
$(function () {
    AthleticsGrid.init({
        table: '#amMedalTable',
        key: 'amMedalGrid:hidden:v1',
        serial: 0,
        noSort: [0, 4],
        exportKeys: ['sno', 'name', 'marks', 'status', ''],
        links: ['amMedalCsv', 'amMedalExcel', 'amMedalPdf', 'amMedalPrint'],
        colvisGrid: '#amMedalTableColvisGrid'
    });
});
</script>
@endpush
