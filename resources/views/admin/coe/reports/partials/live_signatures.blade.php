{{-- $signatures (ReportSignatures): image, or a blank line to sign by hand. Inlined: a report reader need not hold a permission for the signature file route. --}}
<div class="rep-signs">
    @foreach ($signatures as $s)
        <div class="rep-sign">
            @if ($s['path'])
                <img class="rep-sign-img" src="data:{{ mime_content_type($s['path']) }};base64,{{ base64_encode(file_get_contents($s['path'])) }}" alt="Signature of {{ $s['name'] }}">
            @else
                <div class="rep-sign-blank"></div>
            @endif
            <hr>
            <b>{{ $s['name'] }}</b>
            <span>{{ $s['role'] }}</span>
        </div>
    @endforeach
</div>
<div class="rep-foot">System-generated from Sargam 2.0 › COE › Reports. Signatures are fetched from the Signature Master.</div>
