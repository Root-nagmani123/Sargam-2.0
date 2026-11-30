<style>
    /* FC site header — UX4G/GIGW: GoI strip with skip link + text size, emblem + academy identity, collapsible nav. */
    .top-header { font-size: .8125rem; }
    .top-header a { color: #fff; }
    .fc-textsize button {
        min-width: 32px;
        min-height: 32px;
        padding: 0 .4rem;
        background: transparent;
        border: 1px solid rgba(255, 255, 255, .55);
        border-radius: .25rem;
        color: #fff;
        font-weight: 600;
        line-height: 1;
    }
    .fc-textsize button:hover,
    .fc-textsize button[aria-pressed="true"] { background: #fff; color: #004a93; }
    .top-header :focus-visible,
    .header :focus-visible { outline: 3px solid #ffbf47; outline-offset: 2px; box-shadow: none; }

    .header .fc-brand img { height: 52px; width: auto; }
    @media (min-width: 992px) { .header .fc-brand img { height: 64px; } }
    @media (max-width: 400px) { .header .fc-brand-logo { height: 40px !important; } }
    .header .nav-link { display: flex; align-items: center; gap: .35rem; min-height: 44px; padding: .5rem .75rem; font-weight: 500; color: #1f2937; }
    .header .nav-link:hover { color: #004a93; }
    .header .btn-outline-primary {
        --bs-btn-color: #004a93; --bs-btn-border-color: #004a93;
        --bs-btn-hover-bg: #004a93; --bs-btn-hover-border-color: #004a93; --bs-btn-hover-color: #fff;
        --bs-btn-active-bg: #00376e; --bs-btn-active-border-color: #00376e; --bs-btn-active-color: #fff;
        min-height: 44px;
        padding-inline: 1.25rem;
        font-weight: 600;
    }
    @media (max-width: 991.98px) {
        /* mobile-responsive.css hides every .navbar-collapse !important (admin bottom tabs); restore Bootstrap collapse here. */
        .header #navbarNav.show,
        .header #navbarNav.collapsing { display: block !important; }
        .header .navbar-collapse { margin-top: .5rem; padding-top: .5rem; border-top: 1px solid #e5e7eb; }
        .header .btn-outline-primary { width: 100%; margin-bottom: .5rem; }
    }
</style>

{{-- Government of India strip (hidden below md by pre_header). --}}
<div class="top-header d-none d-md-block">
    <div class="container d-flex align-items-center justify-content-between gap-3">
        <div class="d-flex align-items-center gap-2">
            <img src="{{ asset('images/flag-of-india.svg') }}" alt="" width="30" height="20">
            <span lang="hi">भारत सरकार</span>
            <span aria-hidden="true">|</span>
            <span>Government of India</span>
        </div>
        <ul class="list-unstyled d-flex align-items-center gap-3 mb-0">
            <li><a href="#main-content" class="text-decoration-none">Skip to Main Content</a></li>
            <li class="fc-textsize d-flex gap-1" role="group" aria-label="Text size">
                <button type="button" data-fc-textsize="dec" aria-label="Decrease text size" aria-pressed="false">A-</button>
                <button type="button" data-fc-textsize="reset" aria-label="Default text size" aria-pressed="true">A</button>
                <button type="button" data-fc-textsize="inc" aria-label="Increase text size" aria-pressed="false">A+</button>
            </li>
        </ul>
    </div>
</div>

<header class="header sticky-top bg-white shadow-sm">
    <div class="container">
        <nav class="navbar navbar-expand-lg navbar-light py-1" aria-label="Main">
            <div class="container-fluid px-0">
                <a class="navbar-brand fc-brand d-flex align-items-center gap-2 me-auto" href="{{ route('frontpage.index') }}">
                    <img src="{{ asset('images/ashoka.png') }}" alt="National Emblem of India" class="fc-brand-emblem">
                    <span class="vr d-none d-sm-block" aria-hidden="true"></span>
                    <img src="https://www.lbsnaa.gov.in/admin_assets/images/logo.png"
                        alt="Lal Bahadur Shastri National Academy of Administration — home" class="fc-brand-logo img-fluid">
                </a>

                <button class="navbar-toggler border-0" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav"
                    aria-controls="navbarNav" aria-expanded="false" aria-label="Toggle navigation">
                    <span class="navbar-toggler-icon"></span>
                </button>

                <div class="collapse navbar-collapse" id="navbarNav">
                    <ul class="navbar-nav ms-auto align-items-lg-center gap-lg-1">
                        <li class="nav-item">
                            <a class="nav-link" href="https://www.lbsnaa.gov.in/menu/about-lbsnaa" target="_blank" rel="noopener">
                                About Us <i class="bi bi-box-arrow-up-right small" aria-hidden="true"></i><span class="visually-hidden">(opens in a new tab)</span>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" href="https://www.lbsnaa.gov.in/footer_menu/contact-us" target="_blank" rel="noopener">
                                Contact <i class="bi bi-box-arrow-up-right small" aria-hidden="true"></i><span class="visually-hidden">(opens in a new tab)</span>
                            </a>
                        </li>
                        <li class="nav-item ms-lg-2 mt-2 mt-lg-0">
                            @php($fcHeaderFormQuery = $fcHeaderFormQuery ?? [])
                            @if (auth()->check())
                                <a class="btn btn-outline-primary d-inline-flex align-items-center justify-content-center gap-2" href="{{ route('fc.logout', $fcHeaderFormQuery) }}">
                                    <i class="bi bi-box-arrow-right" aria-hidden="true"></i> Logout
                                </a>
                            @else
                                <a class="btn btn-outline-primary d-inline-flex align-items-center justify-content-center gap-2" href="{{ route('fc.login', $fcHeaderFormQuery) }}">
                                    <i class="bi bi-box-arrow-in-right" aria-hidden="true"></i> Login
                                </a>
                            @endif
                        </li>
                    </ul>
                </div>
            </div>
        </nav>
    </div>
</header>
