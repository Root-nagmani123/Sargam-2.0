{{-- $signs: [name, designation, signed date]; one alone sits on the right. --}}
<div class="rep-signs {{ count($signs) === 1 ? 'rep-signs--end' : '' }}">
    @foreach ($signs as [$name, $role, $date])
        <div class="rep-sign">
            <img src="{{ asset('images/coe-reports/signature-sample.svg') }}" alt="" width="130" height="34">
            <hr>
            <b>{{ $name }}</b>
            <span>{{ $role }}</span>
            <small class="rep-sign-ok">Digitally signed · {{ $date }}</small>
        </div>
    @endforeach
</div>
<div class="rep-foot">System-generated from Sargam 2.0 › COE › Reports. Digital signatures are fetched from the Signature Master. Page 1 of 1</div>
