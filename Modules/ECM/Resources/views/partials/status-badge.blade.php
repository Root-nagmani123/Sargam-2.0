{{-- Expects: $record (any ECM model using Concerns\HasStatus) --}}
<span class="badge rounded-pill px-3 py-2 {{ $record->isActive() ? 'bg-success' : 'bg-danger' }}">
    {{ $record->statusLabel() }}
</span>
