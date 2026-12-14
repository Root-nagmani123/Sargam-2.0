{{-- One module card ($card from SidebarMenuTree::moduleCards()). The title link is stretched
     over the whole card, so a click anywhere (or Enter on the focused link) opens it, and the
     link's accessible name is the module's name; "Open" is its visible cue, not a second control. --}}
@php $newTab = $card['target'] === '_blank'; @endphp
<article class="card module-card h-100 rounded-2 mb-0">
    <div class="card-body d-flex flex-column gap-2 p-3">
        <span class="module-card__icon rounded-2" aria-hidden="true">
            <i class="material-symbols-rounded">{{ $card['icon'] }}</i>
        </span>
        <h3 class="module-card__title mb-0">
            <a href="{{ $card['href'] }}" class="stretched-link" @if($newTab) target="_blank" rel="noopener" @endif>{{ $card['title'] }}@if($newTab)<span class="visually-hidden"> (opens in a new tab)</span>@endif</a>
        </h3>
        <p class="module-card__desc mb-0">{{ $card['description'] }}</p>
        <div class="module-card__foot mt-auto d-flex align-items-center justify-content-between gap-2 pt-2">
            <span>@if($card['count'] > 1){{ $card['count'] }} menus @endif</span>
            <span class="module-card__open" aria-hidden="true">Open <i class="material-symbols-rounded">arrow_forward</i></span>
        </div>
    </div>
</article>
