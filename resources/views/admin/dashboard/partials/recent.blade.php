{{-- The menus the login opened lately (SidebarMenuTree::recent()), favourites left out, on every
     dashboard. Tiles are the Favourites strip's; each has a star to make it a favourite. "Clear"
     empties the login's history (DashboardRecentController). --}}
@if(($recentMenus ?? collect())->isNotEmpty())
<section class="dashboard-recent mb-4" id="dashboardRecent" aria-labelledby="dashboardRecentTitle"
    data-clear="{{ route('admin.dashboard.recent.destroy') }}">
    <div class="d-flex align-items-center justify-content-between gap-2 mb-3">
        <h2 id="dashboardRecentTitle" class="dashboard-module-cards__title mb-0">Recently used</h2>
        <button type="button" class="btn btn-link btn-sm p-0 dashboard-recent__clear" id="dashboardRecentClear">
            Clear<span class="visually-hidden"> recently used</span>
        </button>
    </div>
    <ul class="dashboard-favourites__grid list-unstyled mb-0">
        @foreach($recentMenus as $item)
        @php $newTab = $item['target'] === '_blank'; @endphp
        <li class="dashboard-favourite rounded-2">
            <a href="{{ $item['href'] }}" class="dashboard-favourite__link" @if($newTab) target="_blank" rel="noopener" @endif>
                <span class="module-card__icon rounded-2" aria-hidden="true"><i class="material-symbols-rounded">{{ $item['icon'] }}</i></span>
                <span class="min-w-0">
                    <span class="dashboard-favourite__name">{{ $item['name'] }}@if($newTab)<span class="visually-hidden"> (opens in a new tab)</span>@endif</span>
                    <span class="dashboard-favourite__module">
                        {{ $item['module'] }} ·
                        {{-- A span, not <time>: header_new.blade.php rewrites every <time> as a full date. --}}
                        <span title="{{ $item['used_at']->format('d M Y, H:i') }}">{{ $item['used_at']->diffForHumans() }}</span>
                    </span>
                </span>
            </a>
            @include('admin.dashboard.partials.fav-toggle', ['menuId' => $item['id'], 'menuName' => $item['name'], 'on' => false])
        </li>
        @endforeach
    </ul>
    <script>
        (function () {
            'use strict';
            var section = document.getElementById('dashboardRecent');
            var btn = document.getElementById('dashboardRecentClear');
            if (!section || !btn) { return; }
            var token = (document.querySelector('meta[name="csrf-token"]') || {}).content || '{{ csrf_token() }}';
            btn.addEventListener('click', function () {
                btn.disabled = true;
                fetch(section.getAttribute('data-clear'), {
                    method: 'DELETE',
                    credentials: 'same-origin',
                    headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': token, 'X-Requested-With': 'XMLHttpRequest' }
                }).then(function (r) {
                    if (!r.ok) { throw new Error(r.status); }
                    var status = document.getElementById('dashboardFavouritesStatus');
                    if (status) { status.textContent = 'Recently used cleared'; }
                    // Focus would fall to the page top with the section gone: hand it to the modules.
                    var next = document.querySelector('#dashboardModuleGrid .stretched-link');
                    section.remove();
                    if (next) { next.focus(); }
                }).catch(function () {
                    btn.disabled = false;
                    if (window.Swal) { Swal.fire({ icon: 'error', title: 'Recently used', text: 'Could not clear it. Please try again.' }); }
                });
            });
        })();
    </script>
</section>
@endif
