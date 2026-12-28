{{-- ENTRANCE / SPEAKER of an exam hall's seat map, at one end of it.
     $at = 'top' | 'bottom'; $layout = App\Services\COE\SeatLayout::build(), which says where
     each one is (as drawn in the room's Excel; entrance top, podium bottom by default).
     The entrance is always the outer one. --}}
@if ($at === 'bottom' && $layout['podium'] === 'bottom')
    <div class="vsp-podium"><i class="bi bi-volume-up-fill" aria-hidden="true"></i>SPEAKER / PODIUM</div>
@endif
@if ($layout['entrance'] === $at)
    @php $arrow = $at === 'top' ? 'bi-arrow-down' : 'bi-arrow-up'; @endphp
    <div class="vsp-entrance"><i class="bi {{ $arrow }}" aria-hidden="true"></i>ENTRANCE<i class="bi {{ $arrow }}" aria-hidden="true"></i></div>
@endif
@if ($at === 'top' && $layout['podium'] === 'top')
    <div class="vsp-podium vsp-podium--top"><i class="bi bi-volume-up-fill" aria-hidden="true"></i>SPEAKER / PODIUM</div>
@endif
