{{-- Drive Banner Slider on an OT's dashboard (BRD v1.2 Feature J, screen D1).
     $driveSlides comes from App\Services\ClubSociety\OtElectionBanner::slides(): one slide per open
     drive. Nothing renders without a slide (J-04). With more than one, the labels under the banner
     are tabs, "n / N" with previous / next, and it moves on every 5 seconds, pausing on hover or
     keyboard focus and when the OT presses Pause (J-03). --}}
@php $driveSlides = array_values($driveSlides ?? []); $slideCount = count($driveSlides); @endphp
@if ($slideCount > 0)
<style>
    .drive-slider__banner { background: linear-gradient(100deg, #0b4ea2 0%, #1565c0 55%, #1e74d6 100%); color: #fff; border-radius: .75rem; }
    .drive-slider__icon { width: 3rem; height: 3rem; border-radius: .6rem; background: rgba(255,255,255,.14); display: inline-flex; align-items: center; justify-content: center; font-size: 1.35rem; flex: none; }
    .drive-slider__badge, .drive-slider__chip { display: inline-flex; align-items: center; gap: .35rem; padding: .15rem .6rem; border-radius: 999px; font-size: .75rem; font-weight: 600; }
    .drive-slider__badge { background: #e7f6ec; color: #146c2e; }
    .drive-slider__badge::before { content: ""; width: .45rem; height: .45rem; border-radius: 50%; background: currentColor; }
    .drive-slider__chip { background: rgba(255,255,255,.14); color: #fff; border: 1px solid rgba(255,255,255,.35); }
    .drive-slider__course { font-size: .8125rem; opacity: .9; }
    .drive-slider__title { font-size: 1.15rem; font-weight: 700; margin: .35rem 0 .2rem; color: #fff; }
    .drive-slider__text { font-size: .875rem; opacity: .92; margin: 0; max-width: 36rem; }
    .drive-slider__dates { border: 1px solid rgba(255,255,255,.35); background: rgba(255,255,255,.08); border-radius: .5rem; padding: .6rem .9rem; }
    .drive-slider__label { font-size: .6875rem; letter-spacing: .04em; text-transform: uppercase; opacity: .85; }
    .drive-slider__date { font-weight: 700; }
    .drive-slider__time { font-size: .8125rem; opacity: .9; }
    .drive-slider__banner .btn-light { color: #0b4ea2; font-weight: 600; }
    .drive-slider__note { color: #ffd666; font-size: .8125rem; }
    .drive-slider__tab { background: none; border: 0; border-bottom: 3px solid #d5dbe3; padding: .25rem 0 .35rem; min-width: 7.5rem; text-align: left; font-size: .8125rem; color: #5b6573; }
    .drive-slider__tab[aria-selected="true"], .drive-slider__tab.is-active { border-bottom-color: #0b4ea2; color: #1b1f24; font-weight: 600; }
    .drive-slider__tab:focus-visible, .drive-slider__nav:focus-visible, .drive-slider__play:focus-visible { outline: 2px solid #0b4ea2; outline-offset: 2px; }
    .drive-slider__play { background: none; border: 0; padding: 0; font-size: .8125rem; color: #5b6573; }
    .drive-slider__count { font-size: .875rem; color: #1b1f24; }
    .drive-slider__nav { width: 2rem; height: 2rem; border-radius: 50%; border: 1px solid #d5dbe3; background: #fff; color: #1b1f24; display: inline-flex; align-items: center; justify-content: center; }
</style>
<section class="drive-slider mb-3" id="driveSlider" aria-roledescription="carousel" aria-label="Open drives" data-interval="5000">
    @foreach ($driveSlides as $i => $s)
    <div class="drive-slider__banner p-3 p-lg-4" id="driveSlide-{{ $s->key }}" role="{{ $slideCount > 1 ? 'tabpanel' : 'group' }}"
         aria-roledescription="slide" aria-label="{{ $i + 1 }} of {{ $slideCount }}: {{ $s->label }}"
         @if ($slideCount > 1) aria-labelledby="driveTab-{{ $s->key }}" @endif
         @if ($i > 0) hidden @endif>
        <div class="d-flex flex-column flex-lg-row align-items-lg-center gap-3">
            <span class="drive-slider__icon" aria-hidden="true"><i class="bi {{ $s->icon }}"></i></span>

            <div class="flex-grow-1">
                <div class="d-flex flex-wrap align-items-center gap-2">
                    <span class="drive-slider__badge">{{ $s->badge }}</span>
                    @if ($s->chip)<span class="drive-slider__chip">{{ $s->chip }}</span>@endif
                    <span class="drive-slider__course">{{ $s->courseName }}@if ($s->houseName) · {{ $s->houseName }} House @endif</span>
                </div>
                <h2 class="drive-slider__title">{{ $s->title }}</h2>
                <p class="drive-slider__text">{{ $s->text }}</p>
            </div>

            @if ($s->openAt && $s->closeAt)
                <div class="drive-slider__dates d-flex align-items-center gap-3 flex-none">
                    <div>
                        <div class="drive-slider__label">Start date</div>
                        <div class="drive-slider__date"><i class="bi bi-calendar3 me-1" aria-hidden="true"></i>{{ $s->openAt->format('d M Y') }}</div>
                        <div class="drive-slider__time">{{ $s->openAt->format('h:i A') }}</div>
                    </div>
                    <i class="bi bi-arrow-right" aria-hidden="true"></i>
                    <div>
                        <div class="drive-slider__label">End date</div>
                        <div class="drive-slider__date"><i class="bi bi-calendar3 me-1" aria-hidden="true"></i>{{ $s->closeAt->format('d M Y') }}</div>
                        <div class="drive-slider__time">{{ $s->closeAt->format('h:i A') }}</div>
                    </div>
                </div>
            @endif

            <div class="text-lg-center flex-none">
                <a href="{{ $s->url }}" class="btn btn-light px-4">
                    {{ $s->action }} <i class="bi bi-arrow-right ms-1" aria-hidden="true"></i>
                </a>
                @if ($s->note)
                    <div class="drive-slider__note mt-2"><i class="bi bi-hourglass-split me-1" aria-hidden="true"></i>{{ $s->note }}</div>
                @endif
            </div>
        </div>
    </div>
    @endforeach

    <div class="d-flex flex-wrap align-items-center gap-3 mt-2">
        <div class="d-flex gap-3" @if ($slideCount > 1) role="tablist" aria-label="Drives" @endif>
            @foreach ($driveSlides as $i => $s)
                @if ($slideCount > 1)
                    <button type="button" class="drive-slider__tab" id="driveTab-{{ $s->key }}" role="tab"
                            aria-controls="driveSlide-{{ $s->key }}" aria-selected="{{ $i === 0 ? 'true' : 'false' }}"
                            tabindex="{{ $i === 0 ? '0' : '-1' }}" data-slide="{{ $i }}">{{ $s->label }}</button>
                @else
                    <span class="drive-slider__tab is-active">{{ $s->label }}</span>
                @endif
            @endforeach
        </div>
        @if ($slideCount > 1)
            <button type="button" class="drive-slider__play" data-play aria-pressed="false">
                <i class="bi bi-pause-fill me-1" aria-hidden="true"></i><span>Auto-slides every 5 s · Pause</span>
            </button>
            <div class="ms-auto d-flex align-items-center gap-2">
                <span class="drive-slider__count" aria-live="polite"><span data-current>1</span> / {{ $slideCount }}</span>
                <button type="button" class="drive-slider__nav" data-step="-1" aria-label="Previous drive"><i class="bi bi-chevron-left" aria-hidden="true"></i></button>
                <button type="button" class="drive-slider__nav" data-step="1" aria-label="Next drive"><i class="bi bi-chevron-right" aria-hidden="true"></i></button>
            </div>
        @endif
    </div>
</section>
@if ($slideCount > 1)
<script>
    (function () {
        var root = document.getElementById('driveSlider');
        if (!root) { return; }
        var slides = root.querySelectorAll('.drive-slider__banner');
        var tabs = root.querySelectorAll('[role="tab"]');
        var current = root.querySelector('[data-current]');
        var play = root.querySelector('[data-play]');
        var interval = parseInt(root.dataset.interval, 10) || 5000;
        var index = 0, timer = null, hovered = false, focused = false;
        var stopped = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

        function show(i, moveFocus) {
            index = (i + slides.length) % slides.length;
            slides.forEach(function (s, n) { s.hidden = n !== index; });
            tabs.forEach(function (t, n) {
                t.setAttribute('aria-selected', n === index ? 'true' : 'false');
                t.tabIndex = n === index ? 0 : -1;
            });
            current.textContent = index + 1;
            if (moveFocus) { tabs[index].focus(); }
        }
        function sync() {
            clearInterval(timer);
            timer = null;
            if (!stopped && !hovered && !focused) {
                timer = setInterval(function () { show(index + 1, false); }, interval);
            }
            play.setAttribute('aria-pressed', stopped ? 'true' : 'false');
            play.querySelector('i').className = 'bi ' + (stopped ? 'bi-play-fill' : 'bi-pause-fill') + ' me-1';
            play.querySelector('span').textContent = stopped ? 'Auto-slide paused · Play' : 'Auto-slides every 5 s · Pause';
        }

        tabs.forEach(function (t) {
            t.addEventListener('click', function () { show(parseInt(t.dataset.slide, 10), false); });
            t.addEventListener('keydown', function (e) {
                var step = { ArrowRight: 1, ArrowLeft: -1 }[e.key];
                if (e.key === 'Home') { e.preventDefault(); show(0, true); }
                else if (e.key === 'End') { e.preventDefault(); show(slides.length - 1, true); }
                else if (step) { e.preventDefault(); show(index + step, true); }
            });
        });
        root.querySelectorAll('[data-step]').forEach(function (b) {
            b.addEventListener('click', function () { show(index + parseInt(b.dataset.step, 10), false); });
        });
        play.addEventListener('click', function () { stopped = !stopped; sync(); });
        root.addEventListener('mouseenter', function () { hovered = true; sync(); });
        root.addEventListener('mouseleave', function () { hovered = false; sync(); });
        root.addEventListener('focusin', function () { focused = true; sync(); });
        root.addEventListener('focusout', function (e) {
            if (!root.contains(e.relatedTarget)) { focused = false; sync(); }
        });
        sync();
    })();
</script>
@endif
@endif
