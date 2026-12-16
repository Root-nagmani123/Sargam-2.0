{{-- One module card ($card from SidebarMenuTree::moduleCards()). The title link is stretched
     over the whole card, so a click anywhere (or Enter on the focused link) opens it, and the
     link's accessible name is the module's name; "Open" is its visible cue, not a second control.
     The menus button sits above the stretched link and lists every menu the card holds, each with
     a star to keep it as a favourite ($favouriteIds: the login's favourite menu ids). --}}
@php
    $newTab = $card['target'] === '_blank';
    $favouriteIds ??= [];
@endphp
<article class="card module-card h-100 rounded-2 mb-0">
    <div class="card-body d-flex flex-column gap-2 p-3">
        <div class="d-flex align-items-start justify-content-between gap-2">
            <span class="module-card__icon rounded-2" aria-hidden="true">
                <i class="material-symbols-rounded">{{ $card['icon'] }}</i>
            </span>
            @if(! empty($card['queue_keys']))
            {{-- Filled from the stat grid's figures once they arrive (dashboard.blade.php). --}}
            <span class="module-card__pending rounded-1" data-queue-keys="{{ implode(',', $card['queue_keys']) }}" hidden></span>
            @endif
        </div>
        <h3 class="module-card__title mb-0">
            <a href="{{ $card['href'] }}" class="stretched-link" @if($newTab) target="_blank" rel="noopener" @endif>{{ $card['title'] }}@if($newTab)<span class="visually-hidden"> (opens in a new tab)</span>@endif</a>
        </h3>
        <p class="module-card__desc mb-0">{{ $card['description'] }}</p>
        @if($card['count'] > 1)
        {{-- Filled by the module search (module-cards.blade.php) with the menus a search found in here. --}}
        <p class="module-card__matches mb-0" hidden></p>
        @endif
        <div class="module-card__foot mt-auto d-flex align-items-center justify-content-between gap-2 pt-2">
            @if($card['count'] > 1)
            <div class="dropdown module-card__menus">
                {{-- auto-close outside: starring a menu keeps the list open. --}}
                <button type="button" class="module-card__menus-btn rounded-1" data-bs-toggle="dropdown" data-bs-auto-close="outside" aria-expanded="false"
                    aria-label="{{ $card['count'] }} menus in {{ $card['title'] }}">
                    {{ $card['count'] }} menus <i class="material-symbols-rounded" aria-hidden="true">expand_more</i>
                </button>
                <ul class="dropdown-menu module-card__menu-list">
                    @foreach($card['links'] as $link)
                    <li>
                        <a class="dropdown-item" href="{{ $link['href'] }}" @if($link['target'] === '_blank') target="_blank" rel="noopener" @endif>{{ $link['name'] }}@if($link['target'] === '_blank')<span class="visually-hidden"> (opens in a new tab)</span>@endif</a>
                        @include('admin.dashboard.partials.fav-toggle', ['menuId' => $link['id'], 'menuName' => $link['name'], 'on' => in_array($link['id'], $favouriteIds, true)])
                    </li>
                    @endforeach
                </ul>
            </div>
            @else
            {{-- One menu: the card opens it, and the star sits where the menus button would. --}}
            <div class="module-card__menus">
                @include('admin.dashboard.partials.fav-toggle', ['menuId' => $card['links'][0]['id'], 'menuName' => $card['links'][0]['name'], 'on' => in_array($card['links'][0]['id'], $favouriteIds, true)])
            </div>
            @endif
            <span class="module-card__open" aria-hidden="true">Open <i class="material-symbols-rounded">arrow_forward</i></span>
        </div>
    </div>
</article>
