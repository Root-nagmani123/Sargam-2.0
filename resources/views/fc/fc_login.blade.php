@extends('fc.layouts.master')

@section('title', 'FC Login - Foundation Course | Lal Bahadur Shastri National Academy of Administration')

@push('styles')
    <style>
        /* FC login — UX4G (Bootstrap 5.3 class surface), page-scoped; matches fc/front_page + fc/path. */
        .fc-auth {
            --fc-navy: #004a93;
            --fc-navy-dark: #00376e;
            --fc-ink: #1f2937;
            --fc-muted: #4b5563;
            --fc-line: #d6e2f0;
            --fc-tint: #f3f7fc;
        }
        .fc-auth-card {
            display: grid;
            max-width: 980px;
            margin: 0 auto;
            background: #fff;
            border: 1px solid var(--fc-line);
            border-radius: var(--ds-radius-2, .5rem);
            box-shadow: var(--ds-shadow-lg, 0 4px 12px rgba(16, 24, 40, .1));
            overflow: hidden;
        }
        @media (min-width: 992px) { .fc-auth-card { grid-template-columns: 5fr 7fr; } }

        .fc-auth-brand { flex-direction: column; justify-content: center; gap: var(--ds-space-4, 1.5rem); padding: var(--ds-space-6, 3rem) var(--ds-space-5, 2rem); background: var(--fc-navy); color: #fff; }
        .fc-auth-brand__title { font-size: 1.75rem; font-weight: 700; line-height: 1.25; margin: 0; color: #fff; }
        .fc-auth-brand p { color: #fff; margin: 0; }
        .fc-auth-brand ul { display: grid; gap: var(--ds-space-3, 1rem); margin: 0; padding: 0; list-style: none; }
        .fc-auth-brand li { display: flex; gap: .75rem; align-items: flex-start; color: #fff; font-size: .9375rem; }
        .fc-auth-brand li i { font-size: 1.15rem; line-height: 1.4; }
        .fc-auth-brand a { color: #fff; text-decoration: underline; font-weight: 600; }

        .fc-auth-form { padding: var(--ds-space-4, 1.5rem); }
        @media (min-width: 768px) { .fc-auth-form { padding: var(--ds-space-5, 2rem) var(--ds-space-6, 3rem); } }
        .fc-auth-form h1 { font-size: 1.5rem; font-weight: 700; color: var(--fc-navy); margin-bottom: .35rem; }
        .fc-auth-form .fc-auth-lead { color: var(--fc-muted); font-size: .9375rem; margin-bottom: var(--ds-space-4, 1.5rem); }
        .fc-auth-form .form-label { font-weight: 600; color: var(--fc-ink); margin-bottom: .35rem; }
        .fc-auth-form .form-control { min-height: 48px; border-color: #98a2b3; border-radius: var(--ds-radius-1, .25rem); }
        .fc-auth-form .form-control:focus { border-color: var(--fc-navy); box-shadow: 0 0 0 .2rem rgba(0, 74, 147, .2); }
        .fc-auth-form .input-group > .form-control { border-right: 0; }
        .fc-auth-toggle { min-width: 48px; color: var(--fc-navy); background: #fff; border: 1px solid #98a2b3; border-left: 0; }
        .fc-auth-toggle:hover { background: var(--fc-tint); color: var(--fc-navy); }

        .fc-auth-captcha { display: flex; flex-wrap: wrap; align-items: center; gap: .75rem; padding: var(--ds-space-3, 1rem); background: var(--fc-tint); border: 1px solid var(--fc-line); border-radius: var(--ds-radius-2, .5rem); }
        .fc-auth-captcha img { max-height: 52px; background: #fff; border: 1px solid var(--fc-line); border-radius: var(--ds-radius-1, .25rem); padding: .25rem; }
        .fc-auth-captcha .btn { min-height: 44px; }
        .fc-auth-captcha .form-control { flex: 1 1 10rem; }

        .fc-auth .btn-outline-primary {
            --bs-btn-color: var(--fc-navy); --bs-btn-border-color: var(--fc-navy);
            --bs-btn-hover-bg: var(--fc-navy); --bs-btn-hover-border-color: var(--fc-navy); --bs-btn-hover-color: #fff;
        }
        .fc-auth .fc-auth-submit {
            --bs-btn-bg: var(--fc-navy); --bs-btn-border-color: var(--fc-navy);
            --bs-btn-hover-bg: var(--fc-navy-dark); --bs-btn-hover-border-color: var(--fc-navy-dark);
            --bs-btn-active-bg: var(--fc-navy-dark); --bs-btn-active-border-color: var(--fc-navy-dark);
            background-color: var(--bs-btn-bg); /* fc pre_header repaints .btn-primary #0d6efd */
            min-height: 48px;
            font-weight: 600;
        }
        .fc-auth .fc-auth-submit:hover, .fc-auth .fc-auth-submit:active { background-color: var(--fc-navy-dark); }
        .fc-auth-link { display: inline-block; padding: .25rem 0; color: var(--fc-navy); font-weight: 600; text-decoration: underline; }
        .fc-auth-link:hover { color: var(--fc-navy-dark); }
        .fc-auth :focus-visible { outline: 3px solid #ffbf47; outline-offset: 2px; box-shadow: none; }
    </style>
@endpush

@section('content')
    <main id="content" class="fc-auth flex-grow-1 py-4 py-md-5">
        <div class="container">
            <div class="fc-auth-card">
                {{-- Welcome panel — desktop only; the form stands alone on small screens. --}}
                <div class="fc-auth-brand d-none d-lg-flex">
                    <p class="fc-auth-brand__title">Welcome Back</p>
                    <p>Foundation Course Portal — Lal Bahadur Shastri National Academy of Administration.</p>
                    <ul>
                        <li><i class="bi bi-shield-lock-fill" aria-hidden="true"></i><span>Secure sign-in for registered candidates.</span></li>
                        <li><i class="bi bi-file-earmark-text-fill" aria-hidden="true"></i><span>Continue your registration and document submission.</span></li>
                        <li><i class="bi bi-headset" aria-hidden="true"></i>
                            <span>Need help? Visit the
                                <a href="https://www.lbsnaa.gov.in/footer_menu/contact-us" target="_blank" rel="noopener">Contact page<span class="visually-hidden"> (opens in a new tab)</span></a>.
                            </span>
                        </li>
                    </ul>
                </div>

                <div class="fc-auth-form">
                    <h1>Login to Foundation Course</h1>
                    <p class="fc-auth-lead">Enter your user name and password. Fields marked <span class="text-danger" aria-hidden="true">*</span><span class="visually-hidden">with an asterisk</span> are required.</p>

                    @if (session('success'))
                        <div class="alert alert-success alert-dismissible fade show mb-4" role="status">
                            {{ session('success') }}
                            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                        </div>
                    @endif

                    @if ($errors->any())
                        <div class="alert alert-danger d-flex gap-2 mb-4" role="alert" id="fcLoginErrors">
                            <i class="bi bi-exclamation-triangle-fill" aria-hidden="true"></i>
                            <ul class="mb-0 small ps-3">
                                @foreach ($errors->all() as $error)
                                    <li>{{ $error }}</li>
                                @endforeach
                            </ul>
                        </div>
                    @endif

                    <form class="row g-3" method="POST" action="{{ route('fc.login.verify') }}" autocomplete="off" id="fcLoginForm">
                        @csrf

                        <div class="col-12">
                            <label for="reg_name" class="form-label">User Name <span class="text-danger" aria-hidden="true">*</span></label>
                            <input type="text" class="form-control @error('reg_name') is-invalid @enderror"
                                id="reg_name" name="reg_name" placeholder="Enter your user name"
                                value="{{ old('reg_name') }}" autocomplete="off" required
                                @error('reg_name') aria-invalid="true" aria-describedby="fcLoginErrors" @enderror>
                        </div>

                        <div class="col-12">
                            <label for="password" class="form-label">Password <span class="text-danger" aria-hidden="true">*</span></label>
                            <div class="input-group">
                                <input type="password" class="form-control @error('reg_password') is-invalid @enderror"
                                    placeholder="Enter your password" name="reg_password" id="password"
                                    autocomplete="off" required
                                    @error('reg_password') aria-invalid="true" aria-describedby="fcLoginErrors" @enderror>
                                <button type="button" class="btn fc-auth-toggle d-inline-flex align-items-center justify-content-center"
                                    onclick="togglePassword('password', this)" aria-controls="password"
                                    aria-label="Show password" aria-pressed="false">
                                    <i class="bi bi-eye fs-5" aria-hidden="true"></i>
                                </button>
                            </div>
                            <div class="text-end mt-2">
                                <a href="{{ route('fc.password.forgot') }}" class="fc-auth-link small">Forgot password?</a>
                            </div>
                        </div>

                        {{-- Captcha (bot / brute-force mitigation) — server-verified via required|captcha --}}
                        <div class="col-12">
                            <label for="captcha" class="form-label">Verification code <span class="text-danger" aria-hidden="true">*</span></label>
                            <div class="fc-auth-captcha">
                                <img src="{{ captcha_src() }}" alt="Captcha image — type the characters shown" id="captchaImage">
                                <button type="button" class="btn btn-outline-primary d-inline-flex align-items-center gap-1" onclick="refreshCaptcha()">
                                    <i class="bi bi-arrow-clockwise" aria-hidden="true"></i> New code
                                </button>
                                <input type="text" name="captcha" id="captcha"
                                    class="form-control flex-grow-1 @error('captcha') is-invalid @enderror"
                                    placeholder="Enter the code shown" autocomplete="off" required
                                    @error('captcha') aria-invalid="true" aria-describedby="fcLoginErrors" @enderror>
                            </div>
                        </div>

                        <div class="col-12 pt-2">
                            <button type="submit" class="btn btn-primary fc-auth-submit w-100 d-inline-flex align-items-center justify-content-center gap-2">
                                <i class="bi bi-box-arrow-in-right" aria-hidden="true"></i> Login
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </main>

    <script>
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

        function refreshCaptcha() {
            var img = document.getElementById('captchaImage');
            if (img) { img.src = @json(captcha_src()) + '?' + Math.random(); }
        }
    </script>
@endsection

@push('scripts')
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>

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

    {{-- Encrypt the password in the browser before POST so it is not literal plaintext
         in an intercepting proxy. AES-256-CBC, mirrored server-side in
         FrontPageController::decryptLoginPassword(). CryptoJS is SELF-HOSTED (same
         origin), not a CDN — so it can't be blocked by a network/firewall, which lets
         the guard below block a plaintext send without risking a CDN-outage lockout. --}}
    <script src="{{ asset('js/crypto-js.min.js') }}"></script>
    <script>
        (function () {
            var ENC_KEY = @json(config('app.password_enc_key'));
            var form = document.getElementById('fcLoginForm');
            var pwd  = document.getElementById('password');
            if (!form || !pwd) { return; }

            form.addEventListener('submit', function (e) {
                // Not configured / nothing to send / already encrypted → submit as-is.
                // (No key = rollout not active, so never block — no lockout.)
                if (!ENC_KEY || pwd.dataset.enc === '1' || !pwd.value) {
                    return;
                }

                // Key IS configured → encryption is required. CryptoJS is self-hosted,
                // so a missing library means a broken deploy, not a blocked CDN: block
                // the submit rather than fall back to sending the password in plaintext.
                if (typeof CryptoJS === 'undefined' || !CryptoJS.AES) {
                    e.preventDefault();
                    pwd.classList.add('is-invalid');
                    alert('Secure login could not initialize. Please refresh the page (Ctrl+F5) and try again.');
                    return;
                }

                e.preventDefault();
                var key = CryptoJS.enc.Base64.parse(ENC_KEY);
                var iv  = CryptoJS.enc.Utf8.parse('1234567890123456');
                pwd.value = CryptoJS.AES.encrypt(pwd.value, key, {
                    iv: iv, mode: CryptoJS.mode.CBC, padding: CryptoJS.pad.Pkcs7
                }).toString();
                pwd.dataset.enc = '1'; // guard against double-encryption on resubmit
                form.submit();
            });
        })();
    </script>
@endpush
