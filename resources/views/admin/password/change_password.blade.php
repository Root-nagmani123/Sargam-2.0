@extends('admin.layouts.master')

@section('title', 'Change Password')

@section('setup_content')
<div class="container-fluid">
    <x-breadcrum title="Change Password" />
    <x-session_message />

    <div class="row">
        <div class="col-xl-6 col-lg-8">
            <form method="POST" action="{{ route('admin.password.submit_change_password') }}" class="ds-form-section">
                @csrf
                <h2 class="ds-form-section-title">Change your password</h2>

                <div class="mb-3">
                    <label for="current_password" class="ds-form-label">Current password <span class="ds-req" aria-hidden="true">*</span></label>
                    <input type="password" class="form-control ds-control @error('current_password') is-invalid @enderror"
                           id="current_password" name="current_password" autocomplete="current-password"
                           required aria-required="true"
                           @error('current_password') aria-invalid="true" aria-describedby="current_password_error" @enderror>
                    @error('current_password')
                        <div id="current_password_error" class="ds-field-error" role="alert">{{ $message }}</div>
                    @enderror
                </div>

                <div class="mb-3">
                    <label for="new_password" class="ds-form-label">New password <span class="ds-req" aria-hidden="true">*</span></label>
                    <input type="password" class="form-control ds-control @error('new_password') is-invalid @enderror"
                           id="new_password" name="new_password" autocomplete="new-password" minlength="8"
                           required aria-required="true"
                           aria-describedby="new_password_help @error('new_password') new_password_error @enderror"
                           @error('new_password') aria-invalid="true" @enderror>
                    {{-- Mirrors the server rule in UserController::submit_change_password. --}}
                    <div id="new_password_help" class="ds-form-help">At least 8 characters, with an upper-case letter, a lower-case letter, a number and a special character.</div>
                    @error('new_password')
                        <div id="new_password_error" class="ds-field-error" role="alert">{{ $message }}</div>
                    @enderror
                </div>

                <div class="mb-0">
                    <label for="new_password_confirmation" class="ds-form-label">Confirm new password <span class="ds-req" aria-hidden="true">*</span></label>
                    <input type="password" class="form-control ds-control" id="new_password_confirmation"
                           name="new_password_confirmation" autocomplete="new-password" required aria-required="true">
                </div>

                <div class="ds-form-footer">
                    <a href="{{ route('admin.dashboard') }}" class="btn ds-btn-cancel">Cancel</a>
                    <button type="submit" class="btn ds-btn-submit">Update password</button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection
