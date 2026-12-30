{{-- $filters: [label, shown value, width px], or on a live report [label, selected key, width px, query name,
     options key => text]; $actions: names from the list below, in order; $downloads: pdf / excel => URL. --}}
<div class="rep-card rep-toolbar">
    <span class="rep-toolbar-label">Filter</span>
    @foreach ($filters as $filter)
        @php [$label, $value, $width] = $filter; @endphp
        <label class="rep-filter" style="width: {{ $width }}px">
            <span>{{ $label }}</span>
            @isset($filter[3])
                <select class="form-select" aria-label="{{ $label }}" name="{{ $filter[3] }}" data-rep-filter>
                    @foreach ($filter[4] as $key => $text)
                        <option value="{{ $key }}" @selected((string) $key === (string) $value)>{{ $text }}</option>
                    @endforeach
                </select>
            @else
                <select class="form-select" aria-label="{{ $label }}"><option>{{ $value }}</option></select>
            @endisset
        </label>
    @endforeach
    <div class="rep-actions">
        @foreach ($actions ?? ['pdf', 'excel', 'print'] as $action)
            @switch ($action)
                @case('pdf')
                    @isset($downloads['pdf'])
                        <a class="rep-btn" href="{{ $downloads['pdf'] }}"><i class="bi bi-download" aria-hidden="true"></i>PDF</a>
                    @else
                        <button type="button" class="rep-btn" data-rep-soon><i class="bi bi-download" aria-hidden="true"></i>PDF</button>
                    @endisset
                    @break
                @case('excel')
                    @isset($downloads['excel'])
                        <a class="rep-btn" href="{{ $downloads['excel'] }}"><i class="bi bi-table" aria-hidden="true"></i>Excel</a>
                    @else
                        <button type="button" class="rep-btn" data-rep-soon><i class="bi bi-table" aria-hidden="true"></i>Excel</button>
                    @endisset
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
