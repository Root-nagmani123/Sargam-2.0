{{--
    One chunk of the Stock Purchase Details PDF table. ReportController::stockPurchaseDetailsPdf()
    builds the rows (stockPurchaseDetailsPdfRows) and passes them to mPDF one chunk per WriteHTML()
    call, so a long date range never sits in memory as one table. The column header repeats on each chunk.

    Row types: vendor, bill, item, bill_total, vendor_total, grand_total, empty.
--}}
<table class="data-table">
    <thead>
        <tr>
            <th class="col-item">Item</th>
            <th class="col-code">Item Code</th>
            <th class="col-unit text-end">Unit</th>
            <th class="col-qty text-end">Quantity</th>
            <th class="col-rate text-end">Rate</th>
            <th class="col-tax text-end">Tax %</th>
            <th class="col-tamt text-end">Tax Amt</th>
            <th class="col-total text-end">Total</th>
        </tr>
    </thead>
    <tbody>
        @foreach($rows as $row)
            @switch($row['type'])
                @case('vendor')
                    <tr class="vendor-hdr">
                        <td colspan="8">VENDOR : {{ $row['vendor_name'] }}</td>
                    </tr>
                    @break
                @case('bill')
                    <tr class="bill-hdr">
                        <td colspan="8">{{ $row['label'] }}</td>
                    </tr>
                    @break
                @case('item')
                    <tr class="{{ $row['alt'] ? 'item-row-alt' : 'item-row' }}">
                        <td>{{ $row['item_name'] }}</td>
                        <td>{{ $row['item_code'] }}</td>
                        <td class="text-end">{{ $row['unit'] }}</td>
                        <td class="text-end">{{ number_format($row['qty'], 2) }}</td>
                        <td class="text-end">₹{{ number_format($row['rate'], 1) }}</td>
                        <td class="text-end">{{ number_format($row['tax_percent'], 2) }}%</td>
                        <td class="text-end">₹{{ number_format($row['tax_amount'], 2) }}</td>
                        <td class="text-end">₹{{ number_format($row['total'], 2) }}</td>
                    </tr>
                    @break
                @case('bill_total')
                    <tr class="bill-total">
                        <td colspan="7" class="text-end">Bill Total:</td>
                        <td class="text-end">₹{{ number_format($row['amount'], 2) }}</td>
                    </tr>
                    @break
                @case('vendor_total')
                    <tr class="vendor-total">
                        <td colspan="7" class="text-end">Vendor Total ({{ $row['vendor_name'] }}):</td>
                        <td class="text-end">₹{{ number_format($row['amount'], 2) }}</td>
                    </tr>
                    @break
                @case('grand_total')
                    <tr class="grand-total">
                        <td colspan="7" class="text-end">Grand Total:</td>
                        <td class="text-end">₹{{ number_format($row['amount'], 2) }}</td>
                    </tr>
                    @break
                @case('empty')
                    <tr>
                        <td colspan="8" class="text-center text-muted" style="padding:20px 6px;">No purchase details found</td>
                    </tr>
                    @break
            @endswitch
        @endforeach
    </tbody>
</table>
