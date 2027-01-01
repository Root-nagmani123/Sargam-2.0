@php
    $messMenuTabs = [
        ['mess-menu.listing', 'Daily menus', 'mess-menu.manage_daily_menus'],
        ['mess-menu.recipes.index', 'Recipe master', 'mess-menu.manage_daily_menus'],
        ['mess-menu.feedback.listing', 'Feedback', 'mess-menu.view_feedback'],
        ['mess-menu.feedback.average', 'Average ratings', 'mess-menu.view_feedback'],
        ['mess-menu.recipe-report', 'Recipe report', 'mess-menu.view_recipe_report'],
    ];
@endphp
<nav aria-label="Mess menu pages">
    <ul class="nav nav-pills gap-2 p-1 rounded-1 programme-status-tabs bg-white mb-0">
        @foreach($messMenuTabs as [$tabRoute, $tabLabel, $tabPermission])
            @can($tabPermission)
                <li class="nav-item"><a href="{{ route($tabRoute) }}" @class(['nav-link rounded-1 px-3 py-2 fw-semibold programme-status-pill', 'active' => request()->routeIs($tabRoute)]) @if(request()->routeIs($tabRoute)) aria-current="page" @endif>{{ $tabLabel }}</a></li>
            @endcan
        @endforeach
    </ul>
</nav>
