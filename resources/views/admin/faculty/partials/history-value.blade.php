{{-- One value of a Change History field (previous or updated), on screen and in print.
     $value   string|null, or for experience fields a list with one value per experience row
     $list    the value is an experience list
     $unknown the value was never recorded (history rows written before 2026-12-16)
     $file    the value describes what happened to an uploaded file, not the file itself --}}
@if($unknown ?? false)
    <span class="fh-muted fst-italic">Not recorded</span>
@elseif($list ?? false)
    @php $items = is_array($value) ? array_values($value) : []; @endphp
    @if(count($items) === 0)
        <span class="fh-muted">-</span>
    @elseif(count($items) === 1)
        {{ filled($items[0]) ? $items[0] : '-' }}
    @else
        @foreach($items as $i => $item)
            <div class="fh-list-item">{{ $i + 1 }}. {{ filled($item) ? $item : '-' }}</div>
        @endforeach
    @endif
@elseif($file ?? false)
    <span class="fst-italic">{{ $value }}</span>
@else
    {{ filled($value) ? $value : '-' }}
@endif
