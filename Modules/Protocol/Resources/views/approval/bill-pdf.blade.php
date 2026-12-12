<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <title>{{ $protocolRequest->request_type === 'guesthouse' ? 'Guest House Bill' : 'Vehicle Bill' }} - {{ $protocolRequest->request_number }}</title>
  <style>
    @page { size: A4 portrait; margin: 16mm; }
    * { box-sizing: border-box; }
    body { color: #233247; font-family: DejaVu Sans, sans-serif; font-size: 10px; line-height: 1.5; }
    .bill-header { border-top: 5px solid #193653; border-bottom: 2px solid #d5a545; margin-bottom: 20px; padding: 14px 0 12px; text-align: center; }
    .academy-name { color: #193653; font-size: 17px; font-weight: bold; line-height: 1.3; }
    .academy-subtitle { color: #53657b; font-size: 11px; margin-top: 5px; }
    .bill-reference { border-collapse: collapse; margin-top: 16px; width: 100%; }
    .bill-reference td { background: #f3f6fa; border: 1px solid #dce3ec; padding: 7px 10px; text-align: left; width: 50%; }
    .bill-reference-label { color: #6b7b90; display: block; font-size: 8px; text-transform: uppercase; }
    .bill-reference-value { color: #193653; font-size: 10px; font-weight: bold; }
    .bill-card { border: 1px solid #dce3ec; padding: 12px; }
    .bill-section-title { color: #193653; font-size: 11px; font-weight: bold; letter-spacing: .4px; margin: 0 0 10px; text-transform: uppercase; }
    .bill-details-table { border-collapse: collapse; width: 100%; }
    .bill-details-table th, .bill-details-table td { border: 1px solid #dce3ec; padding: 8px 9px; text-align: left; vertical-align: top; }
    .bill-details-table th { background: #f6f8fb; color: #40546d; font-weight: normal; width: 42%; }
    .bill-details-table td { color: #233247; }
    .bill-details-table .section-row td { background: #eaf0f6; color: #193653; font-size: 9px; font-weight: bold; letter-spacing: .35px; text-transform: uppercase; }
    .bill-details-table .total-row th, .bill-details-table .total-row td { background: #193653; border-color: #193653; color: #fff; font-size: 12px; font-weight: bold; }
    .signatures { border-collapse: collapse; margin-top: 34px; width: 100%; }
    .signatures td { color: #53657b; padding: 18px 12px 4px; text-align: center; vertical-align: bottom; width: 50%; }
    .signature-line { border-top: 1px solid #8a97a8; display: block; margin: 0 auto 5px; width: 78%; }
    .bill-footer { border-top: 1px solid #dce3ec; color: #7a8798; font-size: 8px; margin-top: 20px; padding-top: 7px; text-align: center; }
  </style>
</head>
<body>
  <header class="bill-header">
    <div class="academy-name">Lal Bahadur Shastri National Academy of Administration</div>
    <div class="academy-subtitle">
      Mussoorie, Uttarakhand
      &nbsp;|&nbsp;
      {{ $protocolRequest->request_type === 'guesthouse' ? 'Guest House Bill' : 'Vehicle Bill' }}
    </div>
    <table class="bill-reference">
      <tr>
        <td>
          <span class="bill-reference-label">Request ID</span>
          <span class="bill-reference-value">{{ $protocolRequest->request_number }}</span>
        </td>
        <td>
          <span class="bill-reference-label">Bill Date</span>
          <span class="bill-reference-value">{{ $protocolRequest->bill?->created_at?->format('d M Y') ?? now()->format('d M Y') }}</span>
        </td>
      </tr>
    </table>
  </header>

  <section class="bill-card">
    <h1 class="bill-section-title">Bill Details</h1>
    @include('protocol::partials.bill-pdf-details')
  </section>

  <footer class="bill-footer">Lal Bahadur Shastri National Academy of Administration &nbsp;|&nbsp; Official Use</footer>
</body>
</html>
