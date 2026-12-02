@php($bill = $protocolRequest->bill)
<table class="programme-dt-table bill-details-table">
  <tbody>
    <tr><th>Request ID</th><td>{{ $protocolRequest->request_number }}</td></tr>

    @if ($protocolRequest->request_type === 'vehicle')
      <tr><th>Vehicle Number</th><td>{{ $protocolRequest->vehicleDriver?->vehicle_no ?? '—' }}</td></tr>
      <tr><th>Vehicle Name</th><td>{{ $protocolRequest->vehicleDriver?->vehicle_name ?? '—' }}</td></tr>
      <tr><th>Driver</th><td>{{ $protocolRequest->vehicleDriver?->driver_name ?? '—' }}</td></tr>
      <tr><th>Driver Number</th><td>{{ $protocolRequest->vehicleDriver?->driver_number ?? '—' }}</td></tr>
      <tr><th>Start Meter Reading</th><td>{{ number_format((float) $bill->meter_start, 2) }} km</td></tr>
      <tr><th>End Meter Reading</th><td>{{ number_format((float) $bill->meter_end, 2) }} km</td></tr>
      <tr><th>Total Distance</th><td>{{ number_format((float) $bill->total_km, 2) }} km</td></tr>
      <tr><th>Price per km</th><td>{{ $bill->currency }} {{ number_format((float) $bill->rate_per_km, 2) }}</td></tr>
    @else
      <tr><th>Guest House</th><td>{{ $protocolRequest->requestable?->assignedGuestHouse?->building_name ?? '—' }}</td></tr>
      <tr><th>Room Numbers</th><td>{{ $protocolRequest->requestable?->assignedRoomLabels()->implode(', ') ?: '—' }}</td></tr>
      <tr><th>Date From</th><td>{{ $bill->stay_date_from?->format('d M Y') ?? '—' }}</td></tr>
      <tr><th>Date To</th><td>{{ $bill->stay_date_to?->format('d M Y') ?? '—' }}</td></tr>
      <tr><th>Room Count</th><td>{{ $protocolRequest->requestable?->no_of_rooms ?? '—' }}</td></tr>
      <tr><th>Billable Days</th><td>{{ $bill->billable_days ?? '—' }}</td></tr>
      <tr><th>Price per day</th><td>{{ $bill->currency }} {{ number_format((float) $bill->rate_per_day, 2) }}</td></tr>
    @endif

    <tr><th>Total Bill</th><td><strong>{{ $bill->currency }} {{ number_format((float) $bill->total_amount, 2) }}</strong></td></tr>
  </tbody>
</table>
