{{-- One report's tables for PDF output (shared by the single-report PDF and the CA Pack). Expects $report and $data. --}}
@if($report === 'sales')
    <table>
        <thead><tr><th>Date</th><th>Invoice No</th><th>Buyer</th><th>Buyer GSTIN</th><th>Place of Supply</th><th>Type</th><th>Rate</th><th class="r">Taxable</th><th class="r">CGST*</th><th class="r">SGST*</th><th class="r">Tax</th><th class="r">Total</th><th class="r">Due</th></tr></thead>
        <tbody>
            @forelse($data['rows'] as $r)
                <tr><td>{{ $r['date'] }}</td><td>{{ $r['invoice_no'] }}</td><td>{{ $r['buyer'] }}</td><td>{{ $r['buyer_gstin'] }}</td><td>{{ $r['place_of_supply'] }}</td><td>{{ $r['type'] }}</td><td>{{ $r['rate'] }}</td><td class="r">{{ number_format($r['taxable'], 2) }}</td><td class="r">{{ number_format($r['cgst'], 2) }}</td><td class="r">{{ number_format($r['sgst'], 2) }}</td><td class="r">{{ number_format($r['tax'], 2) }}</td><td class="r">{{ number_format($r['total'], 2) }}</td><td class="r">{{ number_format($r['due'], 2) }}</td></tr>
            @empty
                <tr><td colspan="13">No sale invoices in this period.</td></tr>
            @endforelse
        </tbody>
        <tfoot><tr><td colspan="7"><strong>TOTAL ({{ $data['totals']['count'] }} invoice(s))</strong></td><td class="r"><strong>{{ number_format($data['totals']['taxable'], 2) }}</strong></td><td class="r"><strong>{{ number_format($data['totals']['cgst'], 2) }}</strong></td><td class="r"><strong>{{ number_format($data['totals']['sgst'], 2) }}</strong></td><td class="r"><strong>{{ number_format($data['totals']['tax'], 2) }}</strong></td><td class="r"><strong>{{ number_format($data['totals']['total'], 2) }}</strong></td><td class="r"><strong>{{ number_format($data['totals']['due'], 2) }}</strong></td></tr></tfoot>
    </table>
    <p>B2B (GSTIN on file): {{ $data['totals']['b2b_count'] }} invoice(s), taxable {{ number_format($data['totals']['b2b_taxable'], 2) }}, tax {{ number_format($data['totals']['b2b_tax'], 2) }}, total {{ number_format($data['totals']['b2b_total'], 2) }}. B2C: {{ $data['totals']['b2c_count'] }} invoice(s), taxable {{ number_format($data['totals']['b2c_taxable'], 2) }}, tax {{ number_format($data['totals']['b2c_tax'], 2) }}, total {{ number_format($data['totals']['b2c_total'], 2) }}.</p>
    <p class="small">* CGST / SGST derived (total_tax / 2, intra-state assumed). IGST 0 / not recorded.</p>
@elseif($report === 'purchases')
    <table>
        <thead><tr><th>Date</th><th>Invoice No</th><th>Supplier</th><th>Supplier GSTIN</th><th>Place of Supply</th><th>Rate</th><th class="r">Taxable</th><th class="r">CGST*</th><th class="r">SGST*</th><th class="r">Tax</th><th class="r">ITC-eligible*</th><th class="r">Total</th><th class="r">Due</th></tr></thead>
        <tbody>
            @forelse($data['rows'] as $r)
                <tr><td>{{ $r['date'] }}</td><td>{{ $r['invoice_no'] }}</td><td>{{ $r['supplier'] }}</td><td>{{ $r['supplier_gstin'] }}</td><td>{{ $r['place_of_supply'] }}</td><td>{{ $r['rate'] }}</td><td class="r">{{ number_format($r['taxable'], 2) }}</td><td class="r">{{ number_format($r['cgst'], 2) }}</td><td class="r">{{ number_format($r['sgst'], 2) }}</td><td class="r">{{ number_format($r['tax'], 2) }}</td><td class="r">{{ number_format($r['tax'], 2) }}</td><td class="r">{{ number_format($r['total'], 2) }}</td><td class="r">{{ number_format($r['due'], 2) }}</td></tr>
            @empty
                <tr><td colspan="13">No purchase invoices in this period.</td></tr>
            @endforelse
        </tbody>
        <tfoot><tr><td colspan="6"><strong>TOTAL ({{ $data['totals']['count'] }} invoice(s))</strong></td><td class="r"><strong>{{ number_format($data['totals']['taxable'], 2) }}</strong></td><td class="r"><strong>{{ number_format($data['totals']['cgst'], 2) }}</strong></td><td class="r"><strong>{{ number_format($data['totals']['sgst'], 2) }}</strong></td><td class="r"><strong>{{ number_format($data['totals']['tax'], 2) }}</strong></td><td class="r"><strong>{{ number_format($data['totals']['itc_eligible'], 2) }}</strong></td><td class="r"><strong>{{ number_format($data['totals']['total'], 2) }}</strong></td><td class="r"><strong>{{ number_format($data['totals']['due'], 2) }}</strong></td></tr></tfoot>
    </table>
    <p class="small">* ITC-eligible tax is derived from recorded purchase tax only; it is not verified against GSTR-2B. CGST / SGST derived (total_tax / 2, intra-state assumed).</p>
@elseif($report === 'gstr3b')
    <table>
        <thead><tr><th>Section</th><th>Count</th><th class="r">Taxable</th><th class="r">CGST*</th><th class="r">SGST*</th><th class="r">Tax</th><th class="r">Total</th></tr></thead>
        <tbody>
            <tr><td>Outward supplies (from Sales Register R1)</td><td>{{ $data['outward']['count'] }}</td><td class="r">{{ number_format($data['outward']['taxable'], 2) }}</td><td class="r">{{ number_format($data['outward']['cgst'], 2) }}</td><td class="r">{{ number_format($data['outward']['sgst'], 2) }}</td><td class="r">{{ number_format($data['outward']['tax'], 2) }}</td><td class="r">{{ number_format($data['outward']['total'], 2) }}</td></tr>
            <tr><td>&mdash; of which B2B</td><td>&mdash;</td><td class="r">{{ number_format($data['outward']['b2b_taxable'], 2) }}</td><td class="r">&mdash;</td><td class="r">&mdash;</td><td class="r">{{ number_format($data['outward']['b2b_tax'], 2) }}</td><td class="r">&mdash;</td></tr>
            <tr><td>&mdash; of which B2C</td><td>&mdash;</td><td class="r">{{ number_format($data['outward']['b2c_taxable'], 2) }}</td><td class="r">&mdash;</td><td class="r">&mdash;</td><td class="r">{{ number_format($data['outward']['b2c_tax'], 2) }}</td><td class="r">&mdash;</td></tr>
            <tr><td>Inward supplies (from Purchase Register R2)</td><td>{{ $data['inward']['count'] }}</td><td class="r">{{ number_format($data['inward']['taxable'], 2) }}</td><td class="r">{{ number_format($data['inward']['cgst'], 2) }}</td><td class="r">{{ number_format($data['inward']['sgst'], 2) }}</td><td class="r">{{ number_format($data['inward']['tax'], 2) }}</td><td class="r">{{ number_format($data['inward']['total'], 2) }}</td></tr>
            <tr><td><strong>ITC available (derived)</strong></td><td></td><td class="r"></td><td class="r"></td><td class="r"></td><td class="r"><strong>{{ number_format($data['itc_available'], 2) }}</strong></td><td class="r"></td></tr>
            <tr><td><strong>Tax payable (derived)</strong> &mdash; CGST {{ number_format($data['tax_payable_cgst'], 2) }} + SGST {{ number_format($data['tax_payable_sgst'], 2) }} + IGST 0.00</td><td></td><td class="r"></td><td class="r"><strong>{{ number_format($data['tax_payable_cgst'], 2) }}</strong></td><td class="r"><strong>{{ number_format($data['tax_payable_sgst'], 2) }}</strong></td><td class="r"><strong>{{ number_format($data['tax_payable'], 2) }}</strong></td><td class="r"></td></tr>
        </tbody>
    </table>
    <p>{{ $data['reconciliation'] }}</p>
    <p class="small">* CGST / SGST derived (total_tax / 2, intra-state assumed). This is a summary for filing preparation, not a GSTR filing; no portal JSON is produced.</p>
@elseif($report === 'product-wise')
    <p>{{ $data['note'] }}</p>
    <table>
        <thead><tr><th>Product</th><th>Category</th><th>HSN</th><th class="r">Qty</th><th>Rate</th><th class="r">Taxable</th><th class="r">Tax</th></tr></thead>
        <tbody>
            @forelse($data['rows'] as $r)
                <tr><td>{{ $r['product'] }}</td><td>{{ $r['category'] }}</td><td>{{ $r['hsn'] }}</td><td class="r">{{ $r['qty'] }}</td><td>{{ $r['rate'] }}</td><td class="r">{{ number_format($r['taxable'], 2) }}</td><td class="r">{{ number_format($r['tax'], 2) }}</td></tr>
            @empty
                <tr><td colspan="7">No sale items in this period.</td></tr>
            @endforelse
        </tbody>
        <tfoot><tr><td colspan="3"><strong>TOTAL</strong></td><td class="r"><strong>{{ $data['totals']['qty'] }}</strong></td><td></td><td class="r"><strong>{{ number_format($data['totals']['taxable'], 2) }}</strong></td><td class="r"><strong>{{ number_format($data['totals']['tax'], 2) }}</strong></td></tr></tfoot>
    </table>
@elseif($report === 'rate-wise')
    <table>
        <thead><tr><th>GST Rate</th><th>Lines</th><th class="r">Taxable</th><th class="r">CGST*</th><th class="r">SGST*</th><th class="r">Tax</th></tr></thead>
        <tbody>
            @forelse($data['rows'] as $r)
                <tr><td>{{ number_format($r['rate'], 2) }}%</td><td>{{ $r['lines'] }}</td><td class="r">{{ number_format($r['taxable'], 2) }}</td><td class="r">{{ number_format($r['cgst'], 2) }}</td><td class="r">{{ number_format($r['sgst'], 2) }}</td><td class="r">{{ number_format($r['tax'], 2) }}</td></tr>
            @empty
                <tr><td colspan="6">No sale items in this period.</td></tr>
            @endforelse
        </tbody>
        <tfoot><tr><td><strong>TOTAL</strong></td><td></td><td class="r"><strong>{{ number_format($data['totals']['taxable'], 2) }}</strong></td><td class="r"><strong>{{ number_format($data['totals']['cgst'], 2) }}</strong></td><td class="r"><strong>{{ number_format($data['totals']['sgst'], 2) }}</strong></td><td class="r"><strong>{{ number_format($data['totals']['tax'], 2) }}</strong></td></tr></tfoot>
    </table>
    <p>Reconciliation: rate-wise tax {{ number_format($data['totals']['tax'], 2) }} vs Sales Register (R1) tax {{ number_format($data['sales_tax'], 2) }} &mdash; difference {{ number_format($data['difference'], 2) }} (0 = reconciled). A non-zero difference means an invoice's stored total_tax does not equal the sum of its items' tax; the invoice totals in R1 are authoritative.</p>
    <p class="small">* CGST / SGST derived (tax / 2, intra-state assumed).</p>
@elseif($report === 'overview')
    <table>
        <tbody>
            <tr><td>POS sales (Sales Register R1)</td><td class="r">{{ number_format($data['sales_pos'], 2) }}</td></tr>
            <tr><td>Online sales (Addendum R7)</td><td class="r">{{ number_format($data['sales_online'], 2) }}</td></tr>
            <tr><td><strong>Total sales (R1 + R7)</strong></td><td class="r"><strong>{{ number_format($data['sales_total'], 2) }}</strong></td></tr>
            <tr><td>Total purchases (R2)</td><td class="r">{{ number_format($data['purchases_total'], 2) }}</td></tr>
            <tr><td>Tax collected (R1 tax + online tax)</td><td class="r">{{ number_format($data['tax_collected'], 2) }}</td></tr>
            <tr><td>Tax paid / ITC (R2)</td><td class="r">{{ number_format($data['tax_paid'], 2) }}</td></tr>
            <tr><td><strong>Tax payable (derived)</strong></td><td class="r"><strong>{{ number_format($data['tax_payable_derived'], 2) }}</strong></td></tr>
            <tr><td>Outstanding / due (POS due + online unpaid)</td><td class="r">{{ number_format($data['outstanding_due'], 2) }}</td></tr>
            <tr><td>Orders in period (POS + online)</td><td class="r">{{ $data['orders_count'] }}</td></tr>
            <tr><td>Cancelled / void in period (excluded from totals)</td><td class="r">{{ $data['cancelled_pos_count'] + $data['cancelled_online_count'] }}</td></tr>
        </tbody>
    </table>
    <p>{{ $data['reconciliation'] }}</p>
@elseif($report === 'online')
    <p>{{ $data['note'] }}</p>
    <table>
        <thead><tr><th>Date</th><th>Order No</th><th>Customer</th><th>Place of Supply</th><th class="r">Subtotal*</th><th class="r">Taxable*</th><th class="r">Tax*</th><th class="r">Shipping</th><th class="r">Discount</th><th class="r">Total</th><th>Payment</th><th>Status</th></tr></thead>
        <tbody>
            @forelse($data['rows'] as $r)
                <tr><td>{{ $r['date'] }}</td><td>{{ $r['order_number'] }}</td><td>{{ $r['customer'] }}</td><td>{{ $r['place_of_supply'] }}</td><td class="r">{{ number_format($r['subtotal'], 2) }}</td><td class="r">{{ number_format($r['taxable'], 2) }}</td><td class="r">{{ number_format($r['tax'], 2) }}</td><td class="r">{{ number_format($r['shipping'], 2) }}</td><td class="r">{{ number_format($r['discount'], 2) }}</td><td class="r">{{ number_format($r['total'], 2) }}</td><td>{{ $r['payment_method'] }} / {{ $r['payment_status'] }}</td><td>{{ $r['status'] }}</td></tr>
            @empty
                <tr><td colspan="12">No online orders for this shop in this period.</td></tr>
            @endforelse
        </tbody>
        <tfoot><tr><td colspan="4"><strong>TOTAL ({{ $data['totals']['count'] }} order(s))</strong></td><td class="r"><strong>{{ number_format($data['totals']['subtotal'], 2) }}</strong></td><td class="r"><strong>{{ number_format($data['totals']['taxable'], 2) }}</strong></td><td class="r"><strong>{{ number_format($data['totals']['tax'], 2) }}</strong></td><td class="r"><strong>{{ number_format($data['totals']['shipping'], 2) }}</strong></td><td class="r"><strong>{{ number_format($data['totals']['discount'], 2) }}</strong></td><td class="r"><strong>{{ number_format($data['totals']['total'], 2) }}</strong></td><td colspan="2"></td></tr></tfoot>
    </table>
    <p class="small">* Subtotal is GST-inclusive as charged at checkout; tax is the 18% GST-inclusive component stored/derived by checkout. These orders have no POS Invoice row and are not included in the Sales Register (R1) &mdash; the combined total is shown in the Business Overview (R6).</p>
@endif

@if(!empty($data['cancelled']))
    <h3>Cancelled / void &mdash; excluded from the totals above</h3>
    <table>
        <thead><tr><th>Date</th><th>Invoice / Order No</th><th>Buyer / Customer</th><th class="r">Total</th></tr></thead>
        <tbody>
            @foreach($data['cancelled'] as $c)
                <tr><td>{{ $c['date'] }}</td><td>{{ $c['invoice_no'] ?? $c['order_number'] }}</td><td>{{ $c['buyer'] ?? $c['customer'] }}</td><td class="r">{{ number_format($c['total'], 2) }}</td></tr>
            @endforeach
        </tbody>
    </table>
@endif
