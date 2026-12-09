{{-- FC / Phase-I / Phase-II signatures: Prepared By (UDC), Compared By (AAO / Assistant), Controller of
     Examinations with the day they signed. Each place stays blank until that person verifies. --}}
<div class="mt-signs">
    @foreach ($signatories as $designation => $caption)
        @php $sig = $signatures->get($designation); @endphp
        <div class="mt-sign">
            <div class="mt-sign-cap">{{ $designation === 'COE' ? '' : $caption.':' }}&nbsp;</div>
            @if ($sig)
                <img src="{{ isset($sigSrc) ? $sigSrc($sig) : route('admin.coe.signature-master.file', ['signature' => $sig->pk]) }}" alt="Signature of {{ $sig->person_name }}">
                <div>[{{ $sig->person_name }}]</div>
            @elseif (! $m['published'])
                <div class="ms-sign-empty"></div>
            @else
                <div class="ms-sign-empty">No active {{ $designation }} signature in Signature Master</div>
            @endif
            <div>{{ \App\Services\COE\MarksheetService::signedAsLabel($sig, $designation) }}</div>
            @if ($designation === 'COE' && ! empty($m['published_on']))
                <div>{{ $m['published_on'] }}</div>
            @endif
        </div>
    @endforeach
</div>
