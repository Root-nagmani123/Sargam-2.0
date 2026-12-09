@extends('admin.layouts.master')

@section('title', 'Member')

@section('setup_content')
<div class="container-fluid">

    <x-breadcrum :title="'Edit User: ' . $user->name" />
    <x-session_message />

    <form method="POST" action="{{ route('admin.users.update', $user) }}">
        @csrf
        @method('PUT')

        <div class="ds-form-section">
            <h2 class="ds-form-section-title">Account details</h2>
            <div class="row g-3">
                <div class="col-md-6">
                    <label for="name" class="ds-form-label">Name <span class="ds-req" aria-hidden="true">*</span></label>
                    <input id="name" type="text" class="form-control ds-control @error('name') is-invalid @enderror"
                        name="name" value="{{ old('name', $user->name) }}" required aria-required="true" autocomplete="name" autofocus
                        @error('name') aria-invalid="true" aria-describedby="name_error" @enderror>
                    @error('name')
                        <div id="name_error" class="ds-field-error" role="alert">{{ $message }}</div>
                    @enderror
                </div>

                <div class="col-md-6">
                    <label for="email" class="ds-form-label">Email Address <span class="ds-req" aria-hidden="true">*</span></label>
                    <input id="email" type="email" class="form-control ds-control @error('email') is-invalid @enderror"
                        name="email" value="{{ old('email', $user->email) }}" required aria-required="true" autocomplete="email"
                        @error('email') aria-invalid="true" aria-describedby="email_error" @enderror>
                    @error('email')
                        <div id="email_error" class="ds-field-error" role="alert">{{ $message }}</div>
                    @enderror
                </div>

                <div class="col-md-6">
                    <label for="password" class="ds-form-label">Password</label>
                    <input id="password" type="password" class="form-control ds-control @error('password') is-invalid @enderror"
                        name="password" autocomplete="new-password"
                        aria-describedby="password_help @error('password') password_error @enderror"
                        @error('password') aria-invalid="true" @enderror>
                    <div id="password_help" class="ds-form-help">Leave blank to keep the current password</div>
                    @error('password')
                        <div id="password_error" class="ds-field-error" role="alert">{{ $message }}</div>
                    @enderror
                </div>

                <div class="col-md-6">
                    <label for="password-confirm" class="ds-form-label">Confirm Password</label>
                    <input id="password-confirm" type="password" class="form-control ds-control"
                        name="password_confirmation" autocomplete="new-password">
                </div>
            </div>
        </div>

        <fieldset class="ds-form-section" @if ($errors->has('roles') || $errors->has('roles.*')) aria-describedby="roles_error" @endif>
            <legend class="ds-form-section-title">Roles</legend>
            <div class="row g-2">
                @foreach($roles as $role)
                    <div class="col-sm-6 col-lg-4">
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" name="roles[]" value="{{ $role->id }}" id="role{{ $role->id }}" {{ in_array($role->id, old('roles', $userRoles)) ? 'checked' : '' }}>
                            <label class="form-check-label" for="role{{ $role->id }}">
                                {{ $role->name }}
                            </label>
                        </div>
                    </div>
                @endforeach
            </div>

            @if ($errors->has('roles') || $errors->has('roles.*'))
                <div id="roles_error" class="ds-field-error" role="alert">{{ $errors->first('roles') ?: $errors->first('roles.*') }}</div>
            @endif
        </fieldset>

        <div class="ds-form-footer">
            <a href="{{ route('admin.users.index') }}" class="btn ds-btn-cancel">Cancel</a>
            <button type="submit" class="btn ds-btn-submit">Update User</button>
        </div>
    </form>
</div>
@endsection
