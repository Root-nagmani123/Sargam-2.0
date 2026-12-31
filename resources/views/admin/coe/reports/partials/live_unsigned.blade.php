{{-- Above the sheet: the signatories Signature Master has no Active row (or image) for. --}}
@php $unsigned = collect($signatures)->whereNull('path')->pluck('as'); @endphp
@if ($unsigned->isNotEmpty())
    <div class="rep-note rep-note--amber">No Active signature in Signature Master for: {{ $unsigned->implode(', ') }}. The line is left blank on the report.</div>
@endif
