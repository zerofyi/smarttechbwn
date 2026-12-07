<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>{{ $title }} — {{ $period['label'] }}</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 10px; color: #222; }
        h1 { font-size: 16px; margin: 0 0 2px; }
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
    </style>
</head>
<body>
    <h1>{{ $shop?->shop_name ?? 'SmartTech' }} — {{ $title }}</h1>
    <p class="muted">Period: {{ $period['label'] }} ({{ $period['from']->format('d M Y') }} – {{ $period['to']->format('d M Y') }})
        @if(!empty($shop?->shop_gstin)) · Shop GSTIN: {{ $shop->shop_gstin }} @else · Shop GSTIN: not recorded @endif
        · Generated: {{ now()->format('d-m-Y H:i') }}</p>
    {{--
    <div class="warnings">
        <strong>Data-quality notes (derived / not recorded):</strong>
        <ul>
            @foreach($warnings as $warning)
                <li>{{ $warning }}</li>
            @endforeach
        </ul>
    </div>
    --}}
    <h2>{{ $title }}</h2>
    @include('distributor.ca-reports._pdf_tables', ['report' => $report, 'data' => $data])
    <p class="small">This report is derived from recorded invoices and online orders for this shop only. It is a filing-preparation summary, not a GSTR filing; no portal JSON is produced. HSN is not recorded; CGST/SGST are derived (total_tax / 2, intra-state assumed); ITC is derived and not verified against GSTR-2B.</p>
</body>
</html>
