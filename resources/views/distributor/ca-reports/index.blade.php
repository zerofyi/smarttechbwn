@extends('layouts.distributor')

@section('title', 'Distributor : CA Reports')

@section('page-style')
    <link href="../../../assets/css/theme.min.css" type="text/css" rel="stylesheet" id="style-default">
    <link href="../../../assets/css/user.min.css" type="text/css" rel="stylesheet" id="user-style-default">
@endsection

@section('content')
    <div class="content">
        <nav class="mb-3" aria-label="breadcrumb">
            <ol class="breadcrumb mb-0">
                <li class="breadcrumb-item"><a href="{{ route('distributor.dashboard') }}">Dashboard</a></li>
                <li class="breadcrumb-item active">CA Reports</li>
            </ol>
        </nav>
        <div class="mb-9">
            <div class="row g-3 mb-4">
                <div class="col-auto">
                    <h2 class="mb-0">CA Reports</h2>
                    <p class="text-muted mb-0">Business reports for your CA / GST filing preparation. Figures are derived from your recorded invoices and online orders — see the data-quality notes below. This is not a GSTR filing: no portal JSON is produced and nothing is filed from here.</p>
                </div>
                <div class="col-auto ms-auto">
                    <a class="btn btn-danger" href="{{ route('distributor.ca-reports.pack.pdf', $periodQuery) }}">Download CA Pack (PDF)</a>
                </div>
            </div>

            @include('distributor.ca-reports._period', ['period' => $period, 'shop' => $shop])

            {{--
            <div class="alert alert-warning">
                <strong>Please read before sharing with your CA:</strong>
                <ul class="mb-0">
                    @foreach($warnings as $warning)
                        <li>{{ $warning }}</li>
                    @endforeach
                </ul>
            </div>
            --}}

            <div class="row g-3 mb-4">
                <div class="col-md-3"><div class="card"><div class="card-body"><h6 class="text-muted">Total sales (POS + Online)</h6><h3>₹{{ number_format($overview['sales_total'], 2) }}</h3><p class="mb-0 small">POS ₹{{ number_format($overview['sales_pos'], 2) }} + Online ₹{{ number_format($overview['sales_online'], 2) }}</p></div></div></div>
                <div class="col-md-3"><div class="card"><div class="card-body"><h6 class="text-muted">Total purchases</h6><h3>₹{{ number_format($overview['purchases_total'], 2) }}</h3><p class="mb-0 small">{{ $overview['purchases_count'] }} purchase invoice(s)</p></div></div></div>
                <div class="col-md-3"><div class="card"><div class="card-body"><h6 class="text-muted">Tax payable (derived)</h6><h3>₹{{ number_format($overview['tax_payable_derived'], 2) }}</h3><p class="mb-0 small">Collected ₹{{ number_format($overview['tax_collected'], 2) }} − ITC ₹{{ number_format($overview['tax_paid'], 2) }}</p></div></div></div>
            </div>
            <div class="row g-3 mb-4">
                <div class="col-md-3"><div class="card"><div class="card-body"><h6 class="text-muted">Tax collected</h6><h3>₹{{ number_format($overview['tax_collected'], 2) }}</h3></div></div></div>
                <div class="col-md-3"><div class="card"><div class="card-body"><h6 class="text-muted">Outstanding / due</h6><h3>₹{{ number_format($overview['outstanding_due'], 2) }}</h3><p class="mb-0 small">POS due ₹{{ number_format($overview['pos_due'], 2) }} + online unpaid ₹{{ number_format($overview['online_unpaid'], 2) }}</p></div></div></div>
                <div class="col-md-3"><div class="card"><div class="card-body"><h6 class="text-muted">Orders in period</h6><h3>{{ $overview['orders_count'] }}</h3><p class="mb-0 small">{{ $sales['totals']['count'] }} POS + {{ $online['totals']['count'] }} online</p></div></div></div>
                <div class="col-md-3"><div class="card"><div class="card-body"><h6 class="text-muted">Cancelled / void in period</h6><h3>{{ $overview['cancelled_pos_count'] + $overview['cancelled_online_count'] }}</h3><p class="mb-0 small">Excluded from all totals above</p></div></div></div>
            </div>

            <div class="card">
                <div class="card-body">
                    <h5>Reports for {{ $period['label'] }}</h5>
                    <div class="table-responsive">
                        <table class="table">
                            <thead><tr><th>Report</th><th>What it is</th><th></th></tr></thead>
                            <tbody>
                                @foreach($reports as $slug => $title)
                                    <tr>
                                        <td><strong>{{ $title }}</strong></td>
                                        <td>
                                            @if($slug === 'sales') GSTR-1 ready sales register. B2B/B2C split by GSTIN on file. Cancelled invoices excluded.
                                            @elseif($slug === 'purchases') Purchase register with ITC-eligible tax (derived, not verified against GSTR-2B).
                                            @elseif($slug === 'gstr3b') Outward/inward summary, ITC available and tax payable — all derived from R1 + R2.
                                            @elseif($slug === 'product-wise') Product/Category-wise summary in place of HSN-wise. HSN is not recorded, so the HSN column reads “— not recorded”.
                                            @elseif($slug === 'rate-wise') Tax grouped by GST rate. Its tax total must equal the Sales Register tax.
                                            @elseif($slug === 'overview') Headline totals: sales, purchases, tax, outstanding.
                                            @elseif($slug === 'online') Online orders only (no POS Invoice row), kept separate from POS sales.
                                            @endif
                                        </td>
                                        <td class="text-nowrap">
                                            <a class="btn btn-sm btn-primary" href="{{ route('distributor.ca-reports.show', array_merge(['report' => $slug], $periodQuery)) }}">View</a>
                                            <a class="btn btn-sm btn-outline-secondary" href="{{ route('distributor.ca-reports.pdf', array_merge(['report' => $slug], $periodQuery)) }}">PDF</a>
                                            <a class="btn btn-sm btn-outline-secondary" href="{{ route('distributor.ca-reports.csv', array_merge(['report' => $slug], $periodQuery)) }}">CSV</a>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    <p class="text-muted small mb-0">Reconciliation: R1 total = sum of sale invoices · R3 outward = R1 · R5 tax = R1 tax · R6 sales = R1 + Online addendum. The CA Pack PDF (button above) contains the cover, all seven reports and the reconciliation check.</p>
                </div>
            </div>
        </div>
    </div>
@endsection
