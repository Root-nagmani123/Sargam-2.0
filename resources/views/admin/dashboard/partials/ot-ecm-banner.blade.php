{{-- ECM Drive slide of the OT dashboard's drive banner (Figma "Drive Banner Slider", Slide/ECM).
     $ecmBanner comes from App\Services\ClubSociety\OtEcmBanner, which follows the ECM module's flow
     (choices open, chosen); nothing renders without one. Its fields:
       state      OPEN | CHOSEN (UPCOMING / CLOSED also styled)
       badge      e.g. 'ECM Drive · Choices Open'
       courseName, groupName   the line beside the badge (e.g. 'Tutor Group: T-1')
       text       the line under the title
       limit      most activities a house may choose (0: no limit chip, no slots)
       chosen     how many the OT's house has chosen, or null to leave the slots out
       openAt, closeAt   Carbon, for the date box (null: no date box)
       action, url       the button (no url: shown disabled)
       note       e.g. 'Closes in 8 days', or null
     Styles are in ot-drive-banner-slider.blade.php. --}}
@if (!empty($ecmBanner))
@php
    $ecm = $ecmBanner;
    $badgeTone = match ($ecm->state) {
        'OPEN'     => 'is-open',
        'UPCOMING' => 'is-upcoming',
        'CHOSEN'   => 'is-announced',
        default    => 'is-closed',
    };
    $limit  = (int) ($ecm->limit ?? 0);
    $chosen = isset($ecm->chosen) ? min((int) $ecm->chosen, $limit) : null;
    $meta   = collect([$ecm->courseName ?? '', $ecm->groupName ?? ''])->filter()->implode(' · ');
@endphp
<div class="ot-drive-slide is-ecm">
    <span class="ot-drive-slide__icon" aria-hidden="true"><img src="{{ $ecm->iconUrl ?? asset('images/dashboard/drive/ecm-trophy.svg') }}" alt="" width="28" height="28" style="object-fit: contain;"></span>

    <div class="ot-drive-slide__info">
        <div class="ot-drive-slide__top">
            <span class="ot-drive-slide__badge {{ $badgeTone }}">{{ $ecm->badge }}</span>
            @if ($limit > 0)
                <span class="ot-drive-slide__chip"><img src="{{ asset('images/dashboard/drive/house.svg') }}" alt="" width="12" height="12">Max {{ $limit }} {{ $limit === 1 ? 'activity' : 'activities' }} per house</span>
            @endif
            @if ($meta !== '')
                <span class="ot-drive-slide__course">{{ $meta }}</span>
            @endif
        </div>
        <h2 class="ot-drive-slide__title" id="otEcmBannerTitle">{{ $ecm->title ?? 'ECM – Choose Your Activities' }}</h2>
        <p class="ot-drive-slide__text">{{ $ecm->text }}</p>
    </div>

    @include('admin.dashboard.partials.ot-drive-slide-dates', ['openAt' => $ecm->openAt ?? null, 'closeAt' => $ecm->closeAt ?? null])

    <div class="ot-drive-slide__cta">
        @if (!empty($ecm->url))
            <a href="{{ $ecm->url }}" class="ot-drive-slide__btn">
                {{ $ecm->action }} <i class="bi bi-arrow-right" aria-hidden="true"></i>
            </a>
        @else
            <span class="ot-drive-slide__btn is-disabled" aria-disabled="true" title="The ECM page is not available yet">
                {{ $ecm->action }} <i class="bi bi-arrow-right" aria-hidden="true"></i>
            </span>
        @endif
        @if ($limit > 0 && $chosen !== null)
            <div class="ot-drive-slide__slots">
                <span class="ot-drive-slide__dots" aria-hidden="true">
                    @for ($s = 1; $s <= $limit; $s++)<span @class(['is-on' => $s <= $chosen])></span>@endfor
                </span>
                Your house: {{ $chosen }} of {{ $limit }} chosen
            </div>
        @endif
        @if (!empty($ecm->note))
            <div class="ot-drive-slide__note"><i class="bi bi-hourglass" aria-hidden="true"></i>{{ $ecm->note }}</div>
        @endif
    </div>
</div>
@endif
