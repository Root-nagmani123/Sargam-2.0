{{-- The sidebar's menus for this header tab, one card per group (SidebarMenuTree::moduleCards()):
     same rows, same permission rules, same links as the sidebar, so the two cannot drift.
     With more than a row of cards, a search box filters them by module name and by the
     names of the menus inside (data-module-search). --}}
@if(($moduleCards ?? collect())->isNotEmpty())
@php $moduleSearch = $moduleCards->count() > 4; @endphp
<section class="dashboard-module-cards mb-4" aria-labelledby="dashboardModuleCardsTitle">
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
        <h2 id="dashboardModuleCardsTitle" class="dashboard-module-cards__title mb-0">Modules</h2>
        @if($moduleSearch)
        <div class="dashboard-module-search">
            <label for="dashboardModuleSearch" class="visually-hidden">Search modules and menus</label>
            <div class="input-group">
                <span class="input-group-text bg-white" aria-hidden="true"><i class="bi bi-search"></i></span>
                <input type="search" id="dashboardModuleSearch" class="form-control" placeholder="Search modules or menus"
                    autocomplete="off" aria-controls="dashboardModuleGrid" aria-describedby="dashboardModuleSearchStatus">
            </div>
        </div>
        @endif
    </div>
    <ul id="dashboardModuleGrid" class="dashboard-module-cards__grid list-unstyled mb-0">
        @foreach($moduleCards as $card)
        <li data-module-title="{{ \Illuminate\Support\Str::lower($card['title']) }}"
            data-module-search="{{ \Illuminate\Support\Str::lower($card['title'].' '.$card['links']->pluck('name')->implode(' ')) }}">
            @include('admin.dashboard.partials.module-card', ['card' => $card])
        </li>
        @endforeach
    </ul>
    @if($moduleSearch)
    <p id="dashboardModuleSearchStatus" class="visually-hidden" role="status" aria-live="polite"></p>
    <div id="dashboardModuleSearchEmpty" class="ds-empty-state mt-2" hidden>
        <i class="bi bi-search fs-4 d-block mb-2 opacity-50" aria-hidden="true"></i>
        <p class="fw-semibold text-body mb-1">No module or menu matches your search</p>
        <p class="small mb-0">Try another word, or clear the search to see every module.</p>
    </div>
    <script>
        (function () {
            'use strict';
            var input = document.getElementById('dashboardModuleSearch');
            if (!input) { return; }
            var items = Array.prototype.slice.call(document.querySelectorAll('#dashboardModuleGrid > li'));
            var status = document.getElementById('dashboardModuleSearchStatus');
            var empty = document.getElementById('dashboardModuleSearchEmpty');
            var norm = function (s) { return (s || '').toLowerCase().replace(/\s+/g, ' ').trim(); };
            var has = function (text) { return function (t) { return text.indexOf(t) !== -1; }; };

            var run = function () {
                var terms = norm(input.value).split(' ').filter(Boolean);
                var shown = 0;
                items.forEach(function (li) {
                    var match = terms.every(has(li.getAttribute('data-module-search')));
                    li.hidden = !match;
                    if (match) { shown++; }

                    // A card found through the menus inside it (not its own name) lists those menus as links.
                    var box = li.querySelector('.module-card__matches');
                    if (!box) { return; }
                    box.textContent = '';
                    var title = li.getAttribute('data-module-title');
                    var rest = terms.filter(function (t) { return title.indexOf(t) === -1; });
                    var found = !match || rest.length === 0 ? [] : Array.prototype.filter.call(
                        li.querySelectorAll('.module-card__menu-list .dropdown-item'),
                        function (a) { return rest.every(has(norm(a.textContent))); }
                    );
                    found.slice(0, 3).forEach(function (a, i) {
                        if (i) { box.appendChild(document.createTextNode(', ')); }
                        var link = a.cloneNode(true);
                        link.className = 'module-card__match-link';
                        box.appendChild(link);
                    });
                    if (found.length > 3) { box.appendChild(document.createTextNode(' and ' + (found.length - 3) + ' more')); }
                    box.hidden = found.length === 0;
                });
                empty.hidden = shown > 0;
                status.textContent = terms.length ? shown + ' of ' + items.length + ' modules shown' : '';
            };

            input.addEventListener('input', run);
        })();
    </script>
    @endif
</section>
@endif
