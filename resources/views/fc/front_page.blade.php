@extends('fc.layouts.master')

@section('title', 'Foundation Course | Lal Bahadur Shastri National Academy of Administration')

@push('styles')
    <style>
        /* Foundation Course landing — UX4G (Bootstrap 5.3 class surface), page-scoped. */
        .fc-landing {
            --fc-navy: #004a93;
            --fc-navy-dark: #00376e;
            --fc-ink: #1f2937;
            --fc-muted: #4b5563;
            --fc-line: #d6e2f0;
            --fc-tint: #f3f7fc;
        }
        .fc-landing-card {
            max-width: 1120px;
            margin: 0 auto;
            background: #fff;
            border: 1px solid var(--fc-line);
            border-top: 4px solid var(--fc-navy);
            border-radius: var(--ds-radius-2, .5rem);
            box-shadow: var(--ds-shadow, 0 1px 3px rgba(16, 24, 40, .08));
            padding: var(--ds-space-4, 1.5rem);
        }
        @media (min-width: 768px) {
            .fc-landing-card { padding: var(--ds-space-5, 2rem) var(--ds-space-6, 3rem); }
        }

        /* Bilingual masthead (GIGW: Hindi + English). */
        .fc-landing-hero { text-align: center; padding-bottom: var(--ds-space-4, 1.5rem); border-bottom: 1px solid var(--fc-line); }
        .fc-landing-hero img { height: 80px; width: auto; }
        .fc-landing-academy-hi { font-size: clamp(1.1rem, 2vw, 1.4rem); font-weight: 700; color: var(--fc-ink); line-height: 1.5; margin: var(--ds-space-3, 1rem) 0 0; }
        .fc-landing-academy-en { font-size: clamp(1rem, 1.7vw, 1.2rem); font-weight: 600; color: var(--fc-ink); margin: 0; }
        .fc-landing-place { font-size: .95rem; color: var(--fc-muted); margin: .15rem 0 0; }
        .fc-landing-title { font-size: clamp(1.35rem, 2.4vw, 1.85rem); font-weight: 700; color: var(--fc-navy); line-height: 1.3; margin: var(--ds-space-3, 1rem) 0 0; }
        .fc-landing sup { font-size: .62em; }

        /* Key dates — label/value pairs as a description list. */
        .fc-landing-facts { display: grid; gap: var(--ds-space-3, 1rem); margin: var(--ds-space-4, 1.5rem) 0 0; }
        @media (min-width: 768px) { .fc-landing-facts { grid-template-columns: 1fr 1fr; } }
        .fc-landing-fact { position: relative; min-height: 5rem; padding: var(--ds-space-3, 1rem) var(--ds-space-3, 1rem) var(--ds-space-3, 1rem) 5rem; background: var(--fc-tint); border: 1px solid var(--fc-line); border-radius: var(--ds-radius-2, .5rem); }
        .fc-landing-fact dt { font-size: 1rem; font-weight: 700; color: var(--fc-navy); margin-bottom: .25rem; }
        .fc-landing-fact dd { font-size: 1.05rem; color: var(--fc-ink); margin: 0; }
        .fc-landing-fact__icon { position: absolute; left: var(--ds-space-3, 1rem); top: 50%; transform: translateY(-50%); display: inline-flex; align-items: center; justify-content: center; width: 3rem; height: 3rem; border-radius: 50%; background: #fff; border: 1px solid var(--fc-line); color: var(--fc-navy); font-size: 1.35rem; }

        /* Important updates — admin-authored HTML, so only its frame is styled. */
        .fc-landing-updates { margin-top: var(--ds-space-4, 1.5rem); padding: var(--ds-space-3, 1rem) var(--ds-space-4, 1.5rem); background: #fff; border: 1px solid var(--fc-line); border-left: 4px solid var(--fc-navy); border-radius: var(--ds-radius-2, .5rem); color: var(--fc-ink); overflow-wrap: anywhere; }
        .fc-landing-updates img, .fc-landing-updates table { max-width: 100%; }
        .fc-landing-updates a { color: var(--fc-navy); text-decoration: underline; }

        .fc-landing-sign { margin-top: var(--ds-space-5, 2rem); text-align: right; color: var(--fc-muted); font-size: .95rem; line-height: 1.6; }
        .fc-landing-sign img { height: 50px; width: auto; margin-bottom: .5rem; }
        .fc-landing-sign__name { color: var(--fc-ink); font-weight: 600; }

        .fc-landing-cta { margin-top: var(--ds-space-5, 2rem); padding-top: var(--ds-space-4, 1.5rem); border-top: 1px solid var(--fc-line); text-align: center; }
        /* fc pre_header repaints every .btn-primary #0d6efd, so the brand fill is restated here. */
        .fc-landing .fc-landing-cta .btn-primary {
            --bs-btn-bg: var(--fc-navy); --bs-btn-border-color: var(--fc-navy);
            --bs-btn-hover-bg: var(--fc-navy-dark); --bs-btn-hover-border-color: var(--fc-navy-dark);
            --bs-btn-active-bg: var(--fc-navy-dark); --bs-btn-active-border-color: var(--fc-navy-dark);
            background-color: var(--bs-btn-bg);
            min-height: 48px;
            padding-inline: var(--ds-space-5, 2rem);
            font-weight: 600;
        }
        .fc-landing .fc-landing-cta .btn-primary:hover,
        .fc-landing .fc-landing-cta .btn-primary:active { background-color: var(--fc-navy-dark); }
        .fc-landing .fc-landing-cta .btn-primary:focus-visible { outline: 3px solid #ffbf47; outline-offset: 2px; box-shadow: none; }
        @media (max-width: 575.98px) { .fc-landing .fc-landing-cta .btn-primary { width: 100%; } }
    </style>
@endpush

@section('content')
    @php
        // Display-only: raise the ordinal suffix, e.g. "June 27th, 2026" -> "June 27<sup>th</sup>, 2026",
        // inside a machine-readable <time>. Does not change stored data.
        $supOrdinalDate = function ($date) {
            if (empty($date)) {
                return '—';
            }
            $label = preg_replace('/(\d+)(st|nd|rd|th)\b/i', '$1<sup>$2</sup>', $date->format('F jS, Y'));

            return '<time datetime="' . $date->format('Y-m-d') . '">' . $label . '</time>';
        };
    @endphp

    <main id="content" class="fc-landing flex-grow-1 py-4 py-md-5">
        <div class="container">
            <article class="fc-landing-card" aria-labelledby="fcLandingTitle">
                <header class="fc-landing-hero">
                    <img src="{{ asset('images/lbsnaa_logo.jpg') }}" alt="LBSNAA logo">
                    <p class="fc-landing-academy-hi" lang="hi">लाल बहादुर शास्त्री राष्ट्रीय प्रशासन अकादमी</p>
                    <p class="fc-landing-academy-en">Lal Bahadur Shastri National Academy of Administration</p>
                    <p class="fc-landing-place"><span lang="hi">मसूरी, उत्तराखंड</span> · Mussoorie, Uttarakhand</p>
                    {{-- Course Title from Landing Page Admin (may carry <sup> ordinal markup). --}}
                    <h1 id="fcLandingTitle" class="fc-landing-title">
                        {!! isset($data) && ! empty($data->course_title) ? $data->course_title : 'Foundation Course' !!}
                    </h1>
                </header>

                <section aria-labelledby="fcLandingDates">
                    <h2 id="fcLandingDates" class="visually-hidden">Key dates</h2>
                    <dl class="fc-landing-facts">
                        <div class="fc-landing-fact">
                            <dt>
                                <span class="fc-landing-fact__icon" aria-hidden="true"><i class="bi bi-calendar-event"></i></span>
                                Course Duration
                            </dt>
                            <dd>
                                {!! $supOrdinalDate($pathPage?->course_start_date) !!}
                                <span aria-hidden="true">–</span><span class="visually-hidden">to</span>
                                {!! $supOrdinalDate($pathPage?->course_end_date) !!}
                            </dd>
                        </div>
                        <div class="fc-landing-fact">
                            <dt>
                                <span class="fc-landing-fact__icon" aria-hidden="true"><i class="bi bi-laptop"></i></span>
                                Online Registration
                            </dt>
                            <dd>
                                {!! $supOrdinalDate($pathPage?->registration_start_date) !!}
                                <span aria-hidden="true">–</span><span class="visually-hidden">to</span>
                                {!! $supOrdinalDate($pathPage?->registration_end_date) !!}
                            </dd>
                        </div>
                    </dl>
                </section>

                @if (isset($data) && ! empty($data->important_updates))
                    <section class="fc-landing-updates" aria-labelledby="fcLandingUpdates">
                        {{-- Stored HTML carries its own visible heading; this one is for screen-reader navigation. --}}
                        <h2 id="fcLandingUpdates" class="visually-hidden">Important updates</h2>
                        <div class="important-updates-content">
                            {!! $data->important_updates !!}
                        </div>
                    </section>
                @endif

                {{-- div, not <footer>: the fc layout paints every footer navy. --}}
                <div class="fc-landing-sign">
                    @if (isset($data) && ! empty($data->coordinator_signature))
                        <img src="{{ asset('storage/' . $data->coordinator_signature) }}" alt="Signature of the Course Coordinator">
                    @endif
                    <p class="mb-0">
                        <span class="fc-landing-sign__name">{{ isset($data) ? $data->coordinator_name ?? 'Coordinator Name' : 'Coordinator Name' }}</span><br>
                        {{ isset($data) ? $data->coordinator_designation ?? 'Coordinator Designation' : 'Coordinator Designation' }}<br>
                        {!! isset($data) && ! empty($data->coordinator_info) ? $data->coordinator_info : 'Additional Info' !!}
                    </p>
                </div>

                <div class="fc-landing-cta">
                    <a href="{{ route('fc.choose.path', $intentQuery ?? []) }}" class="btn btn-primary btn-lg d-inline-flex align-items-center justify-content-center gap-2">
                        Click Here to Proceed
                        <i class="bi bi-arrow-right" aria-hidden="true"></i>
                    </a>
                </div>
            </article>
        </div>
    </main>
@endsection
