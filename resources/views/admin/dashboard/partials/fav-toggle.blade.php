{{-- Star toggle for one menu ($menuId, $menuName, $on). Wired up in dashboard.blade.php: it posts to
     DashboardFavouriteController and updates every toggle for the same menu. The label stays the
     menu's name; aria-pressed says whether it is a favourite. --}}
<button type="button" class="dashboard-fav-toggle" data-menu-id="{{ $menuId }}" data-menu-name="{{ $menuName }}"
    aria-pressed="{{ $on ? 'true' : 'false' }}" aria-label="Favourite: {{ $menuName }}"
    title="{{ $on ? 'Remove from favourites' : 'Add to favourites' }}">
    <i class="bi {{ $on ? 'bi-star-fill' : 'bi-star' }}" aria-hidden="true"></i>
</button>
