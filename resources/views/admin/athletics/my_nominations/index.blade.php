@php
    use App\Models\Athletics\AthleticsDrive;
    use App\Http\Controllers\Admin\Athletics\AthleticsController;
@endphp
@extends('admin.layouts.master')

@section('title', 'Nominations')

@include('admin.athletics.partials.assets')

@section('setup_content')
<div class="container-fluid am-page">
    <x-breadcrum title="Nominations" :showBack="false" />

    <x-session_message />

    <div class="d-flex flex-wrap align-items-center gap-3 mb-3">
        <ul class="nav nav-pills gap-2 p-1 rounded-1 programme-status-tabs bg-white mb-0" aria-label="Nominations">
            @foreach (['all' => 'All', 'applied' => 'Applied'] as $key => $label)
                <li class="nav-item">
                    <a href="{{ route('athletics.my-nominations.index', ['tab' => $key]) }}"
                       class="nav-link rounded-1 px-4 py-2 fw-semibold programme-status-pill {{ $tab === $key ? 'active' : '' }}"
                       @if ($tab === $key) aria-current="page" @endif>{{ $label }}</a>
                </li>
            @endforeach
        </ul>
    </div>

    <div class="card overflow-hidden rounded-3">
        <div class="card-body p-3 p-md-4">
            <div class="d-flex flex-column flex-lg-row align-items-lg-center justify-content-end gap-3 mb-4 programme-dt-toolbar">
                @include('admin.athletics.partials.grid_tools', ['table' => 'amMyNomTable'])
            </div>

            <div class="programme-dt-panel">
                <div class="table-responsive">
                    <table id="amMyNomTable" class="table table-hover align-middle mb-0 w-100 programme-dt-table">
                        <thead>
                            <tr>
                                <th scope="col">S. No.</th>
                                <th scope="col">Course</th>
                                <th scope="col">Date</th>
                                <th scope="col">Form Title</th>
                                <th scope="col">Visible To</th>
                                <th scope="col">Athletics Meet</th>
                                <th scope="col">Result Record As</th>
                                <th scope="col">Status</th>
                                <th scope="col">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($drives as $drive)
                                @php
                                    $mineRow = $mine->get($drive->id);
                                    $open = $drive->isOpen();
                                @endphp
                                <tr>
                                    <td>{{ $loop->iteration }}</td>
                                    <td>{{ AthleticsController::courseLabel($drive->course) }}</td>
                                    <td data-order="{{ $drive->start_date->format('Y-m-d') }}">{{ $drive->start_date->format('d/m/Y') }} - {{ $drive->end_date->format('d/m/Y') }}</td>
                                    <td class="am-col-wrap">{{ $drive->form_title }}</td>
                                    <td>{{ AthleticsDrive::VISIBLE_TO[$drive->visible_to] ?? $drive->visible_to }}</td>
                                    <td class="am-col-wrap">{{ $drive->categoryList() ?: '—' }}</td>
                                    <td>{{ AthleticsDrive::RESULT_TYPES[$drive->result_recorded_as] ?? $drive->result_recorded_as }}</td>
                                    <td>
                                        @if ($mineRow)
                                            @include('admin.athletics.partials.status_tag', ['status' => $mineRow->status])
                                        @elseif ($open)
                                            <span class="ux4g-tag-tonal-warning">Not Applied</span>
                                        @else
                                            <span class="ux4g-tag-tonal-neutral">Closed</span>
                                        @endif
                                    </td>
                                    <td>
                                        <a class="am-act" href="{{ route('athletics.my-nominations.show', $drive) }}">
                                            <span class="am-act__icon"><span class="material-icons material-symbols-rounded" aria-hidden="true">{{ $open && ! $mineRow ? 'login' : 'visibility' }}</span></span>
                                            <span class="am-act__label">{!! $open && ! $mineRow ? 'Nominate<br>Yourself' : 'View' !!}</span>
                                        </a>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <div class="programme-dt-footer d-flex flex-wrap align-items-center justify-content-between gap-3 mt-3"
                     data-dt-footer-for="amMyNomTable"></div>
            </div>
        </div>
    </div>
</div>

@include('admin.athletics.partials.colvis_modal', ['table' => 'amMyNomTable'])
@endsection

@push('scripts')
<script>
$(function () {
    AthleticsGrid.init({
        table: '#amMyNomTable',
        key: 'amMyNomGrid:hidden:v1',
        serial: 0,
        noSort: [0, 8],
        colvisGrid: '#amMyNomTableColvisGrid',
        dtOptions: { language: { emptyTable: 'There is no athletics meet open for nominations right now.' } }
    });
});
</script>
@endpush
