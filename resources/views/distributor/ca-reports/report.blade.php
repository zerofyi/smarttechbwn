@extends('layouts.distributor')

@section('title', 'Distributor : CA Reports — ' . $title)

@section('page-style')
    <link href="../../../assets/css/theme.min.css" type="text/css" rel="stylesheet" id="style-default">
    <link href="../../../assets/css/user.min.css" type="text/css" rel="stylesheet" id="user-style-default">
@endsection

@section('content')
    <div class="content">
        <nav class="mb-3" aria-label="breadcrumb">
            <ol class="breadcrumb mb-0">
                <li class="breadcrumb-item"><a href="{{ route('distributor.dashboard') }}">Dashboard</a></li>
                <li class="breadcrumb-item"><a href="{{ route('distributor.ca-reports.index', $periodQuery) }}">CA Reports</a></li>
                <li class="breadcrumb-item active">{{ $title }}</li>
            </ol>
        </nav>
        <div class="mb-9">
            <div class="row g-3 mb-4">
                <div class="col-auto">
                    <h2 class="mb-0">{{ $title }}</h2>
                    <p class="text-muted mb-0">{{ $period['label'] }} ({{ $period['from']->format('d M Y') }} – {{ $period['to']->format('d M Y') }})
                        {{ !empty($shop) ? '· '.$shop->shop_name.' · GSTIN: '.(!empty($shop->shop_gstin) ? $shop->shop_gstin : 'not recorded') : '' }}
                    </p>
                </div>
                <div class="col-auto ms-auto">
                    <a class="btn btn-danger" href="{{ route('distributor.ca-reports.pdf', array_merge(['report' => $report], $periodQuery)) }}">Download PDF</a>
                    <a class="btn btn-outline-secondary" href="{{ route('distributor.ca-reports.csv', array_merge(['report' => $report], $periodQuery)) }}">Download CSV</a>
                </div>
            </div>

            @include('distributor.ca-reports._period', ['period' => $period, 'shop' => $shop])

            <div class="alert alert-warning">
                <strong>Derived / not recorded — please read:</strong>
                <ul class="mb-0">
                    <li>HSN is not recorded in the database — no true HSN-wise report is possible without a database change. The product-wise report shows “— not recorded” in the HSN column.</li>
                    <li>CGST / SGST are derived (total_tax / 2, intra-state assumed, as the GST invoice does). IGST is 0 / not recorded — it is not invented.</li>
                    <li>ITC is derived from recorded purchase tax only and is not verified against GSTR-2B.</li>
                    <li>Cancelled / void invoices (soft-deleted POS invoices) and cancelled online orders are excluded from every total and listed separately below, where present.</li>
                </ul>
            </div>

            <div class="card">
                <div class="card-body">
                    @if($report === 'sales')
                        <div class="table-responsive">
                            <table class="table table-sm">
                                <thead><tr><th>Date</th><th>Invoice No</th><th>Buyer</th><th>Buyer GSTIN</th><th>Place of Supply</th><th>Type</th><th>Rate</th><th class="text-end">Taxable</th><th class="text-end">CGST*</th><th class="text-end">SGST*</th><th class="text-end">Tax</th><th class="text-end">Total</th><th class="text-end">Due</th></tr></thead>
                                <tbody>
                                    @forelse($data['rows'] as $r)
                                        <tr><td>{{ $r['date'] }}</td><td>{{ $r['invoice_no'] }}</td><td>{{ $r['buyer'] }}</td><td>{{ $r['buyer_gstin'] }}</td><td>{{ $r['place_of_supply'] }}</td><td>{{ $r['type'] }}</td><td>{{ $r['rate'] }}</td><td class="text-end">₹{{ number_format($r['taxable'], 2) }}</td><td class="text-end">₹{{ number_format($r['cgst'], 2) }}</td><td class="text-end">₹{{ number_format($r['sgst'], 2) }}</td><td class="text-end">₹{{ number_format($r['tax'], 2) }}</td><td class="text-end">₹{{ number_format($r['total'], 2) }}</td><td class="text-end">₹{{ number_format($r['due'], 2) }}</td></tr>
                                    @empty
                                        <tr><td colspan="13" class="text-center text-muted">No sale invoices in this period.</td></tr>
                                    @endforelse
                                </tbody>
                                <tfoot><tr class="fw-bold"><td colspan="7">TOTAL ({{ $data['totals']['count'] }} invoice(s))</td><td class="text-end">₹{{ number_format($data['totals']['taxable'], 2) }}</td><td class="text-end">₹{{ number_format($data['totals']['cgst'], 2) }}</td><td class="text-end">₹{{ number_format($data['totals']['sgst'], 2) }}</td><td class="text-end">₹{{ number_format($data['totals']['tax'], 2) }}</td><td class="text-end">₹{{ number_format($data['totals']['total'], 2) }}</td><td class="text-end">₹{{ number_format($data['totals']['due'], 2) }}</td></tr></tfoot>
                            </table>
                        </div>
                        <p class="mb-0">B2B (GSTIN on file): {{ $data['totals']['b2b_count'] }} invoice(s), taxable ₹{{ number_format($data['totals']['b2b_taxable'], 2) }}, tax ₹{{ number_format($data['totals']['b2b_tax'], 2) }}, total ₹{{ number_format($data['totals']['b2b_total'], 2) }}. B2C: {{ $data['totals']['b2c_count'] }} invoice(s), taxable ₹{{ number_format($data['totals']['b2c_taxable'], 2) }}, tax ₹{{ number_format($data['totals']['b2c_tax'], 2) }}, total ₹{{ number_format($data['totals']['b2c_total'], 2) }}.</p>
                        <p class="text-muted small mb-0">* CGST / SGST derived (total_tax / 2, intra-state assumed). IGST 0 / not recorded.</p>
                    @elseif($report === 'purchases')
                        <div class="table-responsive">
                            <table class="table table-sm">
                                <thead><tr><th>Date</th><th>Invoice No</th><th>Supplier</th><th>Supplier GSTIN</th><th>Place of Supply</th><th>Rate</th><th class="text-end">Taxable</th><th class="text-end">CGST*</th><th class="text-end">SGST*</th><th class="text-end">Tax</th><th class="text-end">ITC-eligible*</th><th class="text-end">Total</th><th class="text-end">Due</th></tr></thead>
                                <tbody>
                                    @forelse($data['rows'] as $r)
                                        <tr><td>{{ $r['date'] }}</td><td>{{ $r['invoice_no'] }}</td><td>{{ $r['supplier'] }}</td><td>{{ $r['supplier_gstin'] }}</td><td>{{ $r['place_of_supply'] }}</td><td>{{ $r['rate'] }}</td><td class="text-end">₹{{ number_format($r['taxable'], 2) }}</td><td class="text-end">₹{{ number_format($r['cgst'], 2) }}</td><td class="text-end">₹{{ number_format($r['sgst'], 2) }}</td><td class="text-end">₹{{ number_format($r['tax'], 2) }}</td><td class="text-end">₹{{ number_format($r['tax'], 2) }}</td><td class="text-end">₹{{ number_format($r['total'], 2) }}</td><td class="text-end">₹{{ number_format($r['due'], 2) }}</td></tr>
                                    @empty
                                        <tr><td colspan="13" class="text-center text-muted">No purchase invoices in this period.</td></tr>
                                    @endforelse
                                </tbody>
                                <tfoot><tr class="fw-bold"><td colspan="6">TOTAL ({{ $data['totals']['count'] }} invoice(s))</td><td class="text-end">₹{{ number_format($data['totals']['taxable'], 2) }}</td><td class="text-end">₹{{ number_format($data['totals']['cgst'], 2) }}</td><td class="text-end">₹{{ number_format($data['totals']['sgst'], 2) }}</td><td class="text-end">₹{{ number_format($data['totals']['tax'], 2) }}</td><td class="text-end">₹{{ number_format($data['totals']['itc_eligible'], 2) }}</td><td class="text-end">₹{{ number_format($data['totals']['total'], 2) }}</td><td class="text-end">₹{{ number_format($data['totals']['due'], 2) }}</td></tr></tfoot>
                            </table>
                        </div>
                        <p class="text-muted small mb-0">* ITC-eligible tax is derived from recorded purchase tax only; it is not verified against GSTR-2B. CGST / SGST derived (total_tax / 2, intra-state assumed).</p>
                    @elseif($report === 'gstr3b')
                        <div class="table-responsive">
                            <table class="table table-sm">
                                <thead><tr><th>Section</th><th>Count</th><th class="text-end">Taxable</th><th class="text-end">CGST*</th><th class="text-end">SGST*</th><th class="text-end">Tax</th><th class="text-end">Total</th></tr></thead>
                                <tbody>
                                    <tr><td>Outward supplies (from Sales Register R1)</td><td>{{ $data['outward']['count'] }}</td><td class="text-end">₹{{ number_format($data['outward']['taxable'], 2) }}</td><td class="text-end">₹{{ number_format($data['outward']['cgst'], 2) }}</td><td class="text-end">₹{{ number_format($data['outward']['sgst'], 2) }}</td><td class="text-end">₹{{ number_format($data['outward']['tax'], 2) }}</td><td class="text-end">₹{{ number_format($data['outward']['total'], 2) }}</td></tr>
                                    <tr><td>— of which B2B</td><td>—</td><td class="text-end">₹{{ number_format($data['outward']['b2b_taxable'], 2) }}</td><td class="text-end">—</td><td class="text-end">—</td><td class="text-end">₹{{ number_format($data['outward']['b2b_tax'], 2) }}</td><td class="text-end">—</td></tr>
                                    <tr><td>— of which B2C</td><td>—</td><td class="text-end">₹{{ number_format($data['outward']['b2c_taxable'], 2) }}</td><td class="text-end">—</td><td class="text-end">—</td><td class="text-end">₹{{ number_format($data['outward']['b2c_tax'], 2) }}</td><td class="text-end">—</td></tr>
                                    <tr><td>Inward supplies (from Purchase Register R2)</td><td>{{ $data['inward']['count'] }}</td><td class="text-end">₹{{ number_format($data['inward']['taxable'], 2) }}</td><td class="text-end">₹{{ number_format($data['inward']['cgst'], 2) }}</td><td class="text-end">₹{{ number_format($data['inward']['sgst'], 2) }}</td><td class="text-end">₹{{ number_format($data['inward']['tax'], 2) }}</td><td class="text-end">₹{{ number_format($data['inward']['total'], 2) }}</td></tr>
                                    <tr class="fw-bold"><td>ITC available (derived)</td><td></td><td class="text-end"></td><td class="text-end"></td><td class="text-end"></td><td class="text-end">₹{{ number_format($data['itc_available'], 2) }}</td><td class="text-end"></td></tr>
                                    <tr class="fw-bold"><td>Tax payable (derived) — CGST ₹{{ number_format($data['tax_payable_cgst'], 2) }} + SGST ₹{{ number_format($data['tax_payable_sgst'], 2) }} + IGST ₹0.00</td><td></td><td class="text-end"></td><td class="text-end">₹{{ number_format($data['tax_payable_cgst'], 2) }}</td><td class="text-end">₹{{ number_format($data['tax_payable_sgst'], 2) }}</td><td class="text-end">₹{{ number_format($data['tax_payable'], 2) }}</td><td class="text-end"></td></tr>
                                </tbody>
                            </table>
                        </div>
                        <p class="mb-0">{{ $data['reconciliation'] }}</p>
                        <p class="text-muted small mb-0">* CGST / SGST derived (total_tax / 2, intra-state assumed). This is a summary for filing preparation, not a GSTR filing; no portal JSON is produced.</p>
                    @elseif($report === 'product-wise')
                        <p>{{ $data['note'] }}</p>
                        <div class="table-responsive">
                            <table class="table table-sm">
                                <thead><tr><th>Product</th><th>Category</th><th>HSN</th><th class="text-end">Qty</th><th>Rate</th><th class="text-end">Taxable</th><th class="text-end">Tax</th></tr></thead>
                                <tbody>
                                    @forelse($data['rows'] as $r)
                                        <tr><td>{{ $r['product'] }}</td><td>{{ $r['category'] }}</td><td>{{ $r['hsn'] }}</td><td class="text-end">{{ $r['qty'] }}</td><td>{{ $r['rate'] }}</td><td class="text-end">₹{{ number_format($r['taxable'], 2) }}</td><td class="text-end">₹{{ number_format($r['tax'], 2) }}</td></tr>
                                    @empty
                                        <tr><td colspan="7" class="text-center text-muted">No sale items in this period.</td></tr>
                                    @endforelse
                                </tbody>
                                <tfoot><tr class="fw-bold"><td colspan="3">TOTAL</td><td class="text-end">{{ $data['totals']['qty'] }}</td><td></td><td class="text-end">₹{{ number_format($data['totals']['taxable'], 2) }}</td><td class="text-end">₹{{ number_format($data['totals']['tax'], 2) }}</td></tr></tfoot>
                            </table>
                        </div>
                    @elseif($report === 'rate-wise')
                        <div class="table-responsive">
                            <table class="table table-sm">
                                <thead><tr><th>GST Rate</th><th>Lines</th><th class="text-end">Taxable</th><th class="text-end">CGST*</th><th class="text-end">SGST*</th><th class="text-end">Tax</th></tr></thead>
                                <tbody>
                                    @forelse($data['rows'] as $r)
                                        <tr><td>{{ number_format($r['rate'], 2) }}%</td><td>{{ $r['lines'] }}</td><td class="text-end">₹{{ number_format($r['taxable'], 2) }}</td><td class="text-end">₹{{ number_format($r['cgst'], 2) }}</td><td class="text-end">₹{{ number_format($r['sgst'], 2) }}</td><td class="text-end">₹{{ number_format($r['tax'], 2) }}</td></tr>
                                    @empty
                                        <tr><td colspan="6" class="text-center text-muted">No sale items in this period.</td></tr>
                                    @endforelse
                                </tbody>
                                <tfoot><tr class="fw-bold"><td>TOTAL</td><td></td><td class="text-end">₹{{ number_format($data['totals']['taxable'], 2) }}</td><td class="text-end">₹{{ number_format($data['totals']['cgst'], 2) }}</td><td class="text-end">₹{{ number_format($data['totals']['sgst'], 2) }}</td><td class="text-end">₹{{ number_format($data['totals']['tax'], 2) }}</td></tr></tfoot>
                            </table>
                        </div>
                        <p class="mb-0">Reconciliation: rate-wise tax ₹{{ number_format($data['totals']['tax'], 2) }} vs Sales Register (R1) tax ₹{{ number_format($data['sales_tax'], 2) }} — difference ₹{{ number_format($data['difference'], 2) }} (0 = reconciled). A non-zero difference means an invoice's stored total_tax does not equal the sum of its items' tax; the invoice totals in R1 are authoritative.</p>
                        <p class="text-muted small mb-0">* CGST / SGST derived (tax / 2, intra-state assumed).</p>
                    @elseif($report === 'overview')
                        <div class="table-responsive">
                            <table class="table table-sm">
                                <tbody>
                                    <tr><td>POS sales (Sales Register R1)</td><td class="text-end">₹{{ number_format($data['sales_pos'], 2) }}</td></tr>
                                    <tr><td>Online sales (Addendum R7)</td><td class="text-end">₹{{ number_format($data['sales_online'], 2) }}</td></tr>
                                    <tr class="fw-bold"><td>Total sales (R1 + R7)</td><td class="text-end">₹{{ number_format($data['sales_total'], 2) }}</td></tr>
                                    <tr><td>Total purchases (R2)</td><td class="text-end">₹{{ number_format($data['purchases_total'], 2) }}</td></tr>
                                    <tr><td>Tax collected (R1 tax + online tax)</td><td class="text-end">₹{{ number_format($data['tax_collected'], 2) }}</td></tr>
                                    <tr><td>Tax paid / ITC (R2)</td><td class="text-end">₹{{ number_format($data['tax_paid'], 2) }}</td></tr>
                                    <tr class="fw-bold"><td>Tax payable (derived)</td><td class="text-end">₹{{ number_format($data['tax_payable_derived'], 2) }}</td></tr>
                                    <tr><td>Outstanding / due (POS due + online unpaid)</td><td class="text-end">₹{{ number_format($data['outstanding_due'], 2) }}</td></tr>
                                    <tr><td>Orders in period (POS + online)</td><td class="text-end">{{ $data['orders_count'] }}</td></tr>
                                    <tr><td>Cancelled / void in period (excluded from totals)</td><td class="text-end">{{ $data['cancelled_pos_count'] + $data['cancelled_online_count'] }}</td></tr>
                                </tbody>
                            </table>
                        </div>
                        <p class="mb-0">{{ $data['reconciliation'] }}</p>
                    @elseif($report === 'online')
                        <p>{{ $data['note'] }}</p>
                        <div class="table-responsive">
                            <table class="table table-sm">
                                <thead><tr><th>Date</th><th>Order No</th><th>Customer</th><th>Place of Supply</th><th class="text-end">Subtotal*</th><th class="text-end">Taxable*</th><th class="text-end">Tax*</th><th class="text-end">Shipping</th><th class="text-end">Discount</th><th class="text-end">Total</th><th>Payment</th><th>Status</th></tr></thead>
                                <tbody>
                                    @forelse($data['rows'] as $r)
                                        <tr><td>{{ $r['date'] }}</td><td>{{ $r['order_number'] }}</td><td>{{ $r['customer'] }}</td><td>{{ $r['place_of_supply'] }}</td><td class="text-end">₹{{ number_format($r['subtotal'], 2) }}</td><td class="text-end">₹{{ number_format($r['taxable'], 2) }}</td><td class="text-end">₹{{ number_format($r['tax'], 2) }}</td><td class="text-end">₹{{ number_format($r['shipping'], 2) }}</td><td class="text-end">₹{{ number_format($r['discount'], 2) }}</td><td class="text-end">₹{{ number_format($r['total'], 2) }}</td><td>{{ $r['payment_method'] }} / {{ $r['payment_status'] }}</td><td>{{ $r['status'] }}</td></tr>
                                    @empty
                                        <tr><td colspan="12" class="text-center text-muted">No online orders for this shop in this period.</td></tr>
                                    @endforelse
                                </tbody>
                                <tfoot><tr class="fw-bold"><td colspan="4">TOTAL ({{ $data['totals']['count'] }} order(s))</td><td class="text-end">₹{{ number_format($data['totals']['subtotal'], 2) }}</td><td class="text-end">₹{{ number_format($data['totals']['taxable'], 2) }}</td><td class="text-end">₹{{ number_format($data['totals']['tax'], 2) }}</td><td class="text-end">₹{{ number_format($data['totals']['shipping'], 2) }}</td><td class="text-end">₹{{ number_format($data['totals']['discount'], 2) }}</td><td class="text-end">₹{{ number_format($data['totals']['total'], 2) }}</td><td colspan="2"></td></tr></tfoot>
                            </table>
                        </div>
                        <p class="text-muted small mb-0">* Subtotal is GST-inclusive as charged at checkout; tax is the 18% GST-inclusive component stored/derived by checkout. These orders have no POS Invoice row and are not included in the Sales Register (R1) — the combined total is shown in the Business Overview (R6).</p>
                    @endif

                    @if(!empty($data['cancelled']))
                        <hr>
                        <h5>Cancelled / void — excluded from the totals above</h5>
                        <div class="table-responsive">
                            <table class="table table-sm">
                                <thead><tr><th>Date</th><th>Invoice / Order No</th><th>Buyer / Customer</th><th class="text-end">Total</th></tr></thead>
                                <tbody>
                                    @foreach($data['cancelled'] as $c)
                                        <tr><td>{{ $c['date'] }}</td><td>{{ $c['invoice_no'] ?? $c['order_number'] }}</td><td>{{ $c['buyer'] ?? $c['customer'] }}</td><td class="text-end">₹{{ number_format($c['total'], 2) }}</td></tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </div>
            </div>

            <div class="card mt-4">
                <div class="card-body">
                    <h5>Other reports for {{ $period['label'] }}</h5>
                    @foreach($reports as $slug => $t)
                        @if($slug !== $report)
                            <a class="btn btn-sm btn-outline-primary me-2 mb-2" href="{{ route('distributor.ca-reports.show', array_merge(['report' => $slug], $periodQuery)) }}">{{ $t }}</a>
                        @endif
                    @endforeach
                    <a class="btn btn-sm btn-danger me-2 mb-2" href="{{ route('distributor.ca-reports.pack.pdf', $periodQuery) }}">Download CA Pack (PDF)</a>
                </div>
            </div>
        </div>
    </div>
@endsection
