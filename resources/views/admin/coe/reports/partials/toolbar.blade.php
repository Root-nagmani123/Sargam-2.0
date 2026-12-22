{{-- $filters: [label, shown value, width px]; $actions: names from the list below, in order. --}}
<div class="rep-card rep-toolbar">
    <span class="rep-toolbar-label">Filter</span>
    @foreach ($filters as [$label, $value, $width])
        <label class="rep-filter" style="width: {{ $width }}px">
            <span>{{ $label }}</span>
            <select class="form-select" aria-label="{{ $label }}"><option>{{ $value }}</option></select>
        </label>
    @endforeach
    <div class="rep-actions">
        @foreach ($actions ?? ['pdf', 'excel', 'print'] as $action)
            @switch ($action)
                @case('pdf')
                    <button type="button" class="rep-btn" data-rep-soon><i class="bi bi-download" aria-hidden="true"></i>PDF</button>
                    @break
                @case('excel')
                    <button type="button" class="rep-btn" data-rep-soon><i class="bi bi-table" aria-hidden="true"></i>Excel</button>
                    @break
                @case('download-all')
                    <button type="button" class="rep-btn" data-rep-soon><i class="bi bi-download" aria-hidden="true"></i>Download all</button>
                    @break
                @case('zip')
                    <button type="button" class="rep-btn rep-btn--primary" data-rep-soon><i class="bi bi-download" aria-hidden="true"></i>Generate all (ZIP)</button>
                    @break
                @case('print')
                    <button type="button" class="rep-btn rep-btn--primary" data-rep-print><i class="bi bi-printer" aria-hidden="true"></i>Print</button>
                    @break
            @endswitch
        @endforeach
    </div>
</div>
