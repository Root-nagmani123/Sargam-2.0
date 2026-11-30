@extends('fc.layouts.master')

@section('title', 'Foundation Course | Lal Bahadur Shastri National Academy of Administration')

@push('styles')
    <style>
        /* Choose-path page — UX4G (Bootstrap 5.3 class surface), page-scoped; matches fc/front_page. */
        .fc-path {
            --fc-navy: #004a93;
            --fc-navy-dark: #00376e;
            --fc-ink: #1f2937;
            --fc-muted: #4b5563;
            --fc-line: #d6e2f0;
            --fc-tint: #f3f7fc;
        }
        .fc-path-head { text-align: center; max-width: 46rem; margin: 0 auto var(--ds-space-5, 2rem); }
        .fc-path-head h1 { font-size: clamp(1.5rem, 2.6vw, 2rem); font-weight: 700; color: var(--fc-navy); margin-bottom: .5rem; }
        .fc-path-head p { color: var(--fc-muted); margin: 0; }
        .fc-path-h2 { font-size: 1.25rem; font-weight: 700; color: var(--fc-navy); margin-bottom: var(--ds-space-3, 1rem); }

        .fc-path-guidelines {
            background: #fff;
            border: 1px solid var(--fc-line);
            border-left: 4px solid var(--fc-navy);
            border-radius: var(--ds-radius-2, .5rem);
            padding: var(--ds-space-4, 1.5rem);
            color: var(--fc-ink);
            overflow-wrap: anywhere;
        }

        /* Admin-authored HTML inside cards/guidelines. */
        .fc-path-rich > :last-child { margin-bottom: 0; }
        .fc-path-rich img, .fc-path-rich table { max-width: 100%; }
        .fc-path-rich a { color: var(--fc-navy); text-decoration: underline; }

        .fc-path-option {
            --accent: var(--fc-navy);
            --accent-dark: var(--fc-navy-dark);
            --accent-soft: #e6eef7;
            display: flex;
            flex-direction: column;
            width: 100%;
            background: #fff;
            border: 1px solid var(--fc-line);
            border-top: 4px solid var(--accent);
            border-radius: var(--ds-radius-2, .5rem);
            box-shadow: var(--ds-shadow, 0 1px 3px rgba(16, 24, 40, .08));
        }
        /* White-on-fill contrast: #15803d 5.02:1, #c2410c 5.18:1, #004a93 8.75:1 (WCAG AA ≥ 4.5). */
        .fc-path-option--register { --accent: #15803d; --accent-dark: #166534; --accent-soft: #e8f5ec; }
        .fc-path-option--exemption { --accent: #c2410c; --accent-dark: #9a3412; --accent-soft: #fdeee5; }
        .fc-path-option__body { flex: 1; padding: var(--ds-space-4, 1.5rem); }
        .fc-path-option__icon {
            display: inline-flex; align-items: center; justify-content: center;
            width: 3.25rem; height: 3.25rem; margin-bottom: var(--ds-space-3, 1rem);
            border-radius: 50%; background: var(--accent-soft); color: var(--accent); font-size: 1.5rem;
        }
        .fc-path-option h3 { font-size: 1.15rem; font-weight: 700; color: var(--fc-ink); margin-bottom: .75rem; }
        .fc-path-option .fc-path-rich { font-size: .9375rem; color: var(--fc-muted); }
        .fc-path-option__foot { padding: 0 var(--ds-space-4, 1.5rem) var(--ds-space-4, 1.5rem); }
        .fc-path-option .btn-accent {
            --bs-btn-color: #fff; --bs-btn-bg: var(--accent); --bs-btn-border-color: var(--accent);
            --bs-btn-hover-color: #fff; --bs-btn-hover-bg: var(--accent-dark); --bs-btn-hover-border-color: var(--accent-dark);
            --bs-btn-active-color: #fff; --bs-btn-active-bg: var(--accent-dark); --bs-btn-active-border-color: var(--accent-dark);
        }
        .fc-path-option .btn { min-height: 48px; font-weight: 600; }
        .fc-path-option .btn:disabled { color: #374151; background: #e5e7eb; border-color: #d1d5db; opacity: 1; }

        .fc-path-faq .accordion-item { border: 1px solid var(--fc-line); border-radius: var(--ds-radius-2, .5rem); margin-bottom: .5rem; overflow: hidden; }
        .fc-path-faq .accordion-button { min-height: 48px; font-weight: 600; color: var(--fc-ink); background: #fff; }
        .fc-path-faq .accordion-button:not(.collapsed) { color: var(--fc-navy); background: var(--fc-tint); }
        .fc-path-faq .accordion-button > * { margin: 0; }
        .fc-path .btn-outline-primary {
            --bs-btn-color: var(--fc-navy); --bs-btn-border-color: var(--fc-navy);
            --bs-btn-hover-bg: var(--fc-navy); --bs-btn-hover-border-color: var(--fc-navy); --bs-btn-hover-color: #fff;
            min-height: 44px; font-weight: 600;
        }
        .fc-path :focus-visible { outline: 3px solid #ffbf47; outline-offset: 2px; box-shadow: none; }
    </style>
@endpush

@section('content')
    <main id="content" class="fc-path flex-grow-1 py-4 py-md-5">
        <div class="container">
            <header class="fc-path-head">
                <h1>Registration &amp; Exemption</h1>
                <p>Read the guidelines below, then choose the option that matches your current status.</p>
            </header>

            @if (filled($pathPage?->guidelines))
                <section class="mb-5" aria-labelledby="path-guidelines-heading">
                    <h2 id="path-guidelines-heading" class="fc-path-h2">Guidelines for Registration &amp; Exemption</h2>
                    <div class="fc-path-guidelines fc-path-rich path-card-content">
                        {!! $pathPage->guidelines !!}
                    </div>
                </section>
            @endif

            <section class="mb-5" aria-labelledby="path-options-heading">
                <h2 id="path-options-heading" class="fc-path-h2">How would you like to proceed?</h2>
                <div class="row row-cols-1 row-cols-lg-3 g-4">
                    <div class="col d-flex">
                        <article class="fc-path-option fc-path-option--register" aria-labelledby="path-register-heading">
                            <div class="fc-path-option__body">
                                <span class="fc-path-option__icon" aria-hidden="true"><i class="bi bi-person-plus-fill"></i></span>
                                <h3 id="path-register-heading">Register for Foundation Course</h3>
                                <div class="fc-path-rich path-card-content">{!! $pathPage?->register_course ?? '' !!}</div>
                            </div>
                            <div class="fc-path-option__foot">
                                @if ($showRegistration)
                                    <a href="{{ route('verify.authindex', $intentQuery ?? []) }}" class="btn btn-accent w-100 d-inline-flex align-items-center justify-content-center gap-2">
                                        Start Registration <i class="bi bi-arrow-right" aria-hidden="true"></i>
                                    </a>
                                @else
                                    <button type="button" class="btn w-100" disabled>Registration Closed</button>
                                @endif
                            </div>
                        </article>
                    </div>

                    <div class="col d-flex">
                        <article class="fc-path-option fc-path-option--exemption" aria-labelledby="path-exemption-heading">
                            <div class="fc-path-option__body">
                                <span class="fc-path-option__icon" aria-hidden="true"><i class="bi bi-file-earmark-text-fill"></i></span>
                                <h3 id="path-exemption-heading">Apply for Exemption</h3>
                                <div class="fc-path-rich path-card-content">{!! $pathPage?->apply_exemption ?? '' !!}</div>
                            </div>
                            <div class="fc-path-option__foot">
                                @if ($showExemption)
                                    <a href="{{ route('fc.exemption_category.index', $intentQuery ?? []) }}" class="btn btn-accent w-100 d-inline-flex align-items-center justify-content-center gap-2">
                                        Apply for Exemption <i class="bi bi-arrow-right" aria-hidden="true"></i>
                                    </a>
                                @else
                                    <button type="button" class="btn w-100" disabled>Exemption Closed</button>
                                @endif
                            </div>
                        </article>
                    </div>

                    <div class="col d-flex">
                        <article class="fc-path-option" aria-labelledby="path-login-heading">
                            <div class="fc-path-option__body">
                                <span class="fc-path-option__icon" aria-hidden="true"><i class="bi bi-box-arrow-in-right"></i></span>
                                <h3 id="path-login-heading">Login</h3>
                                <div class="fc-path-rich path-card-content">{!! $pathPage?->already_registered ?? '' !!}</div>
                            </div>
                            <div class="fc-path-option__foot">
                                <a href="{{ route('fc.login', $intentQuery ?? []) }}" class="btn btn-accent w-100 d-inline-flex align-items-center justify-content-center gap-2">
                                    Login to Dashboard <i class="bi bi-arrow-right" aria-hidden="true"></i>
                                </a>
                            </div>
                        </article>
                    </div>
                </div>
            </section>

            <section aria-labelledby="path-faq-heading">
                <div class="d-flex flex-column flex-md-row align-items-md-center justify-content-md-between gap-3 mb-3">
                    <div>
                        <h2 id="path-faq-heading" class="fc-path-h2 mb-1">Frequently Asked Questions</h2>
                        <p class="text-body-secondary small mb-0">Find your query in this list of frequently asked questions.</p>
                    </div>
                    <a href="{{ route('fc.faqs.all') }}" class="btn btn-outline-primary px-3 align-self-start align-self-md-center">
                        View All FAQs
                    </a>
                </div>

                @if ($pathPage?->faqs && $pathPage->faqs->count())
                    <div class="accordion fc-path-faq" id="faqAccordion">
                        @foreach ($pathPage->faqs as $index => $faq)
                            <div class="accordion-item">
                                <h3 class="accordion-header m-0" id="heading{{ $index }}">
                                    <button class="accordion-button collapsed shadow-none" type="button"
                                        data-bs-toggle="collapse" data-bs-target="#collapse{{ $index }}"
                                        aria-expanded="false" aria-controls="collapse{{ $index }}">
                                        {!! $faq->header !!}
                                    </button>
                                </h3>
                                <div id="collapse{{ $index }}" class="accordion-collapse collapse"
                                    aria-labelledby="heading{{ $index }}" data-bs-parent="#faqAccordion">
                                    <div class="accordion-body pt-0 small fc-path-rich">
                                        {!! $faq->content !!}
                                    </div>
                                </div>
                            </div>
                        @endforeach
                    </div>
                @else
                    <p class="text-body-secondary small mb-0">No FAQs available at the moment.</p>
                @endif
            </section>
        </div>
    </main>
@endsection

@push('scripts')
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>

    @if (session('warning'))
        <script>
            Swal.fire({
                title: 'Warning',
                text: @json(session('warning')),
                icon: 'warning',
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
