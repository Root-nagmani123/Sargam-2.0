@extends('fc.layouts.master')

@section('title', 'Reset Password - Foundation Course | Lal Bahadur Shastri National Academy of Administration')

@push('styles')
    <style>
        /* FC forgot password — UX4G (Bootstrap 5.3 class surface), page-scoped; matches fc/fc_login. */
        .fc-reset {
            --fc-navy: #004a93;
            --fc-navy-dark: #00376e;
            --fc-ink: #1f2937;
            --fc-muted: #4b5563;
            --fc-line: #d6e2f0;
            --fc-tint: #f3f7fc;
        }
        .fc-reset-card {
            max-width: 640px;
            margin: 0 auto;
            padding: var(--ds-space-4, 1.5rem);
            background: #fff;
            border: 1px solid var(--fc-line);
            border-top: 4px solid var(--fc-navy);
            border-radius: var(--ds-radius-2, .5rem);
            box-shadow: var(--ds-shadow-lg, 0 4px 12px rgba(16, 24, 40, .1));
        }
        @media (min-width: 768px) { .fc-reset-card { padding: var(--ds-space-5, 2rem) var(--ds-space-6, 3rem); } }
        .fc-reset h1 { font-size: 1.5rem; font-weight: 700; color: var(--fc-navy); margin-bottom: .35rem; }
        .fc-reset-lead { color: var(--fc-muted); font-size: .9375rem; margin-bottom: var(--ds-space-4, 1.5rem); }

        .fc-reset-step { margin: 0 0 var(--ds-space-4, 1.5rem); padding: 0; border: 0; }
        .fc-reset-step legend {
            display: flex; align-items: center; gap: .6rem;
            margin-bottom: var(--ds-space-3, 1rem); /* keeps Bootstrap's float:left legend so the divider sits above it */
            font-size: 1.05rem; font-weight: 700; color: var(--fc-ink);
        }
        .fc-reset-step__num {
            display: inline-flex; align-items: center; justify-content: center;
            width: 1.75rem; height: 1.75rem; border-radius: 50%;
            background: var(--fc-navy); color: #fff; font-size: .875rem;
        }
        .fc-reset-step.is-locked .fc-reset-step__num { background: #98a2b3; }
        .fc-reset-step.is-locked legend { color: var(--fc-muted); }
        .fc-reset-step + .fc-reset-step { padding-top: var(--ds-space-4, 1.5rem); border-top: 1px solid var(--fc-line); }

        .fc-reset .form-label { font-weight: 600; color: var(--fc-ink); margin-bottom: .35rem; }
        .fc-reset .form-control { min-height: 48px; border-color: #98a2b3; border-radius: var(--ds-radius-1, .25rem); }
        .fc-reset .form-control:focus { border-color: var(--fc-navy); box-shadow: 0 0 0 .2rem rgba(0, 74, 147, .2); }
        .fc-reset .form-control:disabled, .fc-reset .form-control[readonly] { background: #f2f4f7; }
        .fc-reset .form-text { color: var(--fc-muted); }
        .fc-reset .input-group > .form-control.has-toggle { border-right: 0; }
        .fc-reset-toggle { min-width: 48px; color: var(--fc-navy); background: #fff; border: 1px solid #98a2b3; border-left: 0; }
        .fc-reset-toggle:hover { background: var(--fc-tint); color: var(--fc-navy); }
        .fc-reset-toggle:disabled { color: #98a2b3; background: #f2f4f7; border-color: #98a2b3; opacity: 1; }

        .fc-reset-username { padding: .75rem 1rem; background: #ecfdf3; border: 1px solid #abefc6; border-radius: var(--ds-radius-1, .25rem); }
        .fc-reset-username .form-control { background: #fff; font-weight: 600; }

        .fc-reset .btn { min-height: 48px; font-weight: 600; }
        .fc-reset .btn-outline-primary {
            --bs-btn-color: var(--fc-navy); --bs-btn-border-color: var(--fc-navy);
            --bs-btn-hover-bg: var(--fc-navy); --bs-btn-hover-border-color: var(--fc-navy); --bs-btn-hover-color: #fff;
            --bs-btn-disabled-color: #027a48; --bs-btn-disabled-border-color: #027a48;
        }
        .fc-reset .fc-reset-submit {
            --bs-btn-bg: var(--fc-navy); --bs-btn-border-color: var(--fc-navy);
            --bs-btn-hover-bg: var(--fc-navy-dark); --bs-btn-hover-border-color: var(--fc-navy-dark);
            --bs-btn-active-bg: var(--fc-navy-dark); --bs-btn-active-border-color: var(--fc-navy-dark);
            --bs-btn-disabled-bg: #98a2b3; --bs-btn-disabled-border-color: #98a2b3;
            background-color: var(--bs-btn-bg); /* fc pre_header repaints .btn-primary #0d6efd */
        }
        .fc-reset .fc-reset-submit:disabled { background-color: #98a2b3; }
        .fc-reset .fc-reset-submit:not(:disabled):hover { background-color: var(--fc-navy-dark); }
        .fc-reset a { color: var(--fc-navy); }
        .fc-reset :focus-visible { outline: 3px solid #ffbf47; outline-offset: 2px; box-shadow: none; }
    </style>
@endpush

@section('content')
    <main id="content" class="fc-reset flex-grow-1 py-4 py-md-5">
        <div class="container">
            <div class="fc-reset-card">
                <h1>Reset your password</h1>
                <p class="fc-reset-lead">Verify your identity with your registered mobile number and Web Auth code. We will then send an OTP so you can set a new password.</p>

                @if (session('success'))
                    <div class="alert alert-success alert-dismissible fade show mb-4" role="status">
                        {{ session('success') }}
                        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                    </div>
                @endif

                @if ($errors->any())
                    <div class="alert alert-danger d-flex gap-2 mb-4" role="alert" id="fcResetErrors">
                        <i class="bi bi-exclamation-triangle-fill" aria-hidden="true"></i>
                        <ul class="mb-0 small ps-3">
                            @foreach ($errors->all() as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                <form method="POST" action="{{ route('fc.password.reset') }}" id="fcResetForm">
                    @csrf

                    <fieldset class="fc-reset-step" id="fcResetStep1">
                        <legend><span class="fc-reset-step__num" aria-hidden="true">1</span> Verify your identity</legend>
                        <div class="row g-3">
                            <div class="col-12">
                                <label for="mobile_number" class="form-label">Mobile number <span class="text-danger" aria-hidden="true">*</span></label>
                                <input type="tel" class="form-control @error('mobile_number') is-invalid @enderror"
                                    name="mobile_number" id="mobile_number" value="{{ old('mobile_number') }}"
                                    inputmode="numeric" pattern="[0-9]{10}" maxlength="10" autocomplete="tel-national"
                                    placeholder="10-digit mobile number" aria-describedby="mobileHelp" required>
                                <div id="mobileHelp" class="form-text">The mobile number you registered with.</div>
                            </div>
                            <div class="col-12">
                                <label for="web_auth" class="form-label">Web Auth code <span class="text-danger" aria-hidden="true">*</span></label>
                                <div class="d-flex flex-column flex-sm-row gap-2">
                                    <input type="text" class="form-control" name="web_auth" id="web_auth"
                                        autocomplete="off" placeholder="Enter your Web Auth code" required>
                                    <button type="button" class="btn btn-outline-primary px-4 flex-shrink-0 d-inline-flex align-items-center justify-content-center gap-2"
                                        id="verifyWebAuthBtn">
                                        <i class="bi bi-shield-check" aria-hidden="true"></i> <span>Verify</span>
                                    </button>
                                </div>
                            </div>
                        </div>
                    </fieldset>

                    <fieldset class="fc-reset-step is-locked" id="fcResetStep2" aria-describedby="step2Hint">
                        <legend><span class="fc-reset-step__num" aria-hidden="true">2</span> Set a new password</legend>
                        <p id="step2Hint" class="form-text mt-0 mb-3">Available after step 1 is verified.</p>
                        <div class="row g-3">
                            <!-- Username (shown after verification) -->
                            <div class="col-12 d-none" id="usernameContainer">
                                <div class="fc-reset-username">
                                    <label for="verified_username" class="form-label">Your login user name</label>
                                    <input type="text" class="form-control" id="verified_username" disabled>
                                    <div class="form-text">Keep it safe — you will need it to log in.</div>
                                </div>
                            </div>

                            <!-- OTP (required after Web Auth verify — A4 SMS) -->
                            <div class="col-12 d-none" id="otpContainer">
                                <label for="forgot_otp" class="form-label">OTP <span class="text-danger" aria-hidden="true">*</span></label>
                                <input type="text" class="form-control @error('otp') is-invalid @enderror" name="otp" id="forgot_otp"
                                    inputmode="numeric" autocomplete="one-time-code"
                                    placeholder="Enter the OTP sent to your mobile" aria-describedby="otpHelp" disabled>
                                <div id="otpHelp" class="form-text">Sent to your registered mobile number and email address.</div>
                            </div>

                            <div class="col-12">
                                <label for="new_password" class="form-label">New password <span class="text-danger" aria-hidden="true">*</span></label>
                                <div class="input-group">
                                    <input type="password" class="form-control has-toggle @error('new_password') is-invalid @enderror"
                                        placeholder="Enter new password" name="new_password" id="new_password"
                                        autocomplete="new-password" aria-describedby="pwdRules" required disabled>
                                    <button type="button" class="btn fc-reset-toggle" onclick="togglePassword('new_password', this)"
                                        aria-controls="new_password" aria-label="Show password" aria-pressed="false" disabled>
                                        <i class="bi bi-eye fs-5" aria-hidden="true"></i>
                                    </button>
                                </div>
                                {{-- Mirrors FrontPageController::resetPassword validation. --}}
                                <div id="pwdRules" class="form-text">At least 8 characters, with an uppercase letter, a lowercase letter, a number and a special character.</div>
                            </div>

                            <div class="col-12">
                                <label for="confirm_password" class="form-label">Confirm new password <span class="text-danger" aria-hidden="true">*</span></label>
                                <div class="input-group">
                                    <input type="password" class="form-control has-toggle @error('confirm_password') is-invalid @enderror"
                                        placeholder="Re-enter new password" name="confirm_password" id="confirm_password"
                                        autocomplete="new-password" required disabled>
                                    <button type="button" class="btn fc-reset-toggle" onclick="togglePassword('confirm_password', this)"
                                        aria-controls="confirm_password" aria-label="Show password" aria-pressed="false" disabled>
                                        <i class="bi bi-eye fs-5" aria-hidden="true"></i>
                                    </button>
                                </div>
                            </div>
                        </div>
                    </fieldset>

                    <button type="submit" class="btn btn-primary fc-reset-submit w-100" id="submitBtn" disabled>Reset Password</button>
                    <p class="text-center small mt-3 mb-0">
                        Remembered it? <a href="{{ route('fc.login') }}">Back to login</a>
                    </p>
                </form>
            </div>
        </div>
    </main>
@endsection

@push('scripts')
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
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

        (function () {
            const verifyBtn = document.getElementById('verifyWebAuthBtn');
            const verifyLabel = verifyBtn.querySelector('span');
            const alertOpts = { confirmButtonColor: '#004a93', confirmButtonText: 'OK' };

            function unlockStep2(userName) {
                document.getElementById('verified_username').value = userName || '';
                document.getElementById('usernameContainer').classList.remove('d-none');
                document.getElementById('otpContainer').classList.remove('d-none');

                const otp = document.getElementById('forgot_otp');
                otp.disabled = false;
                otp.required = true;

                document.getElementById('new_password').disabled = false;
                document.getElementById('confirm_password').disabled = false;
                document.querySelectorAll('.fc-reset-toggle').forEach(function (b) { b.disabled = false; });
                document.getElementById('submitBtn').disabled = false;

                // Lock the verified identity so it matches the OTP that was sent.
                document.getElementById('mobile_number').readOnly = true;
                document.getElementById('web_auth').readOnly = true;

                document.getElementById('fcResetStep2').classList.remove('is-locked');
                document.getElementById('step2Hint').textContent = 'Enter the OTP and choose your new password.';
            }

            verifyBtn.addEventListener('click', function () {
                const mobile = document.getElementById('mobile_number').value.trim();
                const auth = document.getElementById('web_auth').value.trim();

                if (!/^\d{10}$/.test(mobile) || !auth) {
                    Swal.fire(Object.assign({
                        title: 'Input Required',
                        text: 'Please enter your 10-digit mobile number and Web Auth code.',
                        icon: 'warning'
                    }, alertOpts));
                    return;
                }

                // Busy state: one click = one OTP.
                verifyBtn.disabled = true;
                verifyLabel.textContent = 'Verifying…';

                fetch(@json(route('fc.verify_web_auth')), {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': @json(csrf_token())
                        },
                        body: JSON.stringify({ mobile_number: mobile, web_auth: auth })
                    })
                    .then(function (res) {
                        // 429 carries a user-facing cool-down message; other non-2xx are server errors.
                        if (res.status === 429) {
                            return res.json().catch(function () { return {}; }).then(function (d) {
                                return { success: false, limited: true, message: d.message };
                            });
                        }
                        if (!res.ok) throw new Error('Server error ' + res.status);
                        return res.json();
                    })
                    .then(function (data) {
                        if (data.success) {
                            unlockStep2(data.user_name);
                            verifyLabel.textContent = 'Verified';
                            verifyBtn.querySelector('i').className = 'bi bi-check-circle-fill';
                            Swal.fire(Object.assign({
                                title: 'Verification Successful',
                                text: data.message || 'OTP sent. Enter OTP and set your new password.',
                                icon: 'success'
                            }, alertOpts)).then(function () { document.getElementById('forgot_otp').focus(); });
                            return;
                        }
                        verifyBtn.disabled = false;
                        verifyLabel.textContent = 'Verify';
                        Swal.fire(Object.assign({
                            title: data.limited ? 'Please wait' : 'Verification Failed',
                            // Server messages never say which of the two values was wrong.
                            text: data.message || (data.limited
                                ? 'Too many attempts. Please try again in a few minutes.'
                                : 'Invalid mobile number or Web Auth code.'),
                            icon: data.limited ? 'warning' : 'error'
                        }, alertOpts));
                    })
                    .catch(function (err) {
                        console.error('Verification error:', err);
                        verifyBtn.disabled = false;
                        verifyLabel.textContent = 'Verify';
                        Swal.fire(Object.assign({
                            title: 'Error',
                            text: 'Something went wrong. Please try again later.',
                            icon: 'error'
                        }, alertOpts));
                    });
            });
        })();
    </script>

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
