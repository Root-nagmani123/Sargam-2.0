{{-- Peer Evaluation slide of the OT drive banner. Takes $peerBanner (App\Services\Peer\OtPeerBanner). --}}
<div class="ot-drive-slide is-peer {{ $peerBanner->tone }}">
    <span class="ot-drive-slide__icon" aria-hidden="true"><img src="{{ asset('images/dashboard/drive/peer-star.svg') }}" alt="" width="28" height="28"></span>

    <div class="ot-drive-slide__info">
        <div class="ot-drive-slide__top">
            <span class="ot-drive-slide__badge">Peer Evaluation · {{ $peerBanner->badge }}</span>
            <span class="ot-drive-slide__chip"><img src="{{ asset('images/dashboard/drive/house.svg') }}" alt="" width="12" height="12">{{ $peerBanner->scope }}</span>
        </div>
        <h2 class="ot-drive-slide__title" id="otPeerBannerTitle">Peer Evaluation – Rate Your Peers</h2>
        <p class="ot-drive-slide__text">{{ $peerBanner->text }}</p>
    </div>

    @include('admin.dashboard.partials.ot-drive-slide-dates', ['closeAt' => $peerBanner->closeAt])

    <div class="ot-drive-slide__cta">
        <a href="{{ $peerBanner->url }}" class="ot-drive-slide__btn">
            {{ $peerBanner->action }} <i class="bi bi-arrow-right" aria-hidden="true"></i>
        </a>
    </div>
</div>
