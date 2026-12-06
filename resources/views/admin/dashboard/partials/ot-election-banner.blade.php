{{-- Club/ Society election card on an OT's dashboard ("OT View – Election and Club and Society", page 1).
     $electionBanner comes from App\Services\ClubSociety\OtElectionBanner; nothing renders without one. --}}
@if (!empty($electionBanner))
@php
    $eb = $electionBanner;
    $badgeTone = match ($eb->state) {
        'OPEN'      => 'is-open',
        'UPCOMING'  => 'is-upcoming',
        'ANNOUNCED' => 'is-announced',
        default     => 'is-closed',
    };
@endphp
<style>
    .ot-election-banner { background: linear-gradient(100deg, #0b4ea2 0%, #1565c0 55%, #1e74d6 100%); color: #fff; border-radius: .75rem; }
    .ot-election-banner__icon { width: 3rem; height: 3rem; border-radius: .6rem; background: rgba(255,255,255,.14); display: inline-flex; align-items: center; justify-content: center; font-size: 1.35rem; flex: none; }
    .ot-election-banner__badge { display: inline-flex; align-items: center; gap: .35rem; padding: .15rem .6rem; border-radius: 999px; font-size: .75rem; font-weight: 600; background: #e7f6ec; color: #146c2e; }
    .ot-election-banner__badge::before { content: ""; width: .45rem; height: .45rem; border-radius: 50%; background: currentColor; }
    .ot-election-banner__badge.is-upcoming { background: #fff4d6; color: #7a5200; }
    .ot-election-banner__badge.is-closed { background: #eceff3; color: #3d4550; }
    .ot-election-banner__badge.is-announced { background: #e8f0fe; color: #0b4ea2; }
    .ot-election-banner__course { font-size: .8125rem; opacity: .9; }
    .ot-election-banner__title { font-size: 1.15rem; font-weight: 700; margin: .35rem 0 .2rem; color: #fff; }
    .ot-election-banner__text { font-size: .875rem; opacity: .92; margin: 0; max-width: 36rem; }
    .ot-election-banner__dates { border: 1px solid rgba(255,255,255,.35); background: rgba(255,255,255,.08); border-radius: .5rem; padding: .6rem .9rem; }
    .ot-election-banner__label { font-size: .6875rem; letter-spacing: .04em; text-transform: uppercase; opacity: .85; }
    .ot-election-banner__date { font-weight: 700; }
    .ot-election-banner__time { font-size: .8125rem; opacity: .9; }
    .ot-election-banner .btn-light { color: #0b4ea2; font-weight: 600; }
    .ot-election-banner__note { color: #ffd666; font-size: .8125rem; }
</style>
<section class="ot-election-banner p-3 p-lg-4 mb-3" aria-labelledby="otElectionBannerTitle">
    <div class="d-flex flex-column flex-lg-row align-items-lg-center gap-3">
        <span class="ot-election-banner__icon" aria-hidden="true"><i class="bi bi-person-check"></i></span>

        <div class="flex-grow-1">
            <div class="d-flex flex-wrap align-items-center gap-2">
                <span class="ot-election-banner__badge {{ $badgeTone }}">{{ $eb->badge }}</span>
                <span class="ot-election-banner__course">{{ $eb->courseName }}@if ($eb->houseName) · {{ $eb->houseName }} House @endif</span>
            </div>
            <h2 class="ot-election-banner__title" id="otElectionBannerTitle">Election for Houses, Clubs &amp; Societies</h2>
            <p class="ot-election-banner__text">{{ $eb->text }}</p>
            @if ($eb->state === 'OPEN' && $eb->limit > 0)
                <p class="ot-election-banner__text mt-1"><strong>Your nominations: {{ $eb->used }} of {{ $eb->limit }}</strong></p>
            @endif
        </div>

        @if ($eb->openAt && $eb->closeAt)
            <div class="ot-election-banner__dates d-flex align-items-center gap-3 flex-none">
                <div>
                    <div class="ot-election-banner__label">Start date</div>
                    <div class="ot-election-banner__date"><i class="bi bi-calendar3 me-1" aria-hidden="true"></i>{{ $eb->openAt->format('d M Y') }}</div>
                    <div class="ot-election-banner__time">{{ $eb->openAt->format('h:i A') }}</div>
                </div>
                <i class="bi bi-arrow-right" aria-hidden="true"></i>
                <div>
                    <div class="ot-election-banner__label">End date</div>
                    <div class="ot-election-banner__date"><i class="bi bi-calendar3 me-1" aria-hidden="true"></i>{{ $eb->closeAt->format('d M Y') }}</div>
                    <div class="ot-election-banner__time">{{ $eb->closeAt->format('h:i A') }}</div>
                </div>
            </div>
        @endif

        <div class="text-lg-center flex-none">
            <a href="{{ $eb->url }}" class="btn btn-light px-4">
                {{ $eb->action }} <i class="bi bi-arrow-right ms-1" aria-hidden="true"></i>
            </a>
            @if ($eb->note)
                <div class="ot-election-banner__note mt-2"><i class="bi bi-hourglass-split me-1" aria-hidden="true"></i>{{ $eb->note }}</div>
            @endif
        </div>
    </div>
</section>
@endif
