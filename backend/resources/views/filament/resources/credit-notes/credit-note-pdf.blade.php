<!DOCTYPE html>
<html lang="en">
<head>
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8"/>
    <title>Credit Note {{ $document['header']['number'] }}</title>
    <style>
        @page { size: A4 portrait; margin: 8mm 8mm 14mm 8mm; }
        * { box-sizing: border-box; }
        body {
            font-family: DejaVu Sans, sans-serif;
            font-size: 9px;
            line-height: 1.3;
            color: #000000;
            background: #ffffff;
            margin: 0;
            padding: 0;
        }
        table { width: 100%; border-collapse: collapse; }
        .letterhead td { vertical-align: top; border: none; padding: 0 0 4px; }
        .logo { width: 54px; }
        .logo img { width: 48px; height: auto; }
        .company-name { font-size: 14px; font-weight: bold; margin: 0; }
        .company-meta { margin: 1px 0 0; font-size: 8px; }
        .doc-title {
            margin: 4px 0 6px;
            text-align: center;
            font-size: 13px;
            font-weight: bold;
            letter-spacing: 0.12em;
            border-top: 1.5px solid #000000;
            border-bottom: 1.5px solid #000000;
            padding: 3px 0;
        }
        .meta td, .items th, .items td, .summary td, .history th, .history td, .block td {
            border: 1px solid #000000;
            padding: 2px 4px;
            vertical-align: top;
        }
        .meta { margin-bottom: 6px; }
        .meta .label, .block .label {
            width: 18%;
            font-size: 7.5px;
            font-weight: bold;
            text-transform: uppercase;
            background: #f2f2f2;
        }
        .items { margin-bottom: 6px; }
        .items thead { display: table-header-group; }
        .items tr, .items td, .items th { page-break-inside: avoid; }
        .items th {
            background: #f2f2f2;
            font-size: 7px;
            font-weight: bold;
            text-transform: uppercase;
            text-align: left;
        }
        .num { text-align: right; white-space: nowrap; }
        .wrap { word-wrap: break-word; overflow-wrap: break-word; }
        .product { font-weight: bold; }
        .reason { font-size: 7px; margin-top: 1px; }
        .keep { page-break-inside: avoid; }
        .summary { width: 58%; margin-left: auto; margin-bottom: 4px; }
        .summary .label { width: 62%; }
        .summary .net td { font-weight: bold; background: #f2f2f2; font-size: 10px; }
        .words { margin: 0 0 6px; font-size: 8px; }
        .section {
            font-size: 8px;
            font-weight: bold;
            text-transform: uppercase;
            margin: 6px 0 2px;
        }
        .remarks, .rejection {
            border: 1px solid #000000;
            padding: 3px 4px;
            min-height: 16px;
            white-space: pre-wrap;
            word-wrap: break-word;
        }
        .history { margin-bottom: 4px; }
        .history th { background: #f2f2f2; font-size: 7px; text-transform: uppercase; text-align: left; }
        .signs td {
            width: 33.33%;
            border: none;
            vertical-align: bottom;
            padding: 8px 8px 0 0;
            font-size: 8px;
        }
        .sign-space { height: 28px; }
        .sign-line { border-top: 1px solid #000000; padding-top: 2px; font-weight: bold; }
        .muted { font-size: 7.5px; }
        .supporting { page-break-inside: avoid; margin-top: 6px; }
        .supporting img { max-width: 100%; max-height: 240px; width: auto; height: auto; }
        .empty { text-align: center; font-style: italic; }
    </style>
</head>
<body>
    @php
        $header = $document['header'];
        $company = $document['company'];
        $summary = $document['summary'];
        $salesReturn = $document['layout'] === 'sales_return';
    @endphp

    <table class="letterhead">
        <tr>
            <td class="logo">
                @if ($company['logo'])
                    <img src="{{ $company['logo'] }}" alt="Company logo">
                @endif
            </td>
            <td>
                <p class="company-name">{{ $company['name'] }}</p>
                <p class="company-meta">{{ $company['address'] }}</p>
                <p class="company-meta">GSTIN: {{ $company['gstin'] }}</p>
            </td>
        </tr>
    </table>

    <p class="doc-title">CREDIT NOTE</p>

    <table class="meta">
        <tr>
            <td class="label">Credit Note No.</td>
            <td>{{ $header['number'] }}</td>
            <td class="label">Credit Note Date</td>
            <td>{{ $header['date'] }}</td>
        </tr>
        <tr>
            <td class="label">Type</td>
            <td>{{ $header['type'] }}</td>
            <td class="label">Approval Status</td>
            <td>{{ $header['status'] }}</td>
        </tr>
        <tr>
            <td class="label">Original Invoice / Bill No.</td>
            <td>{{ $header['bill_number'] }}</td>
            <td class="label">Invoice / Bill Date</td>
            <td>{{ $header['bill_date'] }}</td>
        </tr>
        <tr>
            <td class="label">Move To</td>
            <td>{{ $header['move_to'] }}</td>
            <td class="label">Created</td>
            <td>{{ $header['created_at'] }}</td>
        </tr>
        <tr>
            <td class="label">Sales Employee</td>
            <td colspan="3">{{ $header['employee'] }}</td>
        </tr>
        <tr>
            <td class="label">Returning Dealer</td>
            <td colspan="3">{{ $header['returning']['name'] }}</td>
        </tr>
        <tr>
            <td class="label">Dealer Address</td>
            <td>{{ $header['returning']['address'] }}</td>
            <td class="label">Dealer GSTIN</td>
            <td>{{ $header['returning']['gstin'] }}</td>
        </tr>
        @if ($header['show_receiving'])
            <tr>
                <td class="label">Receiving Dealer</td>
                <td colspan="3">{{ $header['receiving']['name'] }}</td>
            </tr>
            <tr>
                <td class="label">Receiving Address</td>
                <td>{{ $header['receiving']['address'] }}</td>
                <td class="label">Receiving GSTIN</td>
                <td>{{ $header['receiving']['gstin'] }}</td>
            </tr>
        @endif
    </table>

    @if ($salesReturn)
        <table class="items">
            <thead>
                <tr>
                    <th>Sr.</th>
                    <th>Product Name</th>
                    <th>Code / HSN</th>
                    <th>Packing</th>
                    <th>Batch</th>
                    <th class="num">Returned Qty</th>
                    <th>UOM</th>
                    <th class="num">Original Rate</th>
                    <th class="num">Discount % / Amt</th>
                    <th class="num">Taxable Amount</th>
                    <th class="num">GST %</th>
                    <th class="num">GST Amount</th>
                    <th class="num">Credit Amount</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($document['lines'] as $line)
                    <tr>
                        <td class="num">{{ $line['sr'] }}</td>
                        <td class="wrap">
                            <div class="product">{{ $line['product'] }}</div>
                            @if (filled($line['reason']))
                                <div class="reason">{{ $line['reason'] }}</div>
                            @endif
                        </td>
                        <td class="wrap">{{ $line['code_hsn'] }}</td>
                        <td class="wrap">{{ $line['packing'] }}</td>
                        <td class="wrap">{{ $line['batch'] }}</td>
                        <td class="num">{{ $line['quantity'] }}</td>
                        <td>{{ $line['uom'] }}</td>
                        <td class="num">{{ $line['rate'] }}</td>
                        <td class="num">{{ $line['discount'] }}</td>
                        <td class="num">{{ $line['taxable'] }}</td>
                        <td class="num">{{ $line['gst_percent'] }}</td>
                        <td class="num">{{ $line['gst_amount'] }}</td>
                        <td class="num">{{ $line['final'] }}</td>
                    </tr>
                @empty
                    <tr>
                        <td class="empty" colspan="13">No items recorded on this credit note.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    @else
        <table class="items">
            <thead>
                <tr>
                    <th>Sr.</th>
                    <th>Product Name</th>
                    <th>Packing</th>
                    <th class="num">Applicable Qty</th>
                    <th class="num">Original Billed Rate</th>
                    <th class="num">Revised Rate</th>
                    <th class="num">Rate Difference</th>
                    <th class="num">Taxable Credit</th>
                    <th class="num">GST %</th>
                    <th class="num">GST Amount</th>
                    <th class="num">Credit Amount</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($document['lines'] as $line)
                    <tr>
                        <td class="num">{{ $line['sr'] }}</td>
                        <td class="wrap">
                            <div class="product">{{ $line['product'] }}</div>
                            @if (filled($line['reason']))
                                <div class="reason">{{ $line['reason'] }}</div>
                            @endif
                        </td>
                        <td class="wrap">{{ $line['packing'] }}</td>
                        <td class="num">{{ $line['quantity'] }}</td>
                        <td class="num">{{ $line['original_rate'] }}</td>
                        <td class="num">{{ $line['revised_rate'] }}</td>
                        <td class="num">{{ $line['rate_difference'] }}</td>
                        <td class="num">{{ $line['taxable'] }}</td>
                        <td class="num">{{ $line['gst_percent'] }}</td>
                        <td class="num">{{ $line['gst_amount'] }}</td>
                        <td class="num">{{ $line['final'] }}</td>
                    </tr>
                @empty
                    <tr>
                        <td class="empty" colspan="11">No items recorded on this credit note.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    @endif

    <div class="keep">
        <table class="summary">
            <tr>
                <td class="label">Total Items</td>
                <td class="num">{{ $summary['total_items'] }}</td>
            </tr>
            <tr>
                <td class="label">Total Quantity</td>
                <td class="num">{{ $summary['total_quantity'] }}</td>
            </tr>
            <tr>
                <td class="label">Gross Amount</td>
                <td class="num">{{ $summary['gross_label'] }}</td>
            </tr>
            <tr>
                <td class="label">Total Discount</td>
                <td class="num">{{ $summary['discount_label'] }}</td>
            </tr>
            <tr>
                <td class="label">Total Taxable Amount</td>
                <td class="num">{{ $summary['taxable_label'] }}</td>
            </tr>
            <tr>
                <td class="label">CGST Amount</td>
                <td class="num">{{ $summary['cgst_label'] }}</td>
            </tr>
            <tr>
                <td class="label">SGST Amount</td>
                <td class="num">{{ $summary['sgst_label'] }}</td>
            </tr>
            <tr>
                <td class="label">IGST Amount</td>
                <td class="num">{{ $summary['igst_label'] }}</td>
            </tr>
            <tr>
                <td class="label">Total GST Amount</td>
                <td class="num">{{ $summary['total_gst_label'] }}</td>
            </tr>
            <tr>
                <td class="label">Round Off</td>
                <td class="num">{{ $summary['round_off_label'] }}</td>
            </tr>
            <tr class="net">
                <td class="label">Net Credit Note Amount</td>
                <td class="num">{{ $summary['net_label'] }}</td>
            </tr>
        </table>
        <p class="words"><strong>Amount in words:</strong> {{ $summary['net_in_words'] }}</p>
    </div>

    <p class="section">Remarks</p>
    <div class="remarks">{{ $document['remarks'] }}</div>

    <p class="section">Approval History</p>
    <table class="history">
        <thead>
            <tr>
                <th>Step</th>
                <th>Approver</th>
                <th>Role</th>
                <th>Date &amp; Time</th>
                <th>Remarks</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($document['timeline'] as $step)
                <tr>
                    <td>{{ $step['label'] }}</td>
                    <td>{{ $step['actor'] }}</td>
                    <td>{{ $step['role'] }}</td>
                    <td>{{ $step['at'] }}</td>
                    <td class="wrap">{{ $step['remark'] }}</td>
                </tr>
            @empty
                <tr>
                    <td class="empty" colspan="5">No approval history.</td>
                </tr>
            @endforelse
        </tbody>
    </table>

    @if ($document['rejection_reason'] !== null)
        <p class="section">Rejection Reason</p>
        <div class="rejection">{{ $document['rejection_reason'] }}</div>
    @endif

    <div class="keep">
        <table class="signs">
            <tr>
                <td>
                    <div class="sign-space"></div>
                    <div class="sign-line">Prepared By</div>
                    <div>{{ $document['signatures']['prepared']['name'] }}</div>
                    <div class="muted">{{ $document['signatures']['prepared']['role'] }} · {{ $document['signatures']['prepared']['at'] }}</div>
                </td>
                <td>
                    <div class="sign-space"></div>
                    <div class="sign-line">Verified By</div>
                    @forelse ($document['signatures']['verified'] as $verifier)
                        <div>{{ $verifier['name'] }}</div>
                        <div class="muted">{{ $verifier['role'] }} · {{ $verifier['at'] }}</div>
                    @empty
                        <div class="muted">Awaiting verification</div>
                    @endforelse
                </td>
                <td>
                    <div class="sign-space"></div>
                    <div class="sign-line">Authorized Signatory</div>
                    @if (filled($document['signatures']['authorized']['name']))
                        <div>{{ $document['signatures']['authorized']['name'] }}</div>
                        <div class="muted">{{ $document['signatures']['authorized']['role'] }} · {{ $document['signatures']['authorized']['at'] }}</div>
                    @else
                        <div class="muted">{{ $document['signatures']['authorized']['role'] }}</div>
                    @endif
                </td>
            </tr>
        </table>
    </div>

    @if ($document['supporting']['present'])
        <div class="supporting">
            <p class="section">Supporting Document</p>
            <div class="muted">{{ $document['supporting']['filename'] }}</div>
            @if ($document['supporting']['src'])
                <img src="{{ $document['supporting']['src'] }}" alt="Supporting document">
            @elseif (filled($document['supporting']['note']))
                <div>{{ $document['supporting']['note'] }}</div>
            @endif
        </div>
    @endif

    <script type="text/php">
        if (isset($pdf)) {
            $font = $fontMetrics->getFont('DejaVu Sans');
            $size = 8;
            $text = 'Page {PAGE_NUM} of {PAGE_COUNT}';
            $width = $fontMetrics->getTextWidth($text, $font, $size);
            $x = $pdf->get_width() - 28 - $width;
            $y = $pdf->get_height() - 24;
            $pdf->page_text($x, $y, $text, $font, $size, [0, 0, 0]);
        }
    </script>
</body>
</html>
