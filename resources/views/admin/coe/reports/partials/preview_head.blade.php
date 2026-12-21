{{-- $chips: [text, colour: '' (blue) | green | amber]. --}}
<div class="rep-preview-head">
    <h2>{{ $heading ?? 'Report preview' }}</h2>
    @foreach ($chips as [$text, $colour])
        <span class="rep-chip {{ $colour ? 'rep-chip--'.$colour : '' }}">{{ $text }}</span>
    @endforeach
</div>
