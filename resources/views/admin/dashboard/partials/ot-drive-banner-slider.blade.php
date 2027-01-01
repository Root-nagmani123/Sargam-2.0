{{-- The OT dashboard's drive banner (Figma "OT Dashboard · with Drive Banner Slider", component "Drive Banner Slider").
     $driveSlides is built in UserController: one entry per drive that has something to show, each
       ['key' => 'election', 'tab' => 'Election Drive', 'view' => '<partial>', 'data' => [...], 'labelledby' => '<title id>'].
     A slide's partial renders its own .ot-drive-slide (theme class is-election / is-ecm).
     One drive shows as a plain card; two or more become a slider: each slide fills its bar over 5 s, then
     moves to the next and loops. Tabs and arrows jump; it pauses on hover, on keyboard focus, and from its toggle. --}}
@php
    $driveSlides = array_values($driveSlides ?? []);
    $slideCount  = count($driveSlides);
@endphp
@if ($slideCount > 0)
<style>
    .ot-drive-banner { --ot-drive-interval: 5s; --ot-drive-gap: 16px; display: flex; flex-direction: column; gap: 10px; margin-bottom: 1rem; }
    .ot-drive-banner__viewport { overflow: hidden; border-radius: 13px; }
    .ot-drive-banner__track { display: flex; gap: var(--ot-drive-gap); align-items: stretch; transition: transform .45s ease; }
    .ot-drive-banner__slide { flex: 0 0 100%; min-width: 0; display: flex; }

    /* One slide (Figma Slide/Election, Slide/ECM) */
    .ot-drive-slide { --tone-from: #004d9d; --tone-to: #146ec7; --tone-soft: #d6e4f6; --tone-label: #b4cdec; --tone-ink: #004d9d;
        flex: 1 1 auto; display: flex; flex-direction: column; gap: 1rem; padding: 20px 24px; border-radius: 13px; color: #fff;
        background: linear-gradient(90deg, var(--tone-from), var(--tone-to)); }
    .ot-drive-slide.is-ecm { --tone-from: #0b5e5c; --tone-to: #148c80; --tone-soft: #d0f0ec; --tone-label: #aae1da; --tone-ink: #0b5e5c; }
    .ot-drive-slide.is-peer { --tone-from: #332b85; --tone-to: #5c45c7; --tone-soft: #d0f0ec; --tone-label: #aae1da; --tone-ink: #332b85; }
    .ot-drive-slide.is-peer-closing { --tone-from: #8c1f33; --tone-to: #c74033; --tone-ink: #8c1f33; }
    .ot-drive-slide.is-peer-submitted { --tone-from: #0d6b42; --tone-to: #19945c; --tone-ink: #0d6b42; }
    @media (min-width: 992px) { .ot-drive-slide { flex-direction: row; align-items: center; gap: 24px; min-height: 128px; } }
    .ot-drive-slide__icon { width: 56px; height: 56px; border-radius: 12px; background: rgba(255,255,255,.16); display: inline-flex; align-items: center; justify-content: center; flex: none; }
    .ot-drive-slide__icon img { width: 28px; height: 28px; }
    .ot-drive-slide__info { flex: 1 1 0; min-width: 0; display: flex; flex-direction: column; gap: 6px; }
    .ot-drive-slide__top { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; }
    .ot-drive-slide__badge { display: inline-flex; align-items: center; gap: 6px; padding: 3px 10px 3px 8px; border-radius: 12px; font-size: 11px; font-weight: 600; line-height: 1.2; background: #e0f7e5; color: #166e3c; }
    .ot-drive-slide__badge::before { content: ""; width: 7px; height: 7px; border-radius: 50%; background: currentColor; }
    .ot-drive-slide__badge.is-upcoming { background: #fff4d6; color: #7a5200; }
    .ot-drive-slide__badge.is-closed { background: #eceff3; color: #3d4550; }
    .ot-drive-slide__badge.is-announced { background: #e8f0fe; color: #004d9d; }
    .ot-drive-slide__chip { display: inline-flex; align-items: center; gap: 5px; padding: 3px 10px 3px 8px; border-radius: 12px; font-size: 11px; font-weight: 600; line-height: 1.2; background: rgba(255,255,255,.16); border: 1px solid rgba(255,255,255,.35); }
    .ot-drive-slide__chip img { width: 12px; height: 12px; }
    .ot-drive-slide__course { font-size: 12px; color: var(--tone-soft); }
    .ot-drive-slide__title { font-size: 18px; font-weight: 600; line-height: 1.25; margin: 0; color: #fff; }
    .ot-drive-slide__text { font-size: 13px; color: var(--tone-soft); margin: 0; }
    .ot-drive-slide__dates { display: flex; align-items: center; gap: 14px; flex: none; align-self: flex-start; padding: 12px 16px; border-radius: 10px; background: rgba(255,255,255,.12); border: 1px solid rgba(255,255,255,.25); }
    @media (min-width: 992px) { .ot-drive-slide__dates { align-self: center; } }
    .ot-drive-slide__dates > div { display: flex; flex-direction: column; gap: 3px; }
    .ot-drive-slide__label { font-size: 10px; font-weight: 600; letter-spacing: .02em; text-transform: uppercase; color: var(--tone-label); }
    .ot-drive-slide__date { font-size: 14px; font-weight: 600; white-space: nowrap; }
    .ot-drive-slide__date .bi { font-size: 13px; margin-right: 6px; }
    .ot-drive-slide__time { font-size: 12px; color: var(--tone-soft); }
    .ot-drive-slide__arrow { font-size: 16px; color: var(--tone-label); }
    .ot-drive-slide__cta { flex: none; display: flex; flex-direction: column; align-items: flex-start; gap: 8px; }
    @media (min-width: 992px) { .ot-drive-slide__cta { align-items: center; } }
    .ot-drive-slide__btn { display: inline-flex; align-items: center; gap: 8px; padding: 11px 18px; border-radius: 8px; background: #fff; color: var(--tone-ink); font-size: 14px; font-weight: 600; line-height: 1.2; text-decoration: none; white-space: nowrap; }
    .ot-drive-slide__btn:hover, .ot-drive-slide__btn:focus { background: #f1f5fb; color: var(--tone-ink); }
    .ot-drive-slide__btn:focus-visible { outline: 2px solid #fff; outline-offset: 2px; }
    .ot-drive-slide__btn.is-disabled { opacity: .65; cursor: not-allowed; }
    .ot-drive-slide__note { display: inline-flex; align-items: center; gap: 4px; color: #ffd678; font-size: 12px; font-weight: 500; }
    .ot-drive-slide__slots { display: inline-flex; align-items: center; gap: 6px; font-size: 12px; font-weight: 500; color: var(--tone-soft); }
    .ot-drive-slide__dots { display: inline-flex; gap: 3px; }
    .ot-drive-slide__dots span { width: 7px; height: 7px; border-radius: 50%; border: 1px solid rgba(255,255,255,.7); }
    .ot-drive-slide__dots span.is-on { background: #fff; border-color: #fff; }

    /* Controls (Figma Controls) */
    .ot-drive-banner__controls { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: .5rem 1rem; }
    .ot-drive-banner__tabs { display: flex; flex-wrap: wrap; align-items: center; gap: 14px; }
    .ot-drive-banner__tab { display: flex; flex-direction: column; gap: 5px; align-items: flex-start; background: none; border: 0; padding: 0; text-align: left; font-size: 11px; font-weight: 500; color: #8c929b; cursor: pointer; }
    .ot-drive-banner__tab[aria-selected="true"] { color: #1f1f24; font-weight: 600; }
    .ot-drive-banner__tab:focus-visible, .ot-drive-banner__autoplay:focus-visible, .ot-drive-banner__arrow:focus-visible { outline: 2px solid #004d9d; outline-offset: 2px; border-radius: 4px; }
    .ot-drive-banner__bar { display: block; width: 120px; height: 4px; border-radius: 2px; background: #d6dbe2; overflow: hidden; }
    .ot-drive-banner__fill { display: block; height: 100%; width: 0; border-radius: 2px; background: #004d9d; }
    .ot-drive-banner__tab.is-done .ot-drive-banner__fill { width: 100%; }
    .ot-drive-banner__tab[aria-selected="true"] .ot-drive-banner__fill { animation: ot-drive-progress var(--ot-drive-interval) linear forwards; }
    .ot-drive-banner.is-paused .ot-drive-banner__tab[aria-selected="true"] .ot-drive-banner__fill { animation-play-state: paused; }
    .ot-drive-banner.is-stopped .ot-drive-banner__tab[aria-selected="true"] .ot-drive-banner__fill { animation: none; width: 100%; }
    @keyframes ot-drive-progress { from { width: 0; } to { width: 100%; } }
    .ot-drive-banner__autoplay { display: inline-flex; align-items: center; gap: 5px; background: none; border: 0; padding: 0; font-size: 11px; color: #8c929b; cursor: pointer; }
    .ot-drive-banner__nav { display: flex; align-items: center; gap: 8px; margin-left: auto; }
    .ot-drive-banner__counter { font-size: 12px; font-weight: 500; color: #1f1f24; }
    .ot-drive-banner__arrow { width: 28px; height: 28px; border-radius: 14px; border: 1px solid #d6dbe2; background: #fff; color: #1f1f24; display: inline-flex; align-items: center; justify-content: center; font-size: 12px; padding: 0; }
    .ot-drive-banner__arrow:hover { background: #f3f5f8; }
    @media (prefers-reduced-motion: reduce) {
        .ot-drive-banner__track { transition: none; }
        .ot-drive-banner__tab[aria-selected="true"] .ot-drive-banner__fill { animation: none; width: 100%; }
    }
</style>

<section class="ot-drive-banner" id="otDriveBanner" aria-label="Open drives"
    @if ($slideCount > 1) aria-roledescription="carousel" @endif>
    <div class="ot-drive-banner__viewport">
        <div class="ot-drive-banner__track" id="otDriveBannerTrack">
            @foreach ($driveSlides as $i => $slide)
                <div class="ot-drive-banner__slide" id="otDriveSlide-{{ $slide['key'] }}"
                    @if ($slideCount > 1)
                        role="tabpanel" aria-roledescription="slide" aria-label="{{ $i + 1 }} of {{ $slideCount }}: {{ $slide['tab'] }}"
                        @if ($i > 0) aria-hidden="true" inert @endif
                    @elseif (!empty($slide['labelledby']))
                        aria-labelledby="{{ $slide['labelledby'] }}"
                    @endif>
                    @include($slide['view'], $slide['data'] ?? [])
                </div>
            @endforeach
        </div>
    </div>

    @if ($slideCount > 1)
        <div class="ot-drive-banner__controls">
            <div class="ot-drive-banner__tabs">
                <div class="d-flex align-items-center" style="gap: 14px" role="tablist" aria-label="Drives">
                    @foreach ($driveSlides as $i => $slide)
                        <button type="button" class="ot-drive-banner__tab" role="tab" id="otDriveTab-{{ $slide['key'] }}"
                            aria-controls="otDriveSlide-{{ $slide['key'] }}" aria-selected="{{ $i === 0 ? 'true' : 'false' }}"
                            tabindex="{{ $i === 0 ? '0' : '-1' }}">
                            {{ $slide['tab'] }}
                            <span class="ot-drive-banner__bar" aria-hidden="true"><span class="ot-drive-banner__fill"></span></span>
                        </button>
                    @endforeach
                </div>
                <button type="button" class="ot-drive-banner__autoplay" id="otDriveAutoplay" aria-pressed="false">
                    <i class="bi bi-play" aria-hidden="true"></i><span>Auto-slides every 5 s</span>
                </button>
            </div>
            <div class="ot-drive-banner__nav">
                <span class="ot-drive-banner__counter" id="otDriveCounter" aria-hidden="true">1 / {{ $slideCount }}</span>
                <button type="button" class="ot-drive-banner__arrow" id="otDrivePrev" aria-label="Previous drive"><i class="bi bi-chevron-left" aria-hidden="true"></i></button>
                <button type="button" class="ot-drive-banner__arrow" id="otDriveNext" aria-label="Next drive"><i class="bi bi-chevron-right" aria-hidden="true"></i></button>
            </div>
        </div>

        <script>
            (function () {
                var root = document.getElementById('otDriveBanner');
                if (!root) { return; }
                var track   = document.getElementById('otDriveBannerTrack');
                var slides  = Array.prototype.slice.call(track.children);
                var tabs    = Array.prototype.slice.call(root.querySelectorAll('[role="tab"]'));
                var counter = document.getElementById('otDriveCounter');
                var toggle  = document.getElementById('otDriveAutoplay');
                var reduced = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
                var current = 0;
                var stopped = reduced;   // the user's own pause, or reduced motion: no auto-slide at all
                var hovered = false, focused = false;

                function syncToggle() {
                    root.classList.toggle('is-stopped', stopped);
                    toggle.setAttribute('aria-pressed', stopped ? 'true' : 'false');
                    toggle.querySelector('i').className = stopped ? 'bi bi-pause' : 'bi bi-play';
                    toggle.querySelector('span').textContent = stopped ? 'Auto-slide paused' : 'Auto-slides every 5 s';
                    toggle.setAttribute('aria-label', stopped ? 'Resume auto-slide' : 'Pause auto-slide');
                }
                function syncPause() {
                    root.classList.toggle('is-paused', hovered || focused || document.hidden);
                }

                function show(index, moveFocus) {
                    current = (index + slides.length) % slides.length;
                    track.style.transform = 'translateX(calc(' + (-100 * current) + '% - ' + (16 * current) + 'px))';
                    slides.forEach(function (s, i) {
                        var on = i === current;
                        s.toggleAttribute('inert', !on);
                        if (on) { s.removeAttribute('aria-hidden'); } else { s.setAttribute('aria-hidden', 'true'); }
                    });
                    tabs.forEach(function (t, i) {
                        var on = i === current;
                        t.setAttribute('aria-selected', on ? 'true' : 'false');
                        t.tabIndex = on ? 0 : -1;
                        t.classList.toggle('is-done', i < current);   // slides already shown keep a full bar
                        // Restart the active bar: it is the auto-slide timer.
                        var fill = t.querySelector('.ot-drive-banner__fill');
                        fill.style.animation = 'none';
                        void fill.offsetWidth;
                        fill.style.animation = '';
                    });
                    counter.textContent = (current + 1) + ' / ' + slides.length;
                    if (moveFocus) { tabs[current].focus(); }
                }

                // The active bar fills over 5 s; when it ends, move on (and loop). Pausing the animation pauses the slider.
                tabs.forEach(function (t, i) {
                    t.querySelector('.ot-drive-banner__fill').addEventListener('animationend', function () {
                        if (!stopped && i === current) { show(current + 1, false); }
                    });
                    t.addEventListener('click', function () { show(i, false); });
                    t.addEventListener('keydown', function (e) {
                        var to = { ArrowRight: current + 1, ArrowLeft: current - 1, Home: 0, End: tabs.length - 1 }[e.key];
                        if (to === undefined) { return; }
                        e.preventDefault();
                        show(to, true);
                    });
                });
                document.getElementById('otDrivePrev').addEventListener('click', function () { show(current - 1, false); });
                document.getElementById('otDriveNext').addEventListener('click', function () { show(current + 1, false); });
                toggle.addEventListener('click', function () {
                    stopped = !stopped;
                    syncToggle();
                    if (!stopped) { show(current, false); }
                });

                root.addEventListener('mouseenter', function () { hovered = true; syncPause(); });
                root.addEventListener('mouseleave', function () { hovered = false; syncPause(); });
                root.addEventListener('focusin', function () { focused = true; syncPause(); });
                root.addEventListener('focusout', function (e) { focused = root.contains(e.relatedTarget); syncPause(); });
                document.addEventListener('visibilitychange', syncPause);

                // Reduced motion: never auto-slide, so there is nothing to pause or resume.
                toggle.hidden = reduced;
                syncToggle();
                show(0, false);
            })();
        </script>
    @endif
</section>
@endif
