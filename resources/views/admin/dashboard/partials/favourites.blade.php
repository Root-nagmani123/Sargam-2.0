{{-- The login's favourite menus (SidebarMenuTree::favourites()), on every dashboard. Rendered here and
     by DashboardFavouriteController after each star / unstar, into #dashboardFavourites. --}}
@if(($favourites ?? collect())->isNotEmpty())
<section class="dashboard-favourites mb-4" aria-labelledby="dashboardFavouritesTitle">
    <h2 id="dashboardFavouritesTitle" class="dashboard-module-cards__title mb-3">Favourites</h2>
    <ul class="dashboard-favourites__grid list-unstyled mb-0">
        @foreach($favourites as $fav)
        @php $newTab = $fav['target'] === '_blank'; @endphp
        <li class="dashboard-favourite rounded-2">
            <a href="{{ $fav['href'] }}" class="dashboard-favourite__link" @if($newTab) target="_blank" rel="noopener" @endif>
                <span class="module-card__icon rounded-2" aria-hidden="true"><i class="material-symbols-rounded">{{ $fav['icon'] }}</i></span>
                <span class="min-w-0">
                    <span class="dashboard-favourite__name">{{ $fav['name'] }}@if($newTab)<span class="visually-hidden"> (opens in a new tab)</span>@endif</span>
                    <span class="dashboard-favourite__module">{{ $fav['module'] }}</span>
                </span>
            </a>
            @include('admin.dashboard.partials.fav-toggle', ['menuId' => $fav['id'], 'menuName' => $fav['name'], 'on' => true])
        </li>
        @endforeach
    </ul>
</section>
@endif
