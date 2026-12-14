{{-- The sidebar's menus for this header tab, one card per group (SidebarMenuTree::moduleCards()):
     same rows, same permission rules, same links as the sidebar, so the two cannot drift.
     data-module-title is there for a future filter box. --}}
@if(($moduleCards ?? collect())->isNotEmpty())
<section class="dashboard-module-cards mb-4" aria-labelledby="dashboardModuleCardsTitle">
    <h2 id="dashboardModuleCardsTitle" class="dashboard-module-cards__title">Modules</h2>
    <ul class="dashboard-module-cards__grid list-unstyled mb-0">
        @foreach($moduleCards as $card)
        <li data-module-title="{{ \Illuminate\Support\Str::lower($card['title']) }}">
            @include('admin.dashboard.partials.module-card', ['card' => $card])
        </li>
        @endforeach
    </ul>
</section>
@endif
