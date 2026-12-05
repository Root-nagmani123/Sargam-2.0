{{-- Status column of the Registration forms grid: display-only badge; the switch is in Action. --}}
<span class="ds-status {{ $visible ? 'ds-status--success' : 'ds-status--danger' }}">{{ $visible ? 'Active' : 'Inactive' }}</span>
