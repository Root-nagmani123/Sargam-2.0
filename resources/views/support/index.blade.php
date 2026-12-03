{{-- Public Support page: signed-in users see it inside the app layout, visitors get the same
     light shell as the Privacy Policy. --}}
@extends(auth()->check() ? 'admin.layouts.master' : 'privacy_policy.guest')
@section('title', 'Support')

@push('styles')
<style>
    .sp-card { padding: var(--ds-space-4); margin-bottom: var(--ds-space-3); }
    .sp-title { display: flex; align-items: center; gap: .75rem; font-size: 1rem; font-weight: 500; color: var(--ds-ink); margin-bottom: var(--ds-space-3); }
    .sp-badge { width: 2.375rem; height: 2.375rem; border-radius: .625rem; background: rgba(var(--bs-primary-rgb), .1); color: var(--ds-primary); display: inline-flex; align-items: center; justify-content: center; flex-shrink: 0; font-size: 1.125rem; }
    .sp-lead { font-size: .875rem; color: var(--ds-ink-muted); margin-bottom: var(--ds-space-3); }
    .sp-contacts { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: .75rem; }
    .sp-contact { display: flex; gap: .75rem; align-items: flex-start; background: var(--ds-canvas); border: 1px solid var(--ds-line); border-radius: .625rem; padding: .875rem 1rem; }
    .sp-contact > i { color: var(--ds-primary); font-size: 1.125rem; line-height: 1.4; }
    .sp-label { font-size: .75rem; font-weight: 600; color: var(--ds-ink-muted); text-transform: uppercase; letter-spacing: .04em; margin: 0; }
    .sp-value { font-size: 1rem; font-weight: 600; color: var(--ds-ink); margin: .125rem 0 0; }
    .sp-value a { text-decoration: none; }
    .sp-value a:hover { text-decoration: underline; }
    .sp-hint { display: inline-flex; align-items: center; gap: .375rem; font-size: .8125rem; color: var(--ds-ink-muted); margin: .25rem 0 0; }
    .sp-split { display: grid; grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap: var(--ds-space-3); margin-bottom: var(--ds-space-3); }
    .sp-split > .sp-card { margin-bottom: 0; }
    .sp-email { font-size: 1rem; font-weight: 600; color: var(--ds-ink); margin: 0 0 .5rem; word-break: break-word; }
    .sp-muted { font-size: .875rem; color: var(--ds-ink-muted); margin: 0; }
    .sp-address { font-style: normal; font-size: .9375rem; line-height: 1.7; color: var(--ds-ink); margin: 0; }
    .sp-tiles { display: grid; grid-template-columns: repeat(auto-fit, minmax(260px, 1fr)); gap: var(--ds-space-3); }
    .sp-tile { display: flex; align-items: center; gap: .875rem; background: #fff; border: 1px solid var(--ds-line); border-radius: var(--ds-radius-1); padding: 1rem 1.125rem; text-decoration: none; color: var(--ds-ink); transition: border-color .15s, box-shadow .15s; }
    .sp-tile:hover, .sp-tile:focus-visible { border-color: var(--ds-primary); box-shadow: 0 4px 14px rgba(var(--bs-primary-rgb), .1); color: var(--ds-ink); }
    .sp-tile strong { display: block; font-size: .9375rem; font-weight: 500; }
    .sp-tile .sp-sub { display: block; font-size: .8125rem; color: var(--ds-ink-muted); }
    .sp-tile .sp-go { margin-left: auto; color: var(--ds-primary); }
    @media (max-width: 600px) { .sp-contacts { grid-template-columns: 1fr; } }
</style>
@endpush

@section('content')
<div class="container-fluid sp-page">
    <x-breadcrum title="Support – SARGAM 2.0" :items="[
        ['label' => 'Home', 'url' => url('/')],
        ['label' => 'Support'],
    ]" />

    <p class="sp-lead">Contact the Lal Bahadur Shastri National Academy of Administration for help with SARGAM 2.0.</p>

    <section class="ds-card sp-card" aria-labelledby="spContactTitle">
        <h2 class="sp-title" id="spContactTitle">
            <span class="sp-badge"><i class="bi bi-telephone" aria-hidden="true"></i></span>External Communication with Academy
        </h2>
        <div class="sp-contacts">
            <div class="sp-contact">
                <i class="bi bi-telephone" aria-hidden="true"></i>
                <div>
                    <p class="sp-label">EPABX</p>
                    <p class="sp-value"><a href="tel:+911352222000">0135-2222000</a></p>
                    <p class="sp-hint"><i class="bi bi-clock" aria-hidden="true"></i>Available 24 × 7</p>
                </div>
            </div>
            <div class="sp-contact">
                <i class="bi bi-telephone" aria-hidden="true"></i>
                <div>
                    <p class="sp-label">Phone</p>
                    <p class="sp-value"><a href="tel:+911352222346">0135-2222346</a></p>
                    <p class="sp-hint"><i class="bi bi-clock" aria-hidden="true"></i>Mon–Fri, 9:00 AM – 5:30 PM</p>
                </div>
            </div>
            <div class="sp-contact">
                <i class="bi bi-printer" aria-hidden="true"></i>
                <div>
                    <p class="sp-label">Fax No.</p>
                    <p class="sp-value">0135-2632350<br>0135-2632720</p>
                </div>
            </div>
            <div class="sp-contact">
                <i class="bi bi-printer" aria-hidden="true"></i>
                <div>
                    <p class="sp-label">Director's Office Fax No.</p>
                    <p class="sp-value">0135-2632369</p>
                </div>
            </div>
        </div>
    </section>

    <div class="sp-split">
        <section class="ds-card sp-card" aria-labelledby="spEmailTitle">
            <h2 class="sp-title" id="spEmailTitle">
                <span class="sp-badge"><i class="bi bi-envelope" aria-hidden="true"></i></span>E-mail
            </h2>
            <p class="sp-email">support[dot]lbsnaa[at]lbsnaa[dot]gov[dot]in</p>
            <p class="sp-muted">For a SARGAM 2.0 login or account issue, please mention your User ID and the screen or module you need help with.</p>
        </section>
        <section class="ds-card sp-card" aria-labelledby="spAddressTitle">
            <h2 class="sp-title" id="spAddressTitle">
                <span class="sp-badge"><i class="bi bi-geo-alt" aria-hidden="true"></i></span>Postal Address
            </h2>
            <address class="sp-address">
                Lal Bahadur Shastri National Academy of Administration,<br>
                Mussoorie – 248179 (Uttarakhand)
            </address>
        </section>
    </div>

    <div class="sp-tiles">
        <a class="sp-tile" href="{{ route('privacy-policy') }}">
            <span class="sp-badge"><i class="bi bi-shield-check" aria-hidden="true"></i></span>
            <span><strong>Privacy Policy</strong><span class="sp-sub">How SARGAM 2.0 handles your personal information</span></span>
            <i class="bi bi-arrow-right sp-go" aria-hidden="true"></i>
        </a>
        <a class="sp-tile" href="{{ route('account-deletion.index') }}">
            <span class="sp-badge"><i class="bi bi-person-x" aria-hidden="true"></i></span>
            <span><strong>Delete Account</strong><span class="sp-sub">Request deletion of your SARGAM 2.0 account</span></span>
            <i class="bi bi-arrow-right sp-go" aria-hidden="true"></i>
        </a>
    </div>
</div>
@endsection
