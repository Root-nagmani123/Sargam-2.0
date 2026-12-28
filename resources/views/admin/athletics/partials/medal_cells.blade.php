{{-- Gold / Silver / Bronze / Total Medals cells. $row (gold, silver, bronze, total), $link (fn(medal): url|null, optional). --}}
@foreach (['gold', 'silver', 'bronze'] as $medal)
    <td class="text-center" data-order="{{ (int) $row->{$medal} }}">
        @if (isset($link) && $row->{$medal} > 0)
            <a class="am-count-link" href="{{ $link($medal) }}">{{ (int) $row->{$medal} }}</a>
        @else
            {{ (int) $row->{$medal} }}
        @endif
    </td>
@endforeach
<td class="text-center" data-order="{{ (int) $row->total }}">{{ (int) $row->total }}</td>
