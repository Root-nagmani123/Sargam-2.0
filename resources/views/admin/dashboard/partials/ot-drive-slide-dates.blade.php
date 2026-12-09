{{-- Date box shared by the drive banner's slides. Takes $openAt and $closeAt (Carbon or null):
     both → START DATE → END DATE; only $closeAt → END DATE alone; no $closeAt → nothing. --}}
@if (!empty($closeAt))
<div class="ot-drive-slide__dates">
    @if (!empty($openAt))
    <div>
        <span class="ot-drive-slide__label">Start date</span>
        <span class="ot-drive-slide__date"><i class="bi bi-calendar4" aria-hidden="true"></i>{{ $openAt->format('d M Y') }}</span>
        <span class="ot-drive-slide__time">{{ $openAt->format('h:i A') }}</span>
    </div>
    <i class="bi bi-arrow-right ot-drive-slide__arrow" aria-hidden="true"></i>
    @endif
    <div>
        <span class="ot-drive-slide__label">End date</span>
        <span class="ot-drive-slide__date"><i class="bi bi-calendar4" aria-hidden="true"></i>{{ $closeAt->format('d M Y') }}</span>
        <span class="ot-drive-slide__time">{{ $closeAt->format('h:i A') }}</span>
    </div>
</div>
@endif
