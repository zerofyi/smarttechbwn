<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>CA Pack — {{ $period['label'] }}</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 10px; color: #222; }
        h1 { font-size: 18px; margin: 0 0 4px; }
        h2 { font-size: 13px; margin: 14px 0 6px; border-bottom: 1px solid #999; padding-bottom: 3px; }
        h3 { font-size: 11px; margin: 10px 0 4px; }
        p { margin: 4px 0; }
        .small { font-size: 9px; color: #555; }
        .muted { color: #555; }
        table { width: 100%; border-collapse: collapse; margin: 6px 0; }
        th, td { border: 1px solid #bbb; padding: 3px 4px; text-align: left; vertical-align: top; }
        th { background: #eee; }
        .r { text-align: right; }
        tfoot td { background: #f5f5f5; }
        .warnings { background: #fff8e1; border: 1px solid #e6c200; padding: 6px 8px; }
        .warnings li { margin: 2px 0; }
        .cover { margin-top: 40px; }
        .page-break { page-break-before: always; }
        .ok { color: #1a7a1a; }
        .bad { color: #a00; }
    </style>
</head>
<body>
    <div class="cover">
        <h1>CA Pack — {{ $shop?->shop_name ?? 'SmartTech' }}</h1>
        <p>Shop GSTIN: {{ $shop?->shop_gstin ?? 'not recorded' }}</p>
        <p>Period: {{ $period['label'] }} ({{ $period['from']->format('d M Y') }} – {{ $period['to']->format('d M Y') }}, inclusive)</p>
        <p class="muted">Generated: {{ now()->format('d-m-Y H:i') }} · For the shop's CA / GST filing preparation. This is not a GSTR filing and no portal JSON is produced.</p>

        <h2>Headline totals</h2>
        <table>
            <tbody>
                <tr><td>Total sales — POS (R1)</td><td class="r">{{ number_format($pack['overview']['sales_pos'], 2) }}</td></tr>
                <tr><td>Total sales — Online (R7)</td><td class="r">{{ number_format($pack['overview']['sales_online'], 2) }}</td></tr>
                <tr><td><strong>Total sales (R1 + R7)</strong></td><td class="r"><strong>{{ number_format($pack['overview']['sales_total'], 2) }}</strong></td></tr>
                <tr><td>Total purchases (R2)</td><td class="r">{{ number_format($pack['overview']['purchases_total'], 2) }}</td></tr>
                <tr><td>Tax collected (R1 + online)</td><td class="r">{{ number_format($pack['overview']['tax_collected'], 2) }}</td></tr>
                <tr><td>Tax paid / ITC (R2, derived)</td><td class="r">{{ number_format($pack['overview']['tax_paid'], 2) }}</td></tr>
                <tr><td><strong>Tax payable (derived)</strong></td><td class="r"><strong>{{ number_format($pack['overview']['tax_payable_derived'], 2) }}</strong></td></tr>
                <tr><td>Outstanding / due</td><td class="r">{{ number_format($pack['overview']['outstanding_due'], 2) }}</td></tr>
                <tr><td>Orders in period (POS + online)</td><td class="r">{{ $pack['overview']['orders_count'] }}</td></tr>
            </tbody>
        </table>

        {{--
        <h2>Data-quality warnings — read before relying on these figures</h2>
        <div class="warnings">
            <ul>
                @foreach($pack['warnings'] as $warning)
                    <li>{{ $warning }}</li>
                @endforeach
            </ul>
        </div>
        --}}

        <h2>Reconciliation</h2>
        <table>
            <thead><tr><th>Check</th><th class="r">Expected</th><th class="r">Actual</th><th>Result</th></tr></thead>
            <tbody>
                @foreach($pack['reconciliation'] as $check)
                    <tr><td>{{ $check['check'] }}</td><td class="r">{{ number_format($check['expected'], 2) }}</td><td class="r">{{ number_format($check['actual'], 2) }}</td><td class="{{ $check['ok'] ? 'ok' : 'bad' }}">{{ $check['ok'] ? 'OK' : 'MISMATCH — see notes' }}</td></tr>
                @endforeach
            </tbody>
        </table>
    </div>

    <div class="page-break"></div>
    <h2>R1 — Sales Register (GSTR-1 ready)</h2>
    @include('distributor.ca-reports._pdf_tables', ['report' => 'sales', 'data' => $pack['sales']])

    <div class="page-break"></div>
    <h2>R2 — Purchase Register / ITC</h2>
    @include('distributor.ca-reports._pdf_tables', ['report' => 'purchases', 'data' => $pack['purchases']])

    <div class="page-break"></div>
    <h2>R3 — GSTR-3B Summary</h2>
    @include('distributor.ca-reports._pdf_tables', ['report' => 'gstr3b', 'data' => $pack['gstr3b']])

    <div class="page-break"></div>
    <h2>R4 — Product-wise Summary (in place of HSN-wise)</h2>
    @include('distributor.ca-reports._pdf_tables', ['report' => 'product-wise', 'data' => $pack['productWise']])

    <div class="page-break"></div>
    <h2>R5 — Rate-wise Tax Summary</h2>
    @include('distributor.ca-reports._pdf_tables', ['report' => 'rate-wise', 'data' => $pack['rateWise']])

    <div class="page-break"></div>
    <h2>R6 — Business Overview</h2>
    @include('distributor.ca-reports._pdf_tables', ['report' => 'overview', 'data' => $pack['overview']])

    <div class="page-break"></div>
    <h2>R7 — Online Orders Addendum</h2>
    @include('distributor.ca-reports._pdf_tables', ['report' => 'online', 'data' => $pack['online']])

    <p class="small">End of CA Pack. Figures are derived in memory from recorded invoices and online orders for this shop only (distributor_id = the logged-in distributor). No database changes were made to produce this pack. HSN is not recorded; CGST/SGST are derived (total_tax / 2, intra-state assumed); IGST is not recorded; ITC is derived and not verified against GSTR-2B.</p>
</body>
</html>
