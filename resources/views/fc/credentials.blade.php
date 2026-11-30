@extends('fc.layouts.master')

@section('title', 'Create Credentials - Foundation Course | Lal Bahadur Shastri National Academy of Administration')

@push('styles')
    <style>
        /* FC create credentials — UX4G (Bootstrap 5.3 class surface), page-scoped; matches fc/login (OTP) + forgot_password. */
        .fc-cred {
            --fc-navy: #004a93;
            --fc-navy-dark: #00376e;
            --fc-ink: #1f2937;
            --fc-muted: #4b5563;
            --fc-line: #d6e2f0;
            --fc-tint: #f3f7fc;
        }
        .fc-cred-card {
            max-width: 680px;
            margin: 0 auto;
            padding: var(--ds-space-4, 1.5rem);
            background: #fff;
            border: 1px solid var(--fc-line);
            border-top: 4px solid var(--fc-navy);
            border-radius: var(--ds-radius-2, .5rem);
            box-shadow: var(--ds-shadow-lg, 0 4px 12px rgba(16, 24, 40, .1));
        }
        @media (min-width: 768px) { .fc-cred-card { padding: var(--ds-space-5, 2rem) var(--ds-space-6, 3rem); } }
        .fc-cred h1 { font-size: 1.5rem; font-weight: 700; color: var(--fc-navy); margin-bottom: .35rem; }
        .fc-cred-lead { color: var(--fc-muted); font-size: .9375rem; margin-bottom: var(--ds-space-4, 1.5rem); }
        .fc-cred-for { display: inline-flex; align-items: center; gap: .5rem; padding: .4rem .75rem; margin-bottom: var(--ds-space-4, 1.5rem); background: var(--fc-tint); border: 1px solid var(--fc-line); border-radius: var(--ds-radius-1, .25rem); font-size: .875rem; color: var(--fc-ink); }

        .fc-cred-step { margin: 0 0 var(--ds-space-4, 1.5rem); padding: 0; border: 0; }
        .fc-cred-step + .fc-cred-step { padding-top: var(--ds-space-4, 1.5rem); border-top: 1px solid var(--fc-line); }
        .fc-cred-step legend { display: flex; align-items: center; gap: .6rem; margin-bottom: var(--ds-space-3, 1rem); font-size: 1.05rem; font-weight: 700; color: var(--fc-ink); }
        .fc-cred-step__num {
            display: inline-flex; align-items: center; justify-content: center;
            width: 1.75rem; height: 1.75rem; border-radius: 50%;
            background: var(--fc-navy); color: #fff; font-size: .875rem;
        }

        .fc-cred .form-label { font-weight: 600; color: var(--fc-ink); margin-bottom: .35rem; }
        .fc-cred .form-control { min-height: 48px; border-color: #98a2b3; border-radius: var(--ds-radius-1, .25rem); }
        .fc-cred .form-control:focus { border-color: var(--fc-navy); box-shadow: 0 0 0 .2rem rgba(0, 74, 147, .2); }
        .fc-cred .form-text { color: var(--fc-muted); }
        .fc-cred .input-group > .form-control.has-toggle { border-right: 0; }
        .fc-cred-toggle { min-width: 48px; color: var(--fc-navy); background: #fff; border: 1px solid #98a2b3; border-left: 0; }
        .fc-cred-toggle:hover { background: var(--fc-tint); color: var(--fc-navy); }

        /* Live rule checklist. Colours on the #f3f7fc tint: #4b5563 7.0:1, #067647 5.3:1, #b42318 6.1:1 (AA). */
        .cred-rules { display: grid; gap: .2rem; margin: .75rem 0 0; padding: .75rem 1rem; list-style: none; background: var(--fc-tint); border: 1px solid var(--fc-line); border-radius: var(--ds-radius-2, .5rem); }
        @media (min-width: 576px) { .cred-rules--2col { grid-template-columns: 1fr 1fr; column-gap: 1rem; } }
        .cred-rules li { display: flex; gap: .4rem; color: var(--fc-muted); font-size: .875rem; line-height: 1.5; }
        .cred-rules li.ok { color: #067647; }
        .cred-rules li.bad { color: #b42318; }
        .cred-rules .rule-icon { flex: 0 0 1.1em; font-weight: 700; }
        .fc-cred-example { font-size: .8125rem; color: var(--fc-muted); margin-top: .5rem; }
        .fc-cred-example code { color: var(--fc-navy); background: var(--fc-tint); padding: .05rem .3rem; border-radius: .2rem; }

        .fc-cred .btn { min-height: 48px; font-weight: 600; }
        .fc-cred .fc-cred-submit {
            --bs-btn-bg: var(--fc-navy); --bs-btn-border-color: var(--fc-navy);
            --bs-btn-hover-bg: var(--fc-navy-dark); --bs-btn-hover-border-color: var(--fc-navy-dark);
            --bs-btn-active-bg: var(--fc-navy-dark); --bs-btn-active-border-color: var(--fc-navy-dark);
            background-color: var(--bs-btn-bg); /* fc pre_header repaints .btn-primary #0d6efd */
        }
        .fc-cred .fc-cred-submit:hover, .fc-cred .fc-cred-submit:active { background-color: var(--fc-navy-dark); }
        .fc-cred a { color: var(--fc-navy); }
        .fc-cred :focus-visible { outline: 3px solid #ffbf47; outline-offset: 2px; box-shadow: none; }
    </style>
@endpush

@section('content')
    @php
        // Display only: credential_store() reads the mobile from this same session key.
        $credMobile = (string) session('fc_user_mobile');
    @endphp
    <main id="content" class="fc-cred flex-grow-1 py-4 py-md-5">
        <div class="container">
            <div class="fc-cred-card">
                <h1>Create your login credentials</h1>
                <p class="fc-cred-lead">Choose the user name and password you will use to log in and complete your registration form. Fields marked <span class="text-danger" aria-hidden="true">*</span><span class="visually-hidden">with an asterisk</span> are required.</p>

                @if ($credMobile === '')
                    {{-- Reached without completing the OTP step: the backend needs the verified mobile. --}}
                    <div class="alert alert-warning d-flex gap-2 mb-4" role="alert">
                        <i class="bi bi-exclamation-circle-fill" aria-hidden="true"></i>
                        <div>Your session has no verified mobile number. Please
                            <a href="{{ route('verify.authindex') }}" class="alert-link">verify with OTP</a> first, then create your credentials.</div>
                    </div>
                @else
                    <p class="fc-cred-for"><i class="bi bi-phone" aria-hidden="true"></i>
                        <span>For mobile number <strong>******{{ substr($credMobile, -4) }}</strong></span></p>
                @endif

                @if ($errors->any())
                    <div class="alert alert-danger d-flex gap-2 mb-4" role="alert" id="fcCredErrors">
                        <i class="bi bi-exclamation-triangle-fill" aria-hidden="true"></i>
                        <ul class="mb-0 small ps-3">
                            @foreach ($errors->all() as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                <form method="POST" action="{{ route('credential.registration.store') }}" id="fcCredForm">
                    @csrf

                    <fieldset class="fc-cred-step">
                        <legend><span class="fc-cred-step__num" aria-hidden="true">1</span> Choose a user name</legend>
                        <label for="reg_name" class="form-label">User name <span class="text-danger" aria-hidden="true">*</span></label>
                        <input type="text" class="form-control @error('reg_name') is-invalid @enderror" placeholder="e.g. rahul.kumar" name="reg_name"
                            id="reg_name" value="{{ strtolower((string) old('reg_name', '')) }}" required
                            autocomplete="username" autocapitalize="none" spellcheck="false"
                            pattern="[a-z][a-z0-9._]{5,19}" aria-describedby="usernameHelp username-rules"
                            title="Lowercase letters, numbers, dots and underscores only (6–20 characters).">
                        <div id="usernameHelp" class="form-text">Lowercase only — capital letters are converted automatically.</div>
                        <ul class="cred-rules" id="username-rules" aria-label="User name rules">
                            <li data-rule="len"><span class="rule-icon" aria-hidden="true">•</span><span>6–20 characters long</span><span class="visually-hidden rule-state"></span></li>
                            <li data-rule="chars"><span class="rule-icon" aria-hidden="true">•</span><span>Only lowercase letters, numbers, dot (.) and underscore (_)</span><span class="visually-hidden rule-state"></span></li>
                            <li data-rule="start"><span class="rule-icon" aria-hidden="true">•</span><span>Starts with a letter</span><span class="visually-hidden rule-state"></span></li>
                            <li data-rule="end"><span class="rule-icon" aria-hidden="true">•</span><span>Ends with a letter or number</span><span class="visually-hidden rule-state"></span></li>
                            <li data-rule="consec"><span class="rule-icon" aria-hidden="true">•</span><span>No consecutive dots/underscores (no “..” or “__”)</span><span class="visually-hidden rule-state"></span></li>
                        </ul>
                        <div class="fc-cred-example">Example: <code>rahul.kumar</code> or <code>arjun_singh1</code></div>
                    </fieldset>

                    <fieldset class="fc-cred-step">
                        <legend><span class="fc-cred-step__num" aria-hidden="true">2</span> Choose a password</legend>
                        <div class="row g-3">
                            <div class="col-12">
                                <label for="password" class="form-label">Password <span class="text-danger" aria-hidden="true">*</span></label>
                                <div class="input-group">
                                    <input type="password" class="form-control has-toggle @error('reg_password') is-invalid @enderror" placeholder="Enter password" name="reg_password"
                                        id="password" required autocomplete="new-password" aria-describedby="password-rules">
                                    <button type="button" class="btn fc-cred-toggle" onclick="togglePassword('password', this)"
                                        aria-controls="password" aria-label="Show password" aria-pressed="false">
                                        <i class="bi bi-eye fs-5" aria-hidden="true"></i>
                                    </button>
                                </div>
                            </div>
                            <div class="col-12">
                                <label for="confirm_password" class="form-label">Confirm password <span class="text-danger" aria-hidden="true">*</span></label>
                                <div class="input-group">
                                    <input type="password" class="form-control has-toggle @error('reg_confirm_password') is-invalid @enderror" placeholder="Re-enter password"
                                        name="reg_confirm_password" id="confirm_password" required autocomplete="new-password" aria-describedby="password-rules">
                                    <button type="button" class="btn fc-cred-toggle" onclick="togglePassword('confirm_password', this)"
                                        aria-controls="confirm_password" aria-label="Show password" aria-pressed="false">
                                        <i class="bi bi-eye fs-5" aria-hidden="true"></i>
                                    </button>
                                </div>
                            </div>
                        </div>
                        {{-- Mirrors FrontPageController::credential_store: min:8 + upper + lower + number + special, and same:reg_password. --}}
                        <ul class="cred-rules cred-rules--2col" id="password-rules" aria-label="Password rules">
                            <li data-rule="len"><span class="rule-icon" aria-hidden="true">•</span><span>At least 8 characters</span><span class="visually-hidden rule-state"></span></li>
                            <li data-rule="upper"><span class="rule-icon" aria-hidden="true">•</span><span>An uppercase letter (A–Z)</span><span class="visually-hidden rule-state"></span></li>
                            <li data-rule="lower"><span class="rule-icon" aria-hidden="true">•</span><span>A lowercase letter (a–z)</span><span class="visually-hidden rule-state"></span></li>
                            <li data-rule="number"><span class="rule-icon" aria-hidden="true">•</span><span>A number (0–9)</span><span class="visually-hidden rule-state"></span></li>
                            <li data-rule="special"><span class="rule-icon" aria-hidden="true">•</span><span>A special character (e.g. ! @ # $ _)</span><span class="visually-hidden rule-state"></span></li>
                            <li data-rule="match"><span class="rule-icon" aria-hidden="true">•</span><span>Both passwords match</span><span class="visually-hidden rule-state"></span></li>
                        </ul>
                        <div class="fc-cred-example">Example: <code>Sargam@2026</code> (pick your own — do not reuse this example)</div>
                    </fieldset>

                    <button type="submit" class="btn btn-primary fc-cred-submit w-100 d-inline-flex align-items-center justify-content-center gap-2">
                        <i class="bi bi-person-check" aria-hidden="true"></i> Create Credentials
                    </button>
                </form>
            </div>
        </div>
    </main>
@endsection

@push('scripts')
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <script>
        (function () {
            var usernameInput = document.getElementById('reg_name');
            if (!usernameInput) {
                return;
            }
            function toLowerUsername() {
                var pos = usernameInput.selectionStart;
                usernameInput.value = usernameInput.value.toLowerCase();
                if (pos !== null) {
                    usernameInput.setSelectionRange(pos, pos);
                }
            }
            usernameInput.addEventListener('input', toLowerUsername);
            usernameInput.addEventListener('paste', function () {
                setTimeout(toLowerUsername, 0);
            });
        })();

        // Live rule checklist for Username & Password (mirrors the server-side validation).
        (function () {
            function mark(listId, results, touched) {
                var list = document.getElementById(listId);
                if (!list) { return; }
                Object.keys(results).forEach(function (key) {
                    var li = list.querySelector('[data-rule="' + key + '"]');
                    if (!li) { return; }
                    var icon = li.querySelector('.rule-icon');
                    var state = li.querySelector('.rule-state');
                    li.classList.remove('ok', 'bad');
                    if (!touched) { icon.textContent = '•'; state.textContent = ''; return; }
                    if (results[key]) { li.classList.add('ok'); icon.textContent = '✓'; state.textContent = ' (met)'; }
                    else { li.classList.add('bad'); icon.textContent = '✗'; state.textContent = ' (not met)'; }
                });
            }

            // Re-run on every kind of edit (typing, delete/backspace, paste, autofill, blur)
            // so the checklist never gets out of sync with the field values.
            function bind(el, fn) {
                if (!el) { return; }
                ['input', 'keyup', 'change', 'paste', 'blur'].forEach(function (ev) {
                    el.addEventListener(ev, function () { setTimeout(fn, 0); });
                });
            }

            var uname = document.getElementById('reg_name');
            function checkUsername() {
                var v = (uname.value || '');
                mark('username-rules', {
                    len: v.length >= 6 && v.length <= 20,
                    chars: /^[a-z0-9._]*$/.test(v),
                    start: /^[a-z]/.test(v),
                    end: /[a-z0-9]$/.test(v),
                    consec: !/[_.]{2}/.test(v)
                }, v.length > 0);
            }
            bind(uname, checkUsername);
            if (uname) { checkUsername(); }

            var pwd = document.getElementById('password');
            var cpwd = document.getElementById('confirm_password');
            function checkPassword() {
                var p = (pwd.value || ''), c = (cpwd.value || '');
                mark('password-rules', {
                    len: p.length >= 8,
                    upper: /[A-Z]/.test(p),
                    lower: /[a-z]/.test(p),
                    number: /\d/.test(p),
                    special: /[^A-Za-z0-9]/.test(p),
                    match: p.length > 0 && p === c
                }, p.length > 0 || c.length > 0);
            }
            // Editing EITHER password field re-checks all rules (incl. match).
            bind(pwd, checkPassword);
            bind(cpwd, checkPassword);
            if (pwd && cpwd) { checkPassword(); }
        })();

        function togglePassword(id, btn) {
            const input = document.getElementById(id);
            const icon = btn.querySelector('i');
            const show = input.type === 'password';
            input.type = show ? 'text' : 'password';
            icon.classList.toggle('bi-eye', !show);
            icon.classList.toggle('bi-eye-slash', show);
            btn.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
            btn.setAttribute('aria-pressed', String(show));
        }
    </script>

    @if (session('sweet_success'))
        <script>
            Swal.fire({
                title: 'Success!',
                text: @json(session('sweet_success')),
                icon: 'success',
                confirmButtonColor: '#004a93',
                confirmButtonText: 'OK'
            });
        </script>
    @endif

    @if ($errors->any())
        <script>
            Swal.fire({
                title: 'Validation Error',
                text: @json($errors->all()).join('\n'),
                icon: 'error',
                confirmButtonColor: '#004a93',
                confirmButtonText: 'OK'
            });
        </script>
    @endif
@endpush
