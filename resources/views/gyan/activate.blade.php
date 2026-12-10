<!DOCTYPE html>
<html lang="en" dir="ltr" data-bs-theme="light">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex,nofollow">
    <meta name="theme-color" content="#004a93">
    <title>Activate Gyan Account - Sargam | LBSNAA</title>
    <link rel="shortcut icon" type="image/x-icon" href="{{ asset('admin_assets/images/logos/favicon.ico') }}">

    {{-- Same stack as the login page (resources/views/auth/login.blade.php). --}}
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.6/dist/css/bootstrap.min.css" rel="stylesheet" crossorigin="anonymous">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Noto+Sans+Devanagari:wght@500;600&display=swap" rel="stylesheet">

    <style>
        :root {
            --primary: #004a93; --primary-hover: #003d7a; --primary-light: #e6eff8;
            --accent-saffron: #ff9933; --accent-green: #138808;
            --text-heading: #1a2332; --text-body: #4a5568; --text-muted: #6b7280;
            --border: #d8dee6; --surface: #ffffff;
        }
        * { box-sizing: border-box; }
        body {
            margin: 0; min-height: 100vh; display: flex; flex-direction: column;
            font-family: 'Inter', system-ui, sans-serif; color: var(--text-body);
            background: #0b2d55 url('{{ asset('images/carasoul/1.webp') }}') center / cover no-repeat fixed;
        }
        body::before { content: ''; position: fixed; inset: 0; background: linear-gradient(135deg, rgba(0,40,85,.82), rgba(0,74,147,.55)); z-index: 0; }
        header, main, footer { position: relative; z-index: 1; }

        .header-tricolor { height: 4px; background: linear-gradient(90deg, var(--accent-saffron) 33.33%, #fff 33.33%, #fff 66.66%, var(--accent-green) 66.66%); }
        .header-main { background: rgba(255,255,255,.97); padding: .5rem 0; box-shadow: 0 2px 12px rgba(0,0,0,.08); }
        .header-left { display: flex; align-items: center; gap: .75rem; }
        .national-emblem { height: 44px; width: auto; }
        .header-govt { display: flex; align-items: center; gap: .4rem; font-size: .8125rem; font-weight: 600; color: var(--text-heading); }
        .header-govt img { height: 14px; }

        main { flex: 1; display: flex; align-items: center; justify-content: center; padding: 2rem 1rem; }
        .login-card { background: rgba(255,255,255,.98); border-radius: 20px; box-shadow: 0 20px 60px rgba(0,0,0,.25); width: 100%; max-width: 460px; padding: 2.5rem; }
        .login-logo { text-align: center; margin-bottom: 1.5rem; }
        .login-logo img { max-width: 190px; }
        .login-logo h1 { font-size: 1.5rem; font-weight: 700; color: var(--text-heading); margin: 1rem 0 .25rem; }
        .login-logo .subtitle { font-size: .875rem; color: var(--text-muted); }

        .form-group { margin-bottom: 1.1rem; }
        .form-label-custom { display: flex; align-items: center; gap: .4rem; font-size: .875rem; font-weight: 600; color: var(--text-heading); margin-bottom: .45rem; }
        .form-label-custom i { color: var(--primary); }
        .form-control-custom { width: 100%; padding: .8rem 1rem; border: 1.5px solid var(--border); border-radius: 10px; font-size: .9375rem; color: var(--text-heading); background: var(--surface); transition: border-color .15s, box-shadow .15s; }
        .form-control-custom:focus { outline: none; border-color: var(--primary); box-shadow: 0 0 0 4px var(--primary-light); }
        .form-control-custom.is-invalid { border-color: #dc3545; }
        .password-input-group { position: relative; }
        .password-input-group .form-control-custom { padding-right: 3rem; }
        .password-toggle-btn { position: absolute; right: .5rem; top: 50%; transform: translateY(-50%); border: 0; background: none; color: var(--text-muted); padding: .25rem .5rem; }

        .captcha-box { background: #f6f8fb; border: 1px solid var(--border); border-radius: 10px; padding: .85rem; text-align: center; }
        .captcha-box img { max-height: 50px; border-radius: 8px; border: 1px solid var(--border); background: #fff; padding: 4px; }
        .captcha-box .form-control-custom { max-width: 240px; margin: .65rem auto 0; text-align: center; }

        .btn-login { width: 100%; padding: .875rem 1.5rem; background: var(--primary); color: #fff; border: 0; border-radius: 10px; font-size: .9375rem; font-weight: 600; display: flex; align-items: center; justify-content: center; gap: .5rem; transition: background .15s; }
        .btn-login:hover { background: var(--primary-hover); }
        .btn-login:disabled { opacity: .7; }

        .alert-box { display: flex; gap: .6rem; align-items: flex-start; border-radius: 10px; padding: .8rem 1rem; font-size: .875rem; margin-bottom: 1.1rem; }
        .alert-box.error { background: #fdecec; border: 1px solid #f5b5b5; color: #9b1c1c; }
        .alert-box.success { background: #e8f6ee; border: 1px solid #a6dcbc; color: #0f6b3a; }
        .security-badge { display: flex; align-items: center; justify-content: center; gap: .4rem; font-size: .75rem; color: var(--text-muted); margin-top: 1rem; }
        .help-text { font-size: .8125rem; color: var(--text-muted); text-align: center; margin-top: 1rem; }
        .help-text a { color: var(--primary); font-weight: 600; text-decoration: none; }

        footer { text-align: center; color: rgba(255,255,255,.85); font-size: .75rem; padding: 1rem; }

        @media (max-width: 575px) {
            .login-card { padding: 1.75rem 1.25rem; border-radius: 16px; }
            .login-logo img { max-width: 150px; }
            .header-govt .en { display: none; }
        }
    </style>
</head>
<body>
    <header role="banner">
        <div class="header-tricolor"></div>
        <div class="header-main">
            <div class="container">
                <div class="header-left">
                    <img src="{{ asset('admin_assets/images/logos/emblem-dark.png') }}" alt="National Emblem of India" class="national-emblem" onerror="this.style.display='none'">
                    <div class="header-govt">
                        <img src="{{ asset('images/flag-of-india.svg') }}" alt="" onerror="this.style.display='none'">
                        <span lang="hi">भारत सरकार</span>
                        <span class="en">| Government of India</span>
                    </div>
                </div>
            </div>
        </div>
    </header>

    <main role="main">
        <div class="login-card">
            <div class="login-logo">
                <img src="{{ asset('admin_assets/images/logos/logo.svg') }}" alt="Sargam - LBSNAA Portal" class="d-block mx-auto">
                <h1>Activate your Gyan account</h1>
                <p class="subtitle mb-0">Use your Sargam ERP username and password. Your Gyan account will be created with the same username and password.</p>
            </div>

            @if ($outcome)
                @php $ok = in_array($outcome['result'], ['activated', 'already_active'], true); @endphp
                <div class="alert-box {{ $ok ? 'success' : 'error' }}" role="alert">
                    <i class="bi {{ $ok ? 'bi-check-circle-fill' : 'bi-exclamation-circle-fill' }}" aria-hidden="true"></i>
                    <span>{{ $outcome['message'] }}</span>
                </div>
            @endif

            @if ($errors->any())
                <div class="alert-box error" role="alert">
                    <i class="bi bi-exclamation-circle-fill" aria-hidden="true"></i>
                    <div>@foreach ($errors->all() as $error)<div>{{ $error }}</div>@endforeach</div>
                </div>
            @endif

            @if (($outcome['result'] ?? null) !== 'activated')
            <form action="{{ route('gyan.activate.submit') }}" method="POST" id="activateForm" autocomplete="off">
                @csrf

                <div class="form-group">
                    <label for="username" class="form-label-custom">
                        <i class="bi bi-person-fill" aria-hidden="true"></i> Username <span class="text-danger">*</span>
                    </label>
                    <input type="text" id="username" name="username" value="{{ old('username') }}"
                        class="form-control-custom @error('username') is-invalid @enderror"
                        placeholder="Enter your ERP username" maxlength="64" autocapitalize="none" spellcheck="false" required autofocus>
                </div>

                <div class="form-group">
                    <label for="password" class="form-label-custom">
                        <i class="bi bi-lock-fill" aria-hidden="true"></i> Password <span class="text-danger">*</span>
                    </label>
                    <div class="password-input-group">
                        <input type="password" id="password" name="password"
                            class="form-control-custom @error('password') is-invalid @enderror"
                            placeholder="Enter your ERP password" maxlength="128" autocomplete="off" required>
                        <button type="button" class="password-toggle-btn" id="togglePassword" aria-label="Show password">
                            <i class="bi bi-eye fs-5" aria-hidden="true"></i>
                        </button>
                    </div>
                </div>

                <div class="form-group">
                    <label for="captcha" class="form-label-custom">
                        <i class="bi bi-shield-check" aria-hidden="true"></i> Verification <span class="text-danger">*</span>
                    </label>
                    <div class="captcha-box">
                        <div class="d-flex align-items-center justify-content-center gap-2 flex-wrap">
                            <img src="{{ captcha_src() }}" alt="Verification code" id="captchaImage">
                            <button type="button" class="btn btn-outline-secondary btn-sm rounded-pill px-3" id="refreshCaptcha">
                                <i class="bi bi-arrow-clockwise" aria-hidden="true"></i> Refresh
                            </button>
                        </div>
                        <input type="text" id="captcha" name="captcha"
                            class="form-control-custom @error('captcha') is-invalid @enderror"
                            placeholder="Enter the code shown" autocomplete="off" required>
                    </div>
                </div>

                <button type="submit" class="btn-login mt-1" id="activateBtn">
                    <i class="bi bi-person-check-fill" aria-hidden="true"></i> Activate
                </button>

                <div class="security-badge">
                    <i class="bi bi-shield-lock-fill" aria-hidden="true"></i>
                    <span>Your password is never shown or stored in readable form</span>
                </div>
            </form>
            @endif

            <p class="help-text">
                Forgot your password? Reset it in Sargam ERP first, then return here.<br>
                <a href="{{ url('/login') }}">Back to Sargam login</a>
            </p>
        </div>
    </main>

    <footer role="contentinfo">
        &copy; {{ date('Y') }} Lal Bahadur Shastri National Academy of Administration, Mussoorie
    </footer>

    <script>
        (function () {
            var toggle = document.getElementById('togglePassword');
            var pwd = document.getElementById('password');
            if (toggle && pwd) {
                toggle.addEventListener('click', function () {
                    var show = pwd.type === 'password';
                    pwd.type = show ? 'text' : 'password';
                    toggle.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
                    toggle.querySelector('i').className = 'bi ' + (show ? 'bi-eye-slash' : 'bi-eye') + ' fs-5';
                });
            }
            var refresh = document.getElementById('refreshCaptcha');
            if (refresh) {
                refresh.addEventListener('click', function () {
                    document.getElementById('captchaImage').src = '{{ captcha_src() }}' + '?' + Math.random();
                });
            }
            var form = document.getElementById('activateForm');
            if (form) {
                form.addEventListener('submit', function () {
                    var btn = document.getElementById('activateBtn');
                    btn.disabled = true;
                    btn.innerHTML = '<span class="spinner-border spinner-border-sm" aria-hidden="true"></span> Activating…';
                });
            }
        })();
    </script>
</body>
</html>
