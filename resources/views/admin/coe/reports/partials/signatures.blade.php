{{-- $signs: [name, designation, signed date]; one alone sits on the right. A null date = not signed:
     a blank line to sign on, no "Digitally signed". $section: the footer's COE section (default Reports). --}}
<div class="rep-signs {{ count($signs) === 1 ? 'rep-signs--end' : '' }}">
    @foreach ($signs as [$name, $role, $date])
        <div class="rep-sign">
            @if ($date)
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
<div class="rep-foot">System-generated from Sargam 2.0 › COE › {{ $section ?? 'Reports' }}.{{ ($section ?? 'Reports') === 'Reports' ? ' Digital signatures are fetched from the Signature Master.' : ' Signatories as assigned in the Signature Master.' }} Page 1 of 1</div>
