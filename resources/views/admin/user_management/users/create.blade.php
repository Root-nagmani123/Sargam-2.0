@extends('admin.layouts.master')

@section('title', 'Member')

@section('setup_content')
<div class="container-fluid">

    <x-breadcrum title="Create User" />
    <x-session_message />

    <form method="POST" action="{{ route('admin.users.store') }}">
        @csrf

        <div class="ds-form-section">
            <h2 class="ds-form-section-title">Account details</h2>
            <div class="row g-3">
                <div class="col-md-6">
                    <label for="name" class="ds-form-label">Name <span class="ds-req" aria-hidden="true">*</span></label>
                    <input id="name" type="text" class="form-control ds-control @error('name') is-invalid @enderror"
                        name="name" value="{{ old('name') }}" required aria-required="true" autocomplete="name" autofocus
                        @error('name') aria-invalid="true" aria-describedby="name_error" @enderror>
                    @error('name')
                        <div id="name_error" class="ds-field-error" role="alert">{{ $message }}</div>
                    @enderror
                </div>

                <div class="col-md-6">
                    <label for="email" class="ds-form-label">Email Address <span class="ds-req" aria-hidden="true">*</span></label>
                    <input id="email" type="email" class="form-control ds-control @error('email') is-invalid @enderror"
                        name="email" value="{{ old('email') }}" required aria-required="true" autocomplete="email"
                        @error('email') aria-invalid="true" aria-describedby="email_error" @enderror>
                    @error('email')
                        <div id="email_error" class="ds-field-error" role="alert">{{ $message }}</div>
                    @enderror
                </div>

                <div class="col-md-6">
                    <label for="password" class="ds-form-label">Password <span class="ds-req" aria-hidden="true">*</span></label>
                    <input id="password" type="password" class="form-control ds-control @error('password') is-invalid @enderror"
                        name="password" required aria-required="true" autocomplete="new-password"
                        @error('password') aria-invalid="true" aria-describedby="password_error" @enderror>
                    @error('password')
                        <div id="password_error" class="ds-field-error" role="alert">{{ $message }}</div>
                    @enderror
                </div>

                <div class="col-md-6">
                    <label for="password-confirm" class="ds-form-label">Confirm Password <span class="ds-req" aria-hidden="true">*</span></label>
                    <input id="password-confirm" type="password" class="form-control ds-control"
                        name="password_confirmation" required aria-required="true" autocomplete="new-password">
                </div>
            </div>
        </div>

        <fieldset class="ds-form-section" @if ($errors->has('roles') || $errors->has('roles.*')) aria-describedby="roles_error" @endif>
            <legend class="ds-form-section-title">Roles</legend>
            <div class="row g-2">
                @foreach($roles as $role)
                    <div class="col-sm-6 col-lg-4">
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" name="roles[]"
                                value="{{ $role->user_role_display_name }}" id="role{{ $role->pk }}"
                                {{ in_array($role->user_role_display_name, old('roles', [])) ? 'checked' : '' }} />
                            <label class="form-check-label" for="role{{ $role->pk }}">
                                {{ $role->user_role_display_name }}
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
            <button type="submit" class="btn ds-btn-submit">Create User</button>
        </div>
    </form>
</div>
@endsection
