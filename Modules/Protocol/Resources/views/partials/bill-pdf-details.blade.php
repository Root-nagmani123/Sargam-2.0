@php($bill = $protocolRequest->bill)
@php($mainGuest = $protocolRequest->batch?->guests?->firstWhere('is_main_guest', true))
<table class="programme-dt-table bill-details-table">
  <tbody>
    @if ($protocolRequest->request_type === 'vehicle')
      <tr class="section-row"><td colspan="2">Guest Details</td></tr>
      <tr><th>Main Guest Name</th><td>{{ $mainGuest?->guest_name ?? '—' }}</td></tr>
      <tr><th>Main Guest Mobile</th><td>{{ $mainGuest?->mobile_no ?? '—' }}</td></tr>
      <tr class="section-row"><td colspan="2">Vehicle and Journey Details</td></tr>
      <tr><th>Vehicle Number</th><td>{{ $protocolRequest->vehicleDriver?->vehicle_no ?? '—' }}</td></tr>
      <tr><th>Vehicle Name</th><td>{{ $protocolRequest->vehicleDriver?->vehicle_name ?? '—' }}</td></tr>
      <tr><th>Driver</th><td>{{ $protocolRequest->vehicleDriver?->driver_name ?? '—' }}</td></tr>
      <tr><th>Driver Number</th><td>{{ $protocolRequest->vehicleDriver?->driver_number ?? '—' }}</td></tr>
      <tr><th>Start Meter Reading</th><td>{{ number_format((float) $bill->meter_start, 2) }} km</td></tr>
      <tr><th>End Meter Reading</th><td>{{ number_format((float) $bill->meter_end, 2) }} km</td></tr>
      <tr><th>Total Distance</th><td>{{ number_format((float) $bill->total_km, 2) }} km</td></tr>
      <tr><th>Price per km</th><td>{{ $bill->currency }} {{ number_format((float) $bill->rate_per_km, 2) }}</td></tr>
      <tr class="section-row"><td colspan="2">Bill Summary</td></tr>
    @else
      <tr class="section-row"><td colspan="2">Guest and Stay Details</td></tr>
      <tr><th>Main Guest Name</th><td>{{ $mainGuest?->guest_name ?? '—' }}</td></tr>
      <tr><th>Main Guest Mobile</th><td>{{ $mainGuest?->mobile_no ?? '—' }}</td></tr>
      <tr><th>Guest House</th><td>{{ $protocolRequest->requestable?->assignedGuestHouse?->building_name ?? '—' }}</td></tr>
      <tr><th>Room Numbers</th><td>{{ $protocolRequest->requestable?->assignedRoomLabels()->implode(', ') ?: '—' }}</td></tr>
      <tr><th>Caretaker</th><td>{{ $protocolRequest->requestable?->caretaker?->name ?? '—' }}</td></tr>
      <tr><th>Caretaker Mobile</th><td>{{ $protocolRequest->requestable?->caretaker?->mobile ?? '—' }}</td></tr>
      <tr><th>Date From</th><td>{{ $bill->stay_date_from?->format('d M Y') ?? '—' }}</td></tr>
      <tr><th>Date To</th><td>{{ $bill->stay_date_to?->format('d M Y') ?? '—' }}</td></tr>
      <tr><th>Room Count</th><td>{{ $protocolRequest->requestable?->no_of_rooms ?? '—' }}</td></tr>
      <tr class="section-row"><td colspan="2">Bill Summary</td></tr>
      <tr><th>Billable Days</th><td>{{ $bill->billable_days ?? '—' }}</td></tr>
      <tr><th>Daily Rate (All Rooms)</th><td>{{ $bill->currency }} {{ number_format((float) $bill->rate_per_day, 2) }}</td></tr>
    @endif

    <tr class="total-row"><th>Total Bill</th><td>{{ $bill->currency }} {{ number_format((float) $bill->total_amount, 2) }}</td></tr>
  </tbody>
</table>
