<table class="signs"><tr>
    @foreach ($report['signatures'] as $s)
        <td>
            @if ($s['path'])<img src="{{ $s['path'] }}" style="height: 11mm; width: auto; max-width: 45mm;">@else<div style="height: 11mm">&nbsp;</div>@endif
            <div>______________________________</div>
            <b>{{ $s['name'] ?: ' ' }}</b><br><span class="muted">{{ $s['role'] }}</span>
        </td>
    @endforeach
</tr></table>
