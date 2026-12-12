@php
  $isTicketRequest = $protocolRequest->request_type === 'ticket';
  $mainGuest = $protocolRequest->batch?->mainGuest();
@endphp
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <title>Protocol Request {{ $protocolRequest->request_number }}</title>
  <style>
    @page {
      size: A4 {{ $isTicketRequest ? 'portrait' : 'landscape' }};
      margin: 14mm 14mm 18mm;
    }

    * { box-sizing: border-box; }
    body { color: #26364a; font-family: DejaVu Sans, sans-serif; font-size: 9px; line-height: 1.45; }
    .pdf-header { border-top: 5px solid #193653; border-bottom: 2px solid #d5a545; margin-bottom: 15px; padding: 11px 0 10px; }
    .academy-name { color: #193653; font-size: 16px; font-weight: bold; line-height: 1.3; }
    .academy-subtitle { color: #617188; font-size: 9px; margin-top: 3px; }
    .request-meta { border-collapse: collapse; margin-top: 12px; width: 100%; }
    .request-meta td { background: #f3f6fa; border: 1px solid #dce3ec; padding: 6px 8px; width: 25%; }
    .meta-label { color: #718096; display: block; font-size: 7px; text-transform: uppercase; }
    .meta-value { color: #193653; font-size: 9px; font-weight: bold; }
    .pr-card { border: 1px solid #dce3ec; margin-bottom: 10px; page-break-inside: auto; }
    .pr-card__body { padding: 9px 10px; }
    .pr-card__title { background: #f3f6fa; border-left: 3px solid #193653; color: #193653; font-size: 9px; font-weight: bold; letter-spacing: .4px; margin: 0 0 8px; padding: 6px 8px; page-break-after: avoid; text-transform: uppercase; }
    .pr-facts { line-height: 1.4; }
    .pr-facts > div { display: inline-block; margin: 0 0 6px; padding-right: 7px; vertical-align: top; width: 24%; word-wrap: break-word; }
    .pr-facts > div[style] { width: 100%; }
    .pr-fact__label { color: #6b7b90; display: block; font-size: 7px; margin-bottom: 2px; }
    .pr-fact__value { color: #26384d; font-size: 8px; font-weight: bold; word-wrap: break-word; }
    table { border-collapse: collapse; table-layout: fixed; width: 100%; }
    thead { display: table-header-group; }
    .programme-dt-table th, .programme-dt-table td { border: 1px solid #dce3ec; padding: 5px 6px; text-align: left; vertical-align: top; word-wrap: break-word; }
    .programme-dt-table th { background: #eaf0f6; color: #30455f; font-size: 7px; font-weight: bold; }
    .programme-dt-table td { color: #34445a; font-size: 7.5px; }
    .programme-dt-table tbody tr:nth-child(even) td { background: #f8fafc; }
    .programme-dt-table tr { page-break-inside: avoid; }
    .pr-guest-table th:nth-child(1) { width: 20%; }
    .pr-guest-table th:nth-child(2) { width: 6%; }
    .pr-guest-table th:nth-child(3) { width: 8%; }
    .pr-guest-table th:nth-child(4) { width: 14%; }
    .pr-guest-table th:nth-child(5) { width: 12%; }
    .pr-guest-table th:nth-child(6) { width: 16%; }
    .pr-guest-table th:nth-child(7) { width: 16%; }
    .pr-guest-table th:nth-child(8) { width: 8%; }
    .pr-vehicle-legs-table th:nth-child(1) { width: 17%; }
    .pr-vehicle-legs-table th:nth-child(2) { width: 17%; }
    .pr-vehicle-legs-table th:nth-child(3) { width: 18%; }
    .pr-vehicle-legs-table th:nth-child(4) { width: 18%; }
    .pr-vehicle-legs-table th:nth-child(5) { width: 8%; }
    .pr-vehicle-legs-table th:nth-child(6) { width: 22%; }
    .badge-status { background: #e5f5ec; border: 1px solid #b7dfc7; color: #17613b; display: inline-block; padding: 1px 5px; }
    .empty-state { color: #6b7b90; padding: 8px; }
    .traveller-card { background: #f3f6fa; border: 1px solid #dce3ec; margin-bottom: 14px; padding: 10px 12px; }
    .traveller-card table td { vertical-align: top; width: 50%; }
    .traveller-label { color: #6b7b90; display: block; font-size: 8px; text-transform: uppercase; }
    .traveller-value { color: #193653; display: block; font-size: 12px; font-weight: bold; margin-top: 3px; }
    .journey-card { border: 1px solid #cfd9e5; margin-bottom: 12px; page-break-inside: avoid; }
    .journey-heading { background: #eaf0f6; color: #193653; font-size: 11px; font-weight: bold; padding: 8px 10px; }
    .journey-date { color: #52657b; float: right; font-size: 9px; font-weight: normal; }
    .itinerary-table { border-collapse: collapse; width: 100%; }
    .itinerary-table th { background: #f7f9fc; border: 1px solid #dce3ec; color: #566a82; font-size: 8px; font-weight: bold; padding: 7px 8px; text-align: left; text-transform: uppercase; width: 33.333%; }
    .itinerary-table td { border: 1px solid #dce3ec; color: #26364a; font-size: 10px; padding: 9px 8px; vertical-align: top; }
    .itinerary-value { display: block; font-weight: bold; }
    .itinerary-subvalue { color: #617188; display: block; font-size: 8px; margin-top: 3px; }
    .journey-extra { background: #fbfcfe; border-top: 1px solid #dce3ec; padding: 7px 8px; }
    .journey-extra table td { padding: 3px 5px; vertical-align: top; width: 25%; }
    .journey-extra .pr-fact__value { font-size: 8px; }
    .journey-remarks { border-top: 1px solid #e4e9f0; color: #617188; padding: 7px 9px; }
    .ticket-summary { color: #52657b; margin: 0 0 12px; }
    .pdf-footer { border-top: 1px solid #dce3ec; bottom: -10mm; color: #7a8798; font-size: 7px; left: 0; padding-top: 5px; position: fixed; right: 0; }
    .pdf-footer td { border: 0; padding: 0; }
    .pdf-footer .page-number { text-align: right; }
    .pdf-footer .page-number:before { content: "Page " counter(page) " of " counter(pages); }
  </style>
</head>
<body>
  <header class="pdf-header">
    <div class="academy-name">Lal Bahadur Shastri National Academy of Administration</div>
    <div class="academy-subtitle">Mussoorie, Uttarakhand &nbsp;|&nbsp; Protocol Request</div>
    <table class="request-meta">
      <tr>
        <td><span class="meta-label">Request ID</span><span class="meta-value">{{ $protocolRequest->request_number }}</span></td>
        <td><span class="meta-label">Request Type</span><span class="meta-value">{{ $protocolRequest->typeLabel() }}</span></td>
        <td><span class="meta-label">Status</span><span class="meta-value">{{ ucfirst($protocolRequest->status) }}</span></td>
        <td><span class="meta-label">Raised On</span><span class="meta-value">{{ $protocolRequest->created_at?->format('d M Y') ?? '—' }}</span></td>
      </tr>
    </table>
  </header>

  @if ($isTicketRequest)
    <section class="traveller-card">
      <table>
        <tr>
          <td>
            <span class="traveller-label">Main Guest Name</span>
            <span class="traveller-value">{{ trim(($mainGuest?->salutation ?? '').' '.($mainGuest?->guest_name ?? '')) ?: '—' }}</span>
          </td>
          <td>
            <span class="traveller-label">Mobile</span>
            <span class="traveller-value">{{ $mainGuest?->mobile_no ?? '—' }}</span>
          </td>
        </tr>
      </table>
    </section>

    @if ($protocolRequest->purpose)
      <p class="ticket-summary"><strong>Purpose:</strong> {{ $protocolRequest->purpose }}</p>
    @endif

    @forelse ($protocolRequest->requestable->journeys as $journey)
      @php
        $serviceLabel = [
            'Air' => 'Flight',
            'Rail' => 'Train',
            'Bus' => 'Bus',
        ][$journey->ticket_type] ?? $journey->ticket_type;
      @endphp
      <section class="journey-card">
        <div class="journey-heading">
          {{ $journey->origin }} to {{ $journey->destination }}
          <span class="journey-date">{{ $journey->date_of_journey?->format('jS F Y') ?? '—' }}</span>
        </div>
        <table class="itinerary-table">
          <thead>
            <tr><th>Departure</th><th>{{ $serviceLabel }} &amp; No.</th><th>Arrival</th></tr>
          </thead>
          <tbody>
            <tr>
              <td><span class="itinerary-value">{{ $journey->origin }}</span></td>
              <td>
                <span class="itinerary-value">{{ $journey->train_flight_bus_name ?: $journey->ticket_type }}</span>
                <span class="itinerary-subvalue">{{ $journey->train_flight_bus_no ?? '—' }}</span>
              </td>
              <td><span class="itinerary-value">{{ $journey->destination }}</span></td>
            </tr>
          </tbody>
        </table>
        <div class="journey-extra">
          <table>
            <tr>
              <td><span class="pr-fact__label">Class</span><span class="pr-fact__value">{{ $journey->class ?? '—' }}</span></td>
              <td><span class="pr-fact__label">Quota</span><span class="pr-fact__value">{{ $journey->quota ?? '—' }}</span></td>
              <td><span class="pr-fact__label">Meal</span><span class="pr-fact__value">{{ $journey->meal_type ?? '—' }}</span></td>
              <td><span class="pr-fact__label">Payment By</span><span class="pr-fact__value">{{ $journey->payment_will_be_done_by ?? '—' }}</span></td>
            </tr>
          </table>
          <div class="pr-facts">
            <div><span class="pr-fact__label">Book if waitlisted</span><span class="pr-fact__value">{{ $journey->book_if_waiting ? 'Yes' : 'No' }}</span></div>
          </div>
        </div>
        @if ($journey->remarks)
          <div class="journey-remarks"><strong>Remarks:</strong> {{ $journey->remarks }}</div>
        @endif
      </section>
    @empty
      <div class="empty-state">No journey details recorded.</div>
    @endforelse
  @else
    @include('protocol::partials.request-detail')

    @if ($protocolRequest->bill)
      <section class="pr-card">
        <div class="pr-card__body">
          <h3 class="pr-card__title">Generated Bill Details</h3>
          @include('protocol::partials.bill-pdf-details')
        </div>
      </section>
    @endif
  @endif

  <footer class="pdf-footer">
    <table>
      <tr>
        <td>Lal Bahadur Shastri National Academy of Administration &nbsp;|&nbsp; Official Use</td>
        <td class="page-number"></td>
      </tr>
    </table>
  </footer>
</body>
</html>
