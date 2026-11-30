@extends('fc.layouts.master')

@section('title', 'Verify Registration - Foundation Course | Lal Bahadur Shastri National Academy of Administration')

@push('styles')
    <style>
        /* FC registration OTP — UX4G (Bootstrap 5.3 class surface), page-scoped; matches fc/forgot_password. */
        .fc-otp {
            --fc-navy: #004a93;
            --fc-navy-dark: #00376e;
            --fc-ink: #1f2937;
            --fc-muted: #4b5563;
            --fc-line: #d6e2f0;
            --fc-tint: #f3f7fc;
        }
        .fc-otp-card {
            max-width: 640px;
            margin: 0 auto;
            padding: var(--ds-space-4, 1.5rem);
            background: #fff;
            border: 1px solid var(--fc-line);
            border-top: 4px solid var(--fc-navy);
            border-radius: var(--ds-radius-2, .5rem);
            box-shadow: var(--ds-shadow-lg, 0 4px 12px rgba(16, 24, 40, .1));
        }
        @media (min-width: 768px) { .fc-otp-card { padding: var(--ds-space-5, 2rem) var(--ds-space-6, 3rem); } }
        .fc-otp h1 { font-size: 1.5rem; font-weight: 700; color: var(--fc-navy); margin-bottom: .35rem; }
        .fc-otp-lead { color: var(--fc-muted); font-size: .9375rem; margin-bottom: var(--ds-space-4, 1.5rem); }

        .fc-otp-step { margin: 0 0 var(--ds-space-4, 1.5rem); padding: 0; border: 0; }
        .fc-otp-step + .fc-otp-step { padding-top: var(--ds-space-4, 1.5rem); border-top: 1px solid var(--fc-line); }
        .fc-otp-step legend { display: flex; align-items: center; gap: .6rem; margin-bottom: var(--ds-space-3, 1rem); font-size: 1.05rem; font-weight: 700; color: var(--fc-ink); }
        .fc-otp-step__num {
            display: inline-flex; align-items: center; justify-content: center;
            width: 1.75rem; height: 1.75rem; border-radius: 50%;
            background: var(--fc-navy); color: #fff; font-size: .875rem;
        }

        .fc-otp .form-label { font-weight: 600; color: var(--fc-ink); margin-bottom: .35rem; }
        .fc-otp .form-control { min-height: 48px; border-color: #98a2b3; border-radius: var(--ds-radius-1, .25rem); }
        .fc-otp .form-control:focus { border-color: var(--fc-navy); box-shadow: 0 0 0 .2rem rgba(0, 74, 147, .2); }
        .fc-otp .form-text { color: var(--fc-muted); }

        .fc-otp-captcha { display: flex; flex-wrap: wrap; align-items: center; gap: .75rem; padding: var(--ds-space-3, 1rem); background: var(--fc-tint); border: 1px solid var(--fc-line); border-radius: var(--ds-radius-2, .5rem); }
        .fc-otp-captcha img { max-height: 52px; background: #fff; border: 1px solid var(--fc-line); border-radius: var(--ds-radius-1, .25rem); padding: .25rem; }
        .fc-otp-captcha .form-control { flex: 1 1 10rem; }

        .fc-otp .btn { min-height: 48px; font-weight: 600; }
        .fc-otp-captcha .btn { min-height: 44px; }
        .fc-otp .btn-outline-primary {
            --bs-btn-color: var(--fc-navy); --bs-btn-border-color: var(--fc-navy);
            --bs-btn-hover-bg: var(--fc-navy); --bs-btn-hover-border-color: var(--fc-navy); --bs-btn-hover-color: #fff;
            --bs-btn-disabled-color: #475467; --bs-btn-disabled-border-color: #98a2b3;
        }
        .fc-otp .fc-otp-submit {
            --bs-btn-bg: var(--fc-navy); --bs-btn-border-color: var(--fc-navy);
            --bs-btn-hover-bg: var(--fc-navy-dark); --bs-btn-hover-border-color: var(--fc-navy-dark);
            --bs-btn-active-bg: var(--fc-navy-dark); --bs-btn-active-border-color: var(--fc-navy-dark);
            background-color: var(--bs-btn-bg); /* fc pre_header repaints .btn-primary #0d6efd */
        }
        .fc-otp .fc-otp-submit:hover, .fc-otp .fc-otp-submit:active { background-color: var(--fc-navy-dark); }
        .fc-otp a { color: var(--fc-navy); }
        .fc-otp :focus-visible { outline: 3px solid #ffbf47; outline-offset: 2px; box-shadow: none; }
    </style>
@endpush

@section('content')
    <main id="content" class="fc-otp flex-grow-1 py-4 py-md-5">
        <div class="container">
            <div class="fc-otp-card">
                <h1>Verify to start registration</h1>
                <p class="fc-otp-lead">Confirm your details with an OTP before you create your login credentials. Fields marked <span class="text-danger" aria-hidden="true">*</span><span class="visually-hidden">with an asterisk</span> are required.</p>

                @if ($errors->any())
                    <div class="alert alert-danger d-flex gap-2 mb-4" role="alert" id="fcOtpErrors">
                        <i class="bi bi-exclamation-triangle-fill" aria-hidden="true"></i>
                        <ul class="mb-0 small ps-3">
                            @foreach ($errors->all() as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                <form method="POST" action="{{ route('registration.verify') }}" autocomplete="off" id="fcOtpForm">
                    @csrf

                    <fieldset class="fc-otp-step">
                        <legend><span class="fc-otp-step__num" aria-hidden="true">1</span> Your details</legend>
                        <div class="row g-3">
                            <div class="col-12">
                                <label for="reg_mobile" class="form-label">Mobile number <span class="text-danger" aria-hidden="true">*</span></label>
                                <input type="tel" class="form-control @error('reg_mobile') is-invalid @enderror"
                                    id="reg_mobile" name="reg_mobile" value="{{ old('reg_mobile') }}"
                                    inputmode="numeric" pattern="[0-9]{10}" maxlength="10" autocomplete="off"
                                    placeholder="10-digit registered mobile number" required>
                            </div>
                            <div class="col-12">
                                <label for="reg_web_code" class="form-label">Web Code <span class="text-danger" aria-hidden="true">*</span></label>
                                <input type="text" class="form-control @error('reg_web_code') is-invalid @enderror @error('web_auth') is-invalid @enderror"
                                    id="reg_web_code" name="reg_web_code" placeholder="Enter your Web Code"
                                    aria-describedby="webCodeHelp" required autocomplete="off" data-lpignore="true" data-1p-ignore>
                                <div id="webCodeHelp" class="form-text">Sent to your registered mobile number / email.</div>
                            </div>
                        </div>
                    </fieldset>

                    <fieldset class="fc-otp-step">
                        <legend><span class="fc-otp-step__num" aria-hidden="true">2</span> One-time password</legend>
                        <label for="reg_otp" class="form-label">OTP <span class="text-danger" aria-hidden="true">*</span></label>
                        <div class="d-flex flex-column flex-sm-row gap-2">
                            <input type="text" class="form-control @error('otp') is-invalid @enderror" placeholder="6-digit OTP"
                                name="otp" id="reg_otp" required maxlength="6" pattern="[0-9]{6}" inputmode="numeric"
                                autocomplete="one-time-code" aria-describedby="otpHelp">
                            <button type="button" class="btn btn-outline-primary px-4 flex-shrink-0 d-inline-flex align-items-center justify-content-center gap-2" id="sendRegOtpBtn">
                                <i class="bi bi-send" aria-hidden="true"></i> <span>Send OTP</span>
                            </button>
                        </div>
                        <div id="otpHelp" class="form-text" aria-live="polite">Enter your details above, then press Send OTP. It goes to your registered mobile number and email address.</div>
                    </fieldset>

                    <fieldset class="fc-otp-step">
                        <legend><span class="fc-otp-step__num" aria-hidden="true">3</span> Verify &amp; continue</legend>
                        <label for="captcha" class="form-label">Verification code <span class="text-danger" aria-hidden="true">*</span></label>
                        <div class="fc-otp-captcha">
                            <img src="{{ captcha_src() }}" alt="Captcha image — type the characters shown" id="captchaImage">
                            <button type="button" class="btn btn-outline-primary d-inline-flex align-items-center gap-1" onclick="refreshCaptcha()" id="reload-registration">
                                <i class="bi bi-arrow-clockwise" aria-hidden="true"></i> New code
                            </button>
                            <input type="text" class="form-control @error('captcha') is-invalid @enderror" name="captcha" id="captcha"
                                placeholder="Enter the code shown" autocomplete="off" required>
                        </div>
                    </fieldset>

                    <button class="btn btn-primary fc-otp-submit w-100 d-inline-flex align-items-center justify-content-center gap-2" type="submit">
                        <i class="bi bi-shield-check" aria-hidden="true"></i> Verify &amp; Continue
                    </button>
                    <p class="text-center small mt-3 mb-0">
                        Already created your credentials? <a href="{{ route('fc.login') }}">Login here</a>
                    </p>
                </form>
            </div>
        </div>
    </main>
@endsection

@push('scripts')
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <script>
        function refreshCaptcha() {
            document.getElementById('captchaImage').src = @json(captcha_src()) + '?' + Math.random();
        }

        (function () {
            const btn = document.getElementById('sendRegOtpBtn');
            if (!btn) return;
            const label = btn.querySelector('span');
            const help = document.getElementById('otpHelp');
            const RESEND_SECONDS = 30; // UI pacing only; the server enforces the real send limits.

            function cooldown() {
                let left = RESEND_SECONDS;
                btn.disabled = true;
                const tick = function () {
                    if (left <= 0) {
                        btn.disabled = false;
                        label.textContent = 'Resend OTP';
                        return;
                    }
                    label.textContent = 'Resend in ' + left + 's';
                    left -= 1;
                    setTimeout(tick, 1000);
                };
                tick();
            }

            btn.addEventListener('click', async function () {
                const mobile = document.getElementById('reg_mobile').value.trim();
                const webCode = document.getElementById('reg_web_code').value.trim();
                if (!/^\d{10}$/.test(mobile) || !webCode) {
                    Swal.fire({ icon: 'warning', title: 'Required', text: 'Enter your 10-digit mobile number and Web Code first.', confirmButtonColor: '#004a93' });
                    return;
                }
                btn.disabled = true;
                label.textContent = 'Sending…';
                let sent = false;
                try {
                    const res = await fetch(@json(route('registration.send_otp')), {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'X-CSRF-TOKEN': @json(csrf_token()),
                            'Accept': 'application/json',
                        },
                        body: JSON.stringify({ reg_mobile: mobile, reg_web_code: webCode }),
                    });
                    const data = await res.json();
                    sent = !!data.success;
                    if (sent) {
                        help.textContent = 'OTP sent to your registered mobile number and email address.'
                            + (data.validity_minutes ? ' It is valid for ' + data.validity_minutes + ' minutes.' : '');
                    }
                    await Swal.fire({
                        icon: sent ? 'success' : (res.status === 429 ? 'warning' : 'error'),
                        title: sent ? 'OTP Sent' : (res.status === 429 ? 'Please wait' : 'Failed'),
                        text: data.message || 'Unable to send OTP.',
                        confirmButtonColor: '#004a93',
                    });
                } catch (e) {
                    await Swal.fire({ icon: 'error', title: 'Failed', text: 'Unable to send OTP.', confirmButtonColor: '#004a93' });
                }
                if (sent) {
                    cooldown();
                    document.getElementById('reg_otp').focus();
                } else {
                    btn.disabled = false;
                    label.textContent = 'Send OTP';
                }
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
