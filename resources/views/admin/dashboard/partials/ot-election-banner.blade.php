{{-- Election slide of the OT dashboard's drive banner (Figma "Drive Banner Slider", Slide/Election).
     $electionBanner comes from App\Services\ClubSociety\OtElectionBanner, which follows the election flow
     (upcoming, open, closed, office bearers announced); nothing renders without one.
     Styles and slider controls are in ot-drive-banner-slider.blade.php. --}}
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
<div class="ot-drive-slide is-election">
    <span class="ot-drive-slide__icon" aria-hidden="true"><img src="{{ asset('images/dashboard/drive/election.svg') }}" alt="" width="28" height="28"></span>

    <div class="ot-drive-slide__info">
        <div class="ot-drive-slide__top">
            <span class="ot-drive-slide__badge {{ $badgeTone }}">{{ $eb->badge }}</span>
            <span class="ot-drive-slide__course">{{ $eb->courseName }}@if ($eb->houseName) · {{ $eb->houseName }} House @endif</span>
        </div>
        <h2 class="ot-drive-slide__title" id="otElectionBannerTitle">Election for Houses, Clubs &amp; Societies</h2>
        <p class="ot-drive-slide__text">{{ $eb->text }}</p>
        @if ($eb->state === 'OPEN' && $eb->limit > 0)
            <p class="ot-drive-slide__text"><strong>Your nominations: {{ $eb->used }} of {{ $eb->limit }}</strong></p>
        @endif
    </div>

    @include('admin.dashboard.partials.ot-drive-slide-dates', ['openAt' => $eb->openAt, 'closeAt' => $eb->closeAt])

    <div class="ot-drive-slide__cta">
        <a href="{{ $eb->url }}" class="ot-drive-slide__btn">
            {{ $eb->action }} <i class="bi bi-arrow-right" aria-hidden="true"></i>
        </a>
        @if ($eb->note)
            <div class="ot-drive-slide__note"><i class="bi bi-hourglass" aria-hidden="true"></i>{{ $eb->note }}</div>
        @endif
    </div>
</div>
@endif
