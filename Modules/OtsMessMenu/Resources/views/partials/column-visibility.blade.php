{{-- Columns modal. Include after $dataTable->scripts(): it needs the initialised table ($tableId). --}}
<div class="modal fade" id="messMenuColumnModal" tabindex="-1" aria-labelledby="messMenuColumnModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content ds-modal">
            <div class="modal-header">
                <h5 class="modal-title" id="messMenuColumnModalLabel">Column Visibility</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body"><div class="row g-3" id="messMenuColumnToggleGrid"></div></div>
        </div>
    </div>
</div>
<script>
$(function () {
    const dt = $('#' + @json($tableId)).DataTable();
    const storageKey = @json('sargam.' . $tableId . '.hiddenCols.' . auth()->id());
    let hidden = [];
    try {
        const saved = JSON.parse(localStorage.getItem(storageKey));
        if (Array.isArray(saved)) hidden = saved;
    } catch (e) { /* storage blocked or corrupt: show every column */ }

    dt.columns().every(function () {
        const column = this;
        // Labels, not indexes: a column added later must not hide a different one
        const label = $(column.header()).text().trim();
        const visible = !hidden.includes(label);
        column.visible(visible, false);
        const checkbox = $('<input type="checkbox" class="form-check-input m-0">').prop('checked', visible).on('change', function () {
            hidden = hidden.filter(name => name !== label);
            if (!this.checked) hidden.push(label);
            try { localStorage.setItem(storageKey, JSON.stringify(hidden)); } catch (e) { /* not remembered */ }
            column.visible(this.checked);
        });
        $('<div class="col-12 col-sm-6 col-md-4">').append(
            $('<label class="colvis-item d-flex align-items-center gap-2 border rounded-1 px-3 py-2 mb-0 w-100">').append(checkbox, $('<span>').text(label))
        ).appendTo('#messMenuColumnToggleGrid');
    });
    dt.columns.adjust();

    // For the export links; empty when nothing is hidden, which the server reads as every column
    window.messMenuVisibleColumns = function () {
        const indexes = dt.columns().indexes().toArray();
        const shown = indexes.filter(index => dt.column(index).visible());
        return shown.length === indexes.length ? '' : shown.map(index => dt.column(index).dataSrc()).join(',');
    };
});
</script>
