{{-- Customise: the login reorders and hides this dashboard's cards, module cards and panels, for
     itself only (DashboardLayoutController, user_dashboard_layouts). Lists every one it has here,
     hidden ones included, in its current order. Saving reloads the page in the new layout. --}}
@php $customiseModules = $customiseModules ?? collect(); @endphp
@if($dashboardModule && ($customiseCards->isNotEmpty() || $customiseModules->isNotEmpty() || $customisePanels->isNotEmpty()))
<div class="modal fade" id="dashboardCustomiseModal" tabindex="-1" aria-labelledby="dashboardCustomiseTitle" aria-hidden="true"
    data-category="{{ $dashboardModule->id }}" data-save="{{ route('admin.dashboard.layout.store') }}" data-reset="{{ route('admin.dashboard.layout.destroy') }}">
    {{-- Same shell as the list pages' Column Visibility modal (e.g. Student Medical Exemption). --}}
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content rounded-3 border-0 shadow">
            <div class="modal-header border-0 pb-2">
                <h5 class="modal-title fw-bold" id="dashboardCustomiseTitle">Customise {{ $dashboardTitle ?? 'Dashboard' }}</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body pt-0">
                <hr class="mt-0">
                <p class="small text-body-secondary mb-3">Tick what you want to see here; the arrows change the order. Only you see this layout; it changes nothing for anyone else.</p>
                @foreach([
                    ['Cards', 'dashboardCustomiseCards', $customiseCards, true],
                    ['Modules', 'dashboardCustomiseModules', $customiseModules, true],
                    ['Panels', 'dashboardCustomisePanels', $customisePanels, false],
                ] as [$listTitle, $listId, $listItems, $movable])
                @if($listItems->isNotEmpty())
                <h6 class="dashboard-card-group-title" id="{{ $listId }}Title">{{ $listTitle }}</h6>
                {{-- .colvis-item tiles are styled by grid ID in public/css/custom.css, as in the Columns modal. --}}
                <ul class="row g-3 list-unstyled mb-4" id="{{ $listId }}" aria-labelledby="{{ $listId }}Title">
                    @foreach($listItems as $item)
                    <li class="col-12 col-sm-6 col-md-4 dashboard-customise-item" data-key="{{ $item['key'] }}">
                        <div class="colvis-item d-flex align-items-center gap-2 border rounded-3 px-3 py-2 h-100">
                            <label class="d-flex align-items-center gap-2 flex-grow-1 min-w-0 mb-0" for="dashboard-customise-{{ $item['key'] }}">
                                <input type="checkbox" class="form-check-input m-0" id="dashboard-customise-{{ $item['key'] }}" @checked(! $item['hidden'])>
                                <span class="dashboard-customise-name">{{ $item['label'] }}</span>
                            </label>
                            @if($movable)
                            <button type="button" class="dashboard-customise-move" data-move="-1" aria-label="Move {{ $item['label'] }} earlier" title="Move earlier"><i class="bi bi-arrow-left" aria-hidden="true"></i></button>
                            <button type="button" class="dashboard-customise-move" data-move="1" aria-label="Move {{ $item['label'] }} later" title="Move later"><i class="bi bi-arrow-right" aria-hidden="true"></i></button>
                            @endif
                        </div>
                    </li>
                    @endforeach
                </ul>
                @endif
                @endforeach
                <p class="small text-danger mb-0" id="dashboardCustomiseError" role="alert" hidden></p>
            </div>
            <div class="modal-footer border-0">
                <button type="button" class="btn btn-link text-danger me-auto px-0" id="dashboardCustomiseReset">Reset to default</button>
                <button type="button" class="btn btn-outline-primary rounded-3 px-4" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-primary rounded-3 px-4" id="dashboardCustomiseSave">Save</button>
            </div>
        </div>
    </div>
</div>
<script>
    (function () {
        'use strict';
        var modal = document.getElementById('dashboardCustomiseModal');
        if (!modal) { return; }
        var body = modal.querySelector('.modal-body');
        var original = body.innerHTML;
        var error = function () { return document.getElementById('dashboardCustomiseError'); };
        var token = (document.querySelector('meta[name="csrf-token"]') || {}).content || '{{ csrf_token() }}';

        // Move a card earlier or later; focus stays on the button that moved it.
        body.addEventListener('click', function (e) {
            var btn = e.target.closest('[data-move]');
            if (!btn) { return; }
            var item = btn.closest('li');
            var target = btn.getAttribute('data-move') === '-1' ? item.previousElementSibling : item.nextElementSibling;
            if (!target) { return; }
            if (btn.getAttribute('data-move') === '-1') { item.parentNode.insertBefore(item, target); } else { item.parentNode.insertBefore(target, item); }
            btn.focus();
        });

        // Cancel / close forgets unsaved changes.
        modal.addEventListener('hidden.bs.modal', function () { body.innerHTML = original; });

        var send = function (method, url, payload) {
            var buttons = modal.querySelectorAll('.modal-footer button');
            buttons.forEach(function (b) { b.disabled = true; });
            error().hidden = true;
            fetch(url, {
                method: method,
                credentials: 'same-origin',
                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': token, 'X-Requested-With': 'XMLHttpRequest' },
                body: JSON.stringify(payload)
            }).then(function (r) {
                if (!r.ok) { throw new Error(r.status); }
                window.location.reload();
            }).catch(function () {
                buttons.forEach(function (b) { b.disabled = false; });
                error().textContent = 'Could not save your layout. Please try again.';
                error().hidden = false;
            });
        };

        var category = Number(modal.getAttribute('data-category'));
        modal.querySelector('#dashboardCustomiseSave').addEventListener('click', function () {
            var keys = function (sel) { return Array.prototype.map.call(body.querySelectorAll(sel), function (li) { return li.getAttribute('data-key'); }); };
            var hidden = Array.prototype.filter.call(body.querySelectorAll('.dashboard-customise-item'), function (li) {
                return !li.querySelector('input[type="checkbox"]').checked;
            }).map(function (li) { return li.getAttribute('data-key'); });
            send('POST', modal.getAttribute('data-save'), {
                category: category,
                order: keys('#dashboardCustomiseCards > li').concat(keys('#dashboardCustomiseModules > li')),
                hidden: hidden
            });
        });
        modal.querySelector('#dashboardCustomiseReset').addEventListener('click', function () {
            send('DELETE', modal.getAttribute('data-reset'), { category: category });
        });
    })();
</script>
@endif
