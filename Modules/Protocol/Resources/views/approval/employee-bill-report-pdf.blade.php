<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <title>Protocol Employee Bill Report</title>
  <style>
    @page { size: A4 portrait; margin: 11mm 12mm 16mm; }
    * { box-sizing: border-box; }
    body { color: #26364a; font-family: DejaVu Sans, sans-serif; font-size: 9px; line-height: 1.45; }
    .report-header { border-top: 5px solid #193653; border-bottom: 2px solid #d5a545; margin-bottom: 14px; padding: 11px 0 10px; }
    .academy-name { color: #193653; font-size: 16px; font-weight: bold; }
    .report-title { color: #40546d; font-size: 11px; margin-top: 3px; }
    .report-meta, .summary, .details, .journeys { border-collapse: collapse; width: 100%; }
    .report-meta { margin-top: 12px; }
    .report-meta td { background: #f3f6fa; border: 1px solid #dce3ec; padding: 6px 7px; width: 25%; }
    .meta-label { color: #718096; display: block; font-size: 7px; text-transform: uppercase; }
    .meta-value { color: #193653; font-size: 9px; font-weight: bold; }
    .summary { margin: 0 0 14px; }
    .summary td { background: #eaf0f6; border: 1px solid #dce3ec; padding: 8px 10px; width: 50%; }
    .summary strong { color: #193653; font-size: 13px; }
    .bill-card { border: 1px solid #ccd7e4; margin: 0 0 12px; page-break-inside: avoid; }
    .bill-heading { background: #193653; color: #fff; padding: 8px 10px; }
    .bill-heading table td { border: 0; color: #fff; padding: 0; vertical-align: middle; }
    .bill-heading .request-number { font-size: 10px; font-weight: bold; }
    .bill-heading .bill-type { text-align: center; }
    .bill-heading .bill-date { text-align: right; }
    .bill-body { padding: 9px 10px; }
    .employee-name { color: #193653; font-size: 10px; font-weight: bold; margin-bottom: 8px; }
    .request-context { color: #53657b; margin: -3px 0 7px; }
    .section-title { background: #f1f5f9; border-left: 3px solid #d5a545; color: #193653; font-size: 8px; font-weight: bold; letter-spacing: .3px; margin: 8px 0 5px; padding: 5px 7px; text-transform: uppercase; }
    .details th, .details td, .journeys th, .journeys td { border: 1px solid #dce3ec; padding: 5px 6px; text-align: left; vertical-align: top; }
    .details th { background: #f7f9fc; color: #53657b; font-weight: normal; width: 25%; }
    .details td { width: 25%; }
    .journeys th { background: #eaf0f6; color: #30455f; font-size: 7px; }
    .journeys td { font-size: 8px; }
    .total-table { border-collapse: collapse; margin-top: 8px; width: 100%; }
    .total-table td { border: 1px solid #193653; background: #193653; color: #fff; font-size: 11px; font-weight: bold; padding: 7px 8px; }
    .total-table td:last-child { text-align: right; }
    .empty-state { border: 1px dashed #b9c5d3; color: #617188; padding: 20px; text-align: center; }
    .footer { border-top: 1px solid #dce3ec; bottom: -10mm; color: #7a8798; font-size: 7px; left: 0; padding-top: 5px; position: fixed; right: 0; }
    .footer table { border-collapse: collapse; width: 100%; }
    .footer td { padding: 0; }
    .footer td:last-child { text-align: right; }
  </style>
</head>
<body>
  <header class="report-header">
    <div class="academy-name">Lal Bahadur Shastri National Academy of Administration</div>
    <div class="report-title">Mussoorie, Uttarakhand &nbsp;|&nbsp; Employee Bill Report</div>
    <table class="report-meta">
      <tr>
        <td><span class="meta-label">Bill Generated Period</span><span class="meta-value">{{ $startDate->format('d M Y') }} – {{ $endDate->format('d M Y') }}</span></td>
        <td><span class="meta-label">Requester</span><span class="meta-value">{{ $employeeFilter }}</span></td>
        <td><span class="meta-label">Request Type</span><span class="meta-value">{{ $requestTypeFilter }}</span></td>
        <td><span class="meta-label">Generated On</span><span class="meta-value">{{ now()->format('d M Y, h:i A') }}</span></td>
      </tr>
    </table>
  </header>

  <table class="summary">
    <tr>
      <td><span class="meta-label">Bills Included</span><strong>{{ count($reportRows) }}</strong></td>
      <td><span class="meta-label">Grand Total</span><strong>INR {{ number_format($grandTotal, 2) }}</strong></td>
    </tr>
  </table>

  @forelse ($reportRows as $row)
    @php
      $request = $row['request'];
      $bill = $request->bill;
      $guest = $row['main_guest'];
      $guestName = trim(($guest?->salutation ?? '').' '.($guest?->guest_name ?? ''));
    @endphp
    <section class="bill-card" style="{{ $loop->first ? '' : 'page-break-before: always;' }}">
      <div class="bill-heading">
        <table>
          <tr>
            <td class="request-number">{{ $request->request_number }}</td>
            <td class="bill-type">{{ $request->typeLabel() }} Bill</td>
            <td class="bill-date">Generated {{ $bill->created_at?->format('d M Y') ?? '—' }}</td>
          </tr>
        </table>
      </div>
      <div class="bill-body">
        <div class="employee-name">Requester: {{ $row['employee_name'] }}{{ $request->employeeDepartment?->department_name ? ' · '.$request->employeeDepartment->department_name : '' }}</div>
        <div class="request-context">
          Request Date: {{ $request->created_at?->format('d M Y') ?? '—' }}
          &nbsp;|&nbsp; Purpose: {{ $request->batch?->purpose === 'Other' ? ($request->batch?->other_purpose ?: 'Other') : ($request->batch?->purpose ?? '—') }}
        </div>
        <div class="section-title">Main Guest</div>
        <table class="details">
          <tr>
            <th>Name</th><td>{{ $guestName !== '' ? $guestName : '—' }}</td>
            <th>Mobile</th><td>{{ $guest?->mobile_no ?? '—' }}</td>
          </tr>
          <tr>
            <th>Designation</th><td>{{ $guest?->designation ?? '—' }}</td>
            <th>Age / Sex</th><td>{{ $guest?->age ?? '—' }} / {{ $guest?->sex ?? '—' }}</td>
          </tr>
          <tr>
            <th>Email</th><td colspan="3">{{ $guest?->email_id ?? '—' }}</td>
          </tr>
        </table>

        @if ($request->request_type === 'guesthouse')
          @php($guestHouse = $request->requestable)
          <div class="section-title">Guest House Details</div>
          <table class="details">
            <tr>
              <th>Guest House</th><td>{{ $guestHouse?->assignedGuestHouse?->building_name ?? '—' }}</td>
              <th>Room Numbers</th><td>{{ $guestHouse?->assignedRoomLabels()->implode(', ') ?: '—' }}</td>
            </tr>
            <tr>
              <th>Stay From</th><td>{{ $bill->stay_date_from?->format('d M Y') ?? '—' }}</td>
              <th>Stay To</th><td>{{ $bill->stay_date_to?->format('d M Y') ?? '—' }}</td>
            </tr>
            <tr>
              <th>Rooms / Guests</th><td>{{ $guestHouse?->no_of_rooms ?? '—' }} / {{ $guestHouse?->no_of_guests ?? '—' }}</td>
              <th>Caretaker</th><td>{{ $guestHouse?->caretaker?->name ?? '—' }}{{ $guestHouse?->caretaker?->mobile ? ' · '.$guestHouse->caretaker->mobile : '' }}</td>
            </tr>
          </table>
          <table class="details" style="margin-top: 6px;">
            <tr>
              <th>Billable Days</th><td>{{ $bill->billable_days ?? '—' }}</td>
              <th>Daily Rate (All Rooms)</th><td>{{ $bill->currency ?? 'INR' }} {{ number_format((float) $bill->rate_per_day, 2) }}</td>
            </tr>
          </table>
        @elseif ($request->request_type === 'vehicle')
          @php($vehiclePass = $request->requestable)
          <div class="section-title">Vehicle Details</div>
          <table class="details">
            <tr>
              <th>Vehicle Type</th><td>{{ $vehiclePass?->vehicleType?->name ?? $vehiclePass?->vehicle?->vehicle_name ?? '—' }}</td>
              <th>One Way</th><td>{{ $vehiclePass?->one_way_booking ? 'Yes' : 'No' }}</td>
            </tr>
            <tr>
              <th>Assigned Vehicle</th><td>{{ $request->vehicleDriver?->vehicle_name ?? '—' }}{{ $request->vehicleDriver?->vehicle_no ? ' · '.$request->vehicleDriver->vehicle_no : '' }}</td>
              <th>Driver</th><td>{{ $request->vehicleDriver?->driver_name ?? '—' }}{{ $request->vehicleDriver?->driver_number ? ' · '.$request->vehicleDriver->driver_number : '' }}</td>
            </tr>
            <tr>
              <th>Meter Start / End</th><td>{{ number_format((float) $bill->meter_start, 2) }} / {{ number_format((float) $bill->meter_end, 2) }} km</td>
              <th>Total Distance</th><td>{{ number_format((float) $bill->total_km, 2) }} km</td>
            </tr>
            <tr>
              <th>Rate per km</th><td>{{ $bill->currency ?? 'INR' }} {{ number_format((float) $bill->rate_per_km, 2) }}</td>
              <th>Payment By</th><td>{{ $vehiclePass?->payment_will_be_done_by ?? '—' }}</td>
            </tr>
          </table>
          @if ($vehiclePass?->legs?->isNotEmpty())
            <div class="section-title">Journey Details</div>
            <table class="journeys">
              <thead>
                <tr><th>From</th><th>To</th><th>Pickup</th><th>Drop</th><th>Persons</th><th>Schedule / Remarks</th></tr>
              </thead>
              <tbody>
                @foreach ($vehiclePass->legs as $leg)
                  <tr>
                    <td>{{ $leg->date_time_from?->format('d M Y, h:i A') ?? '—' }}</td>
                    <td>{{ $leg->date_time_to?->format('d M Y, h:i A') ?? '—' }}</td>
                    @if($leg->pickupLabel() === $leg->dropLabel())
                      <td colspan="2"><strong>Pickup / Drop:</strong> {{ $leg->pickupLabel() }}</td>
                    @else
                      <td>{{ $leg->pickupLabel() }}</td>
                      <td>{{ $leg->dropLabel() }}</td>
                    @endif
                    <td>{{ $leg->no_of_persons }}</td>
                    <td>{{ $leg->remarks ?? '—' }}</td>
                  </tr>
                @endforeach
              </tbody>
            </table>
          @endif
        @endif

        <table class="total-table">
          <tr><td>Total Bill</td><td>{{ $bill->currency ?? 'INR' }} {{ number_format((float) $bill->total_amount, 2) }}</td></tr>
        </table>
      </div>
    </section>
  @empty
    <div class="empty-state">No generated bills matched the selected filters and date range.</div>
  @endforelse

  <footer class="footer">
    <table><tr><td>Lal Bahadur Shastri National Academy of Administration &nbsp;|&nbsp; Official Use</td><td>Protocol Employee Bill Report</td></tr></table>
  </footer>
</body>
</html>
