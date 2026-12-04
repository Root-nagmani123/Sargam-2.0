<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <title>{{ $protocolRequest->request_type === 'guesthouse' ? 'LBSNAA PROTOCOL GUEST HOUSE BILL' : 'LBSNAA PROTOCOL VEHICLE BILL' }}</title>
  <style>
    @page { size: A4 portrait; margin: 18mm; }
    * { box-sizing: border-box; }
    body { color: #243247; font-family: DejaVu Sans, sans-serif; font-size: 11px; line-height: 1.5; }
    .bill-header { border-bottom: 2px solid #d7a640; margin-bottom: 22px; padding-bottom: 12px; text-align: center; }
    .bill-title { color: #193653; font-size: 18px; font-weight: bold; letter-spacing: .5px; margin: 0 0 6px; }
    .request-number { color: #52657b; font-size: 11px; margin: 0; }
    .bill-card { border: 1px solid #dce3ec; padding: 14px; }
    .bill-section-title { color: #193653; font-size: 12px; margin: 0 0 12px; text-transform: uppercase; }
    .programme-dt-table { border-collapse: collapse; width: 100%; }
    .programme-dt-table th, .programme-dt-table td { border: 1px solid #dce3ec; padding: 9px 10px; text-align: left; vertical-align: top; }
    .programme-dt-table th { background: #eaf0f6; color: #30455f; width: 38%; }
    .programme-dt-table td { color: #34445a; }
    .bill-footer { border-top: 1px solid #dce3ec; color: #7a8798; font-size: 8px; margin-top: 28px; padding-top: 8px; text-align: center; }
  </style>
</head>
<body>
  <header class="bill-header">
    <h1 class="bill-title">{{ $protocolRequest->request_type === 'guesthouse' ? 'LBSNAA PROTOCOL GUEST HOUSE BILL' : 'LBSNAA PROTOCOL VEHICLE BILL' }}</h1>
    <p class="request-number">Request ID: {{ $protocolRequest->request_number }}</p>
  </header>

  <section class="bill-card">
    <h2 class="bill-section-title">Bill Details</h2>
    @include('protocol::partials.bill-pdf-details')
  </section>

  <footer class="bill-footer">{{ config('app.name', 'Sargam') }} | Official Use</footer>
</body>
</html>
