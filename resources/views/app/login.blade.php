<!DOCTYPE html>
<html lang="en" class="admin-force-light">
<head>
    @include('app.partials.head')
    <title>Sign in - Sargam</title>
</head>
<body class="app-shell">
@php
    $error = session('error'); // field-level validation errors show under their fields
    $usernameError = $errors->first('username');
    $passwordError = $errors->first('password');
@endphp
<div class="app-login">
    <div class="app-login__brand">
        <img class="app-topbar__emblem" src="{{ asset('images/ashoka.webp') }}" alt="">
        <span class="app-topbar__divider" aria-hidden="true"></span>
        <img class="app-topbar__logo" src="{{ asset('admin_assets/images/logos/logo.svg') }}" alt="Sargam 2.0">
    </div>
    <p class="app-login__org">Lal Bahadur Shastri National Academy of Administration</p>

    <main>
        {{-- Posts to the web's own sign-in (LoginController::authenticate): same checks, lockout and LDAP. --}}
        <form action="{{ route('post_login') }}" method="POST" id="appLoginForm" class="card shadow-sm rounded-3 border-0" novalidate>
            <div class="card-body">
            @csrf
            <h1 class="h3 fw-bold text-dark mb-3">Sign in</h1>

            <div class="alert alert-danger d-flex gap-2 py-2" id="loginError" role="alert" @if (! $error) hidden @endif>
                <i class="bi bi-exclamation-circle" aria-hidden="true"></i>
                <span id="loginErrorText">{{ $error }}</span>
            </div>

            <div class="app-field">
                <label class="form-label fw-semibold" for="username">Username</label>
                <div class="app-field__control">
                    <input type="text" class="form-control" id="username" name="username" value="{{ old('username') }}"
                        autocomplete="username" autocapitalize="none" autocorrect="off" spellcheck="false"
                        enterkeyhint="next" required
                        @if ($usernameError) aria-invalid="true" aria-describedby="usernameError" @endif>
                </div>
                <p class="app-field__error" id="usernameError" @if (! $usernameError) hidden @endif>{{ $usernameError ?: 'Enter your username.' }}</p>
            </div>

            <div class="app-field app-field--password">
                <label class="form-label fw-semibold" for="password">Password</label>
                <div class="app-field__control">
                    <input type="password" class="form-control" id="password" name="password" autocomplete="current-password"
                        enterkeyhint="go" required
                        @if ($passwordError) aria-invalid="true" aria-describedby="passwordError" @endif>
                    <button type="button" class="btn btn-link app-field__toggle" id="togglePassword"
                        aria-label="Show password" aria-pressed="false" aria-controls="password">
                        <i class="bi bi-eye" aria-hidden="true"></i>
                    </button>
                </div>
                <p class="app-field__error" id="passwordError" @if (! $passwordError) hidden @endif>{{ $passwordError ?: 'Enter your password.' }}</p>
            </div>

            <button type="submit" class="btn btn-primary w-100 d-inline-flex align-items-center justify-content-center gap-2" id="loginSubmit">
                <span class="app-spinner" aria-hidden="true" hidden></span>
                <span class="app-btn__label">Sign in</span>
            </button>
            </div>
        </form>
    </main>

    <footer class="app-login__foot">
        <a href="{{ route('support') }}">Support</a>
        <a href="{{ route('privacy-policy') }}">Privacy Policy</a>
    </footer>
</div>
<script>
    (function () {
        'use strict';
        var form = document.getElementById('appLoginForm');
        var submit = document.getElementById('loginSubmit');
        var password = document.getElementById('password');
        var toggle = document.getElementById('togglePassword');
        var errorBox = document.getElementById('loginError');

        toggle.addEventListener('click', function () {
            var show = password.type === 'password';
            password.type = show ? 'text' : 'password';
            toggle.setAttribute('aria-pressed', show ? 'true' : 'false');
            toggle.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
            toggle.querySelector('.bi').className = show ? 'bi bi-eye-slash' : 'bi bi-eye';
        });

        function check(input) {
            var error = document.getElementById(input.id + 'Error');
            var empty = input.value.trim() === '';
            error.hidden = !empty;
            if (empty) {
                error.textContent = input.id === 'username' ? 'Enter your username.' : 'Enter your password.';
                input.setAttribute('aria-invalid', 'true');
                input.setAttribute('aria-describedby', error.id);
            } else {
                input.removeAttribute('aria-invalid');
                input.removeAttribute('aria-describedby');
            }
            return !empty;
        }

        form.addEventListener('submit', function (event) {
            var username = document.getElementById('username');
            var ok = check(username) & check(password);
            if (!ok) {
                event.preventDefault();
                (username.value.trim() === '' ? username : password).focus();
                return;
            }
            if (!navigator.onLine) {
                event.preventDefault();
                errorBox.hidden = false;
                document.getElementById('loginErrorText').textContent = 'No internet connection. Please check your connection and try again.';
                return;
            }
            submit.disabled = true;
            submit.querySelector('.app-spinner').hidden = false;
            submit.querySelector('.app-btn__label').textContent = 'Signing in…';
        });

        // Keep the field being typed in, and the button below it, above the keyboard.
        form.addEventListener('focusin', function (event) {
            if (event.target.tagName !== 'INPUT') return;
            window.setTimeout(function () { submit.scrollIntoView({ block: 'nearest', behavior: 'smooth' }); }, 300);
        });

        // Back from a later page (bfcache): the button must work again.
        window.addEventListener('pageshow', function () {
            submit.disabled = false;
            submit.querySelector('.app-spinner').hidden = true;
            submit.querySelector('.app-btn__label').textContent = 'Sign in';
        });
    })();
</script>
</body>
</html>
