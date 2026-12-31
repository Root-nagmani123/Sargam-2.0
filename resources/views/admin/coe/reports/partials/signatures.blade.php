{{-- $signs: [name, designation, signed date, image?]; one alone sits on the right. A null date = not signed:
     no "Digitally signed". Image (4th, optional) = a data URI from Signature Master, shown above the line;
     without it and without a date, a blank line to sign on. $section: the footer's COE section (default Reports). --}}
<div class="rep-signs {{ count($signs) === 1 ? 'rep-signs--end' : '' }}">
    @foreach ($signs as $sg)
        @php([$name, $role, $date] = $sg)
        <div class="rep-sign">
            @if (! empty($sg[3]))
                <img src="{{ $sg[3] }}" alt="Signature of {{ $name }}" style="height: 34px; width: auto; max-width: 150px;">
            @elseif ($date)
                <img src="{{ asset('images/coe-reports/signature-sample.svg') }}" alt="" width="130" height="34">
            @else
                <div style="height: 34px"></div>
            @endif
            <hr>
            <b>{{ $name }}</b>
            <span>{{ $role }}</span>
            @if ($date)
                <small class="rep-sign-ok">Digitally signed · {{ $date }}</small>
            @endif
        </div>
    @endforeach
</div>
<div class="rep-foot">System-generated from Sargam 2.0 › COE › {{ $section ?? 'Reports' }}.{{ ($section ?? 'Reports') === 'Reports' ? ' Digital signatures are fetched from the Signature Master.' : ' Signatures are fetched from the Signature Master.' }} Page 1 of 1</div>
