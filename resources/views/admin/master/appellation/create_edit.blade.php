@extends('admin.layouts.master')

@section('title', isset($appellation) ? 'Edit Appellation' : 'Add Appellation')

@push('styles')
<link rel="stylesheet" href="{{ asset('css/master-admin.css') }}?v={{ @filemtime(public_path('css/master-admin.css')) ?: time() }}">
@endpush

@section('setup_content')
<div class="container-fluid mst-page">

    <x-breadcrum title="{{ isset($appellation) ? 'Edit Appellation' : 'Add Appellation' }}" />
    <x-session_message />

    <form method="POST" action="{{ route('master.appellation.store') }}" id="appellationForm">
        @csrf

        @if(isset($appellation))
            <input type="hidden" name="id" value="{{ encrypt($appellation->pk) }}">
        @endif

        <div class="card mst-form-card">
            <div class="card-body">
                <h2 class="mst-form-section-title h6">Appellation Details</h2>

                <div class="row g-3">
                    <div class="col-md-6">
                        <label for="appettation_name" class="mst-form-label d-block">
                            Appellation Name <span class="mst-req" aria-hidden="true">*</span>
                        </label>
                        <input type="text" name="appettation_name" id="appettation_name"
                               class="form-control mst-control @error('appettation_name') is-invalid @enderror"
                               value="{{ old('appettation_name', $appellation->appettation_name ?? '') }}"
                               placeholder="Enter appellation name" maxlength="50" required aria-required="true"
                               @error('appettation_name') aria-describedby="appettation_name_error" @enderror>
                        @error('appettation_name')
                            <div id="appettation_name_error" class="mst-field-error" role="alert">{{ $message }}</div>
                        @enderror
                    </div>

                    <div class="col-md-6">
                        <label for="active_inactive" class="mst-form-label d-block">
                            Status <span class="mst-req" aria-hidden="true">*</span>
                        </label>
                        <select name="active_inactive" id="active_inactive"
                                class="form-select mst-control @error('active_inactive') is-invalid @enderror"
                                required aria-required="true"
                                @error('active_inactive') aria-describedby="active_inactive_error" @enderror>
                            <option value="">Select</option>
                            <option value="1" @selected(old('active_inactive', $appellation->active_inactive ?? '') == '1')>Active</option>
                            <option value="2" @selected(old('active_inactive', $appellation->active_inactive ?? '') == '2')>Inactive</option>
                        </select>
                        @error('active_inactive')
                            <div id="active_inactive_error" class="mst-field-error" role="alert">{{ $message }}</div>
                        @enderror
                    </div>
                </div>

                <div class="mst-form-footer">
                    <a href="{{ route('master.appellation.index') }}" class="btn mst-btn-cancel px-4">Cancel</a>
                    <button type="submit" class="btn mst-btn-submit px-4">
                        {{ isset($appellation) ? 'Update' : 'Add' }}
                    </button>
                </div>
            </div>
        </div>
    </form>
</div>
@endsection

@push('scripts')
<script>
    document.getElementById('appettation_name').addEventListener('keypress', function (e) {
        var char = String.fromCharCode(e.which);
        if (!/^[a-zA-Z\s\.]$/.test(char)) {
            e.preventDefault();
        }
    });

    document.getElementById('appettation_name').addEventListener('paste', function (e) {
        var pasted = (e.clipboardData || window.clipboardData).getData('text');
        if (!/^[a-zA-Z\s\.]+$/.test(pasted)) {
            e.preventDefault();
        }
    });
</script>
@endpush
