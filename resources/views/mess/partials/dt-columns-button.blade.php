{{--
    Moves the Columns dropdown that mess-column-manager.js injects (into .dataTables_filter)
    into the page toolbar slot [data-mess-cols-for="<tableId>"] and gives it the shared
    .programme-dt-btn-columns chrome. Usage: @include('mess.partials.dt-columns-button', ['tableId' => '…'])
--}}
<script>
(function () {
    var tableId = @json($tableId);
    var tries = 0;
    (function relocate() {
        var btn = document.getElementById('messColManagerDropdown-' + tableId);
        var mount = document.querySelector('[data-mess-cols-for="' + tableId + '"]');
        if (!btn || !mount) {
            if (++tries < 200) setTimeout(relocate, 50);
            return;
        }
        btn.classList.remove('btn-outline-secondary', 'btn-sm', 'rounded-1');
        btn.classList.add('programme-dt-btn-columns');
        var icon = btn.querySelector('i');
        if (icon) {
            icon.className = 'bi bi-layout-three-columns';
            icon.textContent = '';
            icon.removeAttribute('style');
            icon.setAttribute('aria-hidden', 'true');
            btn.appendChild(icon);
        }
        mount.appendChild(btn.closest('.mess-col-manager-dropdown'));
    })();
})();
</script>
