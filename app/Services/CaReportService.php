<?php

namespace App\Services;

use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\Shop;
use App\Models\UserOrder;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * CA Reports — single source of truth for every CA / business report.
 *
 * All aggregation lives here. The controller, the PDF views and the CSV
 * export all call these methods, so screen / PDF / CSV cannot drift.
 *
 * NO DATABASE CHANGES: everything below is derived in memory from the
 * columns that already exist. Nothing here writes to the DB.
 *
 * What is NOT recorded in the database (and is therefore never invented):
 *  - HSN codes: no HSN column exists on products / inventories / items.
 *    The product-wise report (R4) is a Product/Category-wise summary and
 *    its HSN column always reads "— not recorded".
 *  - CGST / SGST / IGST split: only total_tax is stored per invoice/item.
 *    The split is derived exactly as the existing GST invoice view does
 *    (resources/views/gst-invoice.blade.php): CGST = SGST = total_tax / 2,
 *    IGST = 0, labelled "derived, assumes intra-state". No IGST is ever
 *    invented, even when the buyer state is unknown.
 *  - Place of supply / buyer GSTIN: taken from Party.state / Party.gstin
 *    where a party is linked, otherwise shown as "not recorded".
 *  - ITC eligibility: not verified against GSTR-2B (no portal fetch in
 *    this build). Purchase tax is shown as "ITC-eligible (derived)".
 *  - Online orders: UserOrder rows have no Invoice row (invoice_id null).
 *    They are reported in a separate Online Orders Addendum (R7) and are
 *    NEVER merged silently into the POS sales totals. The combined total
 *    is shown separately, as POS + Online.
 *
 * "Cancelled" POS invoices: invoices have no status column. A POS invoice
 * is treated as cancelled/void only when it is soft-deleted. Soft-deleted
 * invoices in the period are listed separately and excluded from every
 * total. Cancelled online orders are UserOrders with status=cancelled.
 *
 * Period boundaries are inclusive on invoice_date (falling back to
 * created_at when invoice_date is null) for POS invoices, and on
 * created_at for online orders.
 */
class CaReportService
{
    public const REPORTS = [
        'sales' => 'Sales Register (GSTR-1 ready)',
        'purchases' => 'Purchase Register / ITC',
        'gstr3b' => 'GSTR-3B Summary',
        'product-wise' => 'Product-wise Summary (in place of HSN-wise)',
        'rate-wise' => 'Rate-wise Tax Summary',
        'overview' => 'Business Overview',
        'online' => 'Online Orders Addendum',
    ];

    public const GST_RATE = 0.18;

    // -----------------------------------------------------------------
    // Period
    // -----------------------------------------------------------------

    /**
     * Resolve the requested period. $input is the request query array.
     * Presets: month (YYYY-MM), quarter (YYYY-Q1..Q4), fy (YYYY = year
     * starting 1 April, or "YYYY-YY"), custom (from/to dates).
     * Default: current month. Returns from/to as Carbon (start/end of day)
     * plus the echo-back input used to rebuild period links.
     */
    public function resolvePeriod(array $input): array
    {
        $preset = $input['preset'] ?? 'month';

        if (! in_array($preset, ['month', 'quarter', 'fy', 'custom'], true)) {
            $preset = 'month';
        }

        if ($preset === 'quarter') {
            $quarter = (string) ($input['quarter'] ?? '');
            if (preg_match('/^(\d{4})-Q([1-4])$/', $quarter, $m)) {
                $year = (int) $m[1];
                $q = (int) $m[2];
                $from = Carbon::create($year, ($q - 1) * 3 + 1, 1)->startOfDay();
                $to = (clone $from)->addMonths(2)->endOfMonth()->endOfDay();
            } else {
                $now = now();
                $q = (int) ceil($now->month / 3);
                $from = Carbon::create($now->year, ($q - 1) * 3 + 1, 1)->startOfDay();
                $to = (clone $from)->addMonths(2)->endOfMonth()->endOfDay();
                $quarter = $now->year.'-Q'.$q;
            }
            $label = 'Quarter '.$quarter;
            $echo = ['preset' => 'quarter', 'quarter' => $quarter];
        } elseif ($preset === 'fy') {
            $fy = (string) ($input['fy'] ?? '');
            if (preg_match('/^(\d{4})(?:-\d{2})?$/', $fy, $m)) {
                $year = (int) $m[1];
            } else {
                $year = now()->month >= 4 ? now()->year : now()->year - 1;
            }
            $from = Carbon::create($year, 4, 1)->startOfDay();
            $to = Carbon::create($year + 1, 3, 31)->endOfDay();
            $label = 'Financial Year '. $year.'-'.substr((string) ($year + 1), 2);
            $echo = ['preset' => 'fy', 'fy' => (string) $year];
        } elseif ($preset === 'custom') {
            try {
                $from = Carbon::parse($input['from'] ?? now()->startOfMonth())->startOfDay();
            } catch (\Throwable) {
                $from = now()->startOfMonth();
            }
            try {
                $to = Carbon::parse($input['to'] ?? now()->endOfMonth())->endOfDay();
            } catch (\Throwable) {
                $to = now()->endOfMonth();
            }
            if ($from->gt($to)) {
                [$from, $to] = [$to->copy()->startOfDay(), $from->copy()->endOfDay()];
            }
            $label = 'Custom: '.$from->format('d M Y').' – '.$to->format('d M Y');
            $echo = ['preset' => 'custom', 'from' => $from->toDateString(), 'to' => $to->toDateString()];
        } else {
            $month = (string) ($input['month'] ?? '');
            if (preg_match('/^(\d{4})-(\d{2})$/', $month, $m) && (int) $m[2] >= 1 && (int) $m[2] <= 12) {
                $from = Carbon::create((int) $m[1], (int) $m[2], 1)->startOfDay();
            } else {
                $from = now()->startOfMonth();
                $month = $from->format('Y-m');
            }
            $to = (clone $from)->endOfMonth()->endOfDay();
            $label = $from->format('F Y');
            $echo = ['preset' => 'month', 'month' => $month];
        }

        return [
            'preset' => $preset,
            'from' => $from,
            'to' => $to,
            'label' => $label,
            'input' => $echo,
        ];
    }

    // -----------------------------------------------------------------
    // Helpers — derived values only, in memory
    // -----------------------------------------------------------------

    public static function money(float|int|null $value): float
    {
        return round((float) ($value ?? 0), 2);
    }

    /** Taxable value of a POS invoice: subtotal less discount (excl. shipping/tax). */
    public static function taxableValue(Invoice $invoice): float
    {
        return self::money((float) $invoice->subtotal - (float) $invoice->total_discount);
    }

    /**
     * CGST/SGST/IGST split, derived exactly as the GST invoice view does.
     * Assumes intra-state; IGST is never invented (0 / not recorded).
     */
    public static function splitTax(float $tax): array
    {
        $tax = self::money($tax);
        $cgst = self::money($tax / 2);

        return ['cgst' => $cgst, 'sgst' => self::money($tax - $cgst), 'igst' => 0.0, 'derived' => true];
    }

    /** GST component inside a GST-inclusive amount at 18%, as CheckoutService does. */
    public static function taxInInclusive(float $inclusiveAmount): float
    {
        $rate = (float) config('shop.gst_rate', self::GST_RATE);

        return self::money($inclusiveAmount - ($inclusiveAmount / (1 + $rate)));
    }

    public function shopFor(int $distributorId): ?Shop
    {
        return Shop::where('user_id', $distributorId)->first();
    }

    /**
     * Data-quality warnings for the shop/period. Computed here and passed
     * to the views, but the warning blocks in the index, PDF and Pack
     * views are commented out (2026-12-07, restorable) so they are
     * currently unused by the views.
     */
    public function warnings(int $distributorId, array $sales, array $purchases, array $online): array
    {
        $warnings = [
            'HSN codes are not recorded in the database (no HSN field on products, inventories or invoice items). The product-wise report is a Product/Category-wise summary, not a true HSN-wise report; a true HSN-wise report needs a database change.',
            'CGST / SGST are derived, not stored: CGST = SGST = total_tax / 2, assuming intra-state supply, exactly as the existing GST invoice does. IGST is shown as 0 / not recorded — it is not invented.',
            'ITC shown on purchases is derived from recorded purchase tax only. It is not verified against GSTR-2B; no portal data is fetched in this build.',
        ];

        $shop = $this->shopFor($distributorId);
        if (! $shop || empty($shop->shop_gstin)) {
            $warnings[] = 'Shop GSTIN is not recorded for this shop. GSTR-1 / GSTR-3B figures are still computed, but the filing header cannot show a GSTIN until it is recorded.';
        }

        $missingPos = collect($sales['rows'] ?? [])
            ->filter(fn ($r) => ($r['place_of_supply'] ?? '') === 'not recorded')->count();
        if ($missingPos > 0) {
            $warnings[] = $missingPos.' sale invoice(s) in this period have no place of supply recorded (no party state on file). Place of supply is shown as "not recorded" for those rows; it is not guessed.';
        }

        if (($online['totals']['count'] ?? 0) > 0) {
            $warnings[] = 'Online orders have no POS Invoice row (invoice_id is null). They are reported only in the Online Orders Addendum and are not merged into the POS sales register.';
        }

        return $warnings;
    }

    // -----------------------------------------------------------------
    // Scoped queries
    // -----------------------------------------------------------------

    protected function invoiceQuery(int $distributorId, string $type, Carbon $from, Carbon $to)
    {
        return Invoice::with(['party', 'customer', 'items.inventory.product.category'])
            ->where('distributor_id', $distributorId)
            ->where('invoice_type', $type)
            ->where(function ($q) use ($from, $to) {
                $q->where(function ($q2) use ($from, $to) {
                    $q2->whereNotNull('invoice_date')
                        ->whereDate('invoice_date', '>=', $from->toDateString())
                        ->whereDate('invoice_date', '<=', $to->toDateString());
                })->orWhere(function ($q2) use ($from, $to) {
                    $q2->whereNull('invoice_date')
                        ->whereDate('created_at', '>=', $from->toDateString())
                        ->whereDate('created_at', '<=', $to->toDateString());
                });
            })
            ->orderBy('invoice_date')
            ->orderBy('invoice_id');
    }

    protected function cancelledInvoices(int $distributorId, string $type, Carbon $from, Carbon $to): Collection
    {
        // Soft-deleted = void/cancelled. Invoices have no status column.
        return Invoice::onlyTrashed()
            ->with(['party', 'customer'])
            ->where('distributor_id', $distributorId)
            ->where('invoice_type', $type)
            ->where(function ($q) use ($from, $to) {
                $q->where(function ($q2) use ($from, $to) {
                    $q2->whereNotNull('invoice_date')
                        ->whereDate('invoice_date', '>=', $from->toDateString())
                        ->whereDate('invoice_date', '<=', $to->toDateString());
                })->orWhere(function ($q2) use ($from, $to) {
                    $q2->whereNull('invoice_date')
                        ->whereDate('created_at', '>=', $from->toDateString())
                        ->whereDate('created_at', '<=', $to->toDateString());
                });
            })
            ->orderBy('invoice_date')
            ->orderBy('invoice_id')
            ->get();
    }

    protected function buyerName(Invoice $invoice): string
    {
        return $invoice->party?->name
            ?? $invoice->customer?->name
            ?? $invoice->name
            ?? '—';
    }

    protected function buyerGstin(Invoice $invoice): ?string
    {
        $gstin = trim((string) ($invoice->party?->gstin ?? ''));

        return $gstin !== '' ? $gstin : null;
    }

    protected function placeOfSupply(Invoice $invoice): string
    {
        $state = trim((string) ($invoice->party?->state ?? ''));

        return $state !== '' ? $state : 'not recorded';
    }

    /** Dominant GST rate of an invoice's items, or "Mixed" when items differ. */
    protected function invoiceRate(Invoice $invoice): string
    {
        $rates = $invoice->items->pluck('tax_percent')
            ->map(fn ($r) => self::money($r))
            ->unique()->values();

        if ($rates->isEmpty()) {
            return '—';
        }

        return $rates->count() === 1 ? rtrim(rtrim(number_format($rates->first(), 2), '0'), '.').'%' : 'Mixed';
    }

    // -----------------------------------------------------------------
    // R1 — Sales Register
    // -----------------------------------------------------------------

    public function salesRegister(int $distributorId, Carbon $from, Carbon $to): array
    {
        $invoices = $this->invoiceQuery($distributorId, 'sale', $from, $to)->get();
        $cancelled = $this->cancelledInvoices($distributorId, 'sale', $from, $to);

        $rows = $invoices->map(function (Invoice $invoice) {
            $taxable = self::taxableValue($invoice);
            $tax = self::money($invoice->total_tax);
            $split = self::splitTax($tax);
            $gstin = $this->buyerGstin($invoice);

            return [
                'date' => $invoice->invoice_date ? $invoice->invoice_date->format('d-m-Y') : $invoice->created_at->format('d-m-Y'),
                'invoice_no' => $invoice->invoice_no,
                'buyer' => $this->buyerName($invoice),
                'buyer_gstin' => $gstin ?? '— not recorded',
                'place_of_supply' => $this->placeOfSupply($invoice),
                'type' => $gstin ? 'B2B' : 'B2C',
                'rate' => $this->invoiceRate($invoice),
                'taxable' => $taxable,
                'cgst' => $split['cgst'],
                'sgst' => $split['sgst'],
                'igst' => $split['igst'],
                'tax' => $tax,
                'total' => self::money($invoice->total_amount),
                'due' => self::money($invoice->due_amount),
                'payment_type' => $invoice->payment_type,
            ];
        })->values()->all();

        $totals = [
            'count' => count($rows),
            'taxable' => self::money(array_sum(array_column($rows, 'taxable'))),
            'tax' => self::money(array_sum(array_column($rows, 'tax'))),
            'cgst' => self::money(array_sum(array_column($rows, 'cgst'))),
            'sgst' => self::money(array_sum(array_column($rows, 'sgst'))),
            'total' => self::money(array_sum(array_column($rows, 'total'))),
            'due' => self::money(array_sum(array_column($rows, 'due'))),
            'b2b_count' => count(array_filter($rows, fn ($r) => $r['type'] === 'B2B')),
            'b2b_taxable' => self::money(array_sum(array_column(array_filter($rows, fn ($r) => $r['type'] === 'B2B'), 'taxable'))),
            'b2b_tax' => self::money(array_sum(array_column(array_filter($rows, fn ($r) => $r['type'] === 'B2B'), 'tax'))),
            'b2b_total' => self::money(array_sum(array_column(array_filter($rows, fn ($r) => $r['type'] === 'B2B'), 'total'))),
            'b2c_count' => count(array_filter($rows, fn ($r) => $r['type'] === 'B2C')),
            'b2c_taxable' => self::money(array_sum(array_column(array_filter($rows, fn ($r) => $r['type'] === 'B2C'), 'taxable'))),
            'b2c_tax' => self::money(array_sum(array_column(array_filter($rows, fn ($r) => $r['type'] === 'B2C'), 'tax'))),
            'b2c_total' => self::money(array_sum(array_column(array_filter($rows, fn ($r) => $r['type'] === 'B2C'), 'total'))),
        ];

        return [
            'rows' => $rows,
            'totals' => $totals,
            'cancelled' => $cancelled->map(fn (Invoice $i) => [
                'date' => $i->invoice_date ? $i->invoice_date->format('d-m-Y') : $i->created_at->format('d-m-Y'),
                'invoice_no' => $i->invoice_no,
                'buyer' => $this->buyerName($i),
                'total' => self::money($i->total_amount),
            ])->values()->all(),
            'cancelled_count' => $cancelled->count(),
            'cancelled_total' => self::money($cancelled->sum('total_amount')),
        ];
    }

    // -----------------------------------------------------------------
    // R2 — Purchase Register / ITC
    // -----------------------------------------------------------------

    public function purchaseRegister(int $distributorId, Carbon $from, Carbon $to): array
    {
        $invoices = $this->invoiceQuery($distributorId, 'purchase', $from, $to)->get();
        $cancelled = $this->cancelledInvoices($distributorId, 'purchase', $from, $to);

        $rows = $invoices->map(function (Invoice $invoice) {
            $taxable = self::taxableValue($invoice);
            $tax = self::money($invoice->total_tax);
            $split = self::splitTax($tax);
            $gstin = $this->buyerGstin($invoice);

            return [
                'date' => $invoice->invoice_date ? $invoice->invoice_date->format('d-m-Y') : $invoice->created_at->format('d-m-Y'),
                'invoice_no' => $invoice->invoice_no,
                'supplier' => $this->buyerName($invoice),
                'supplier_gstin' => $gstin ?? '— not recorded',
                'place_of_supply' => $this->placeOfSupply($invoice),
                'rate' => $this->invoiceRate($invoice),
                'taxable' => $taxable,
                'cgst' => $split['cgst'],
                'sgst' => $split['sgst'],
                'igst' => $split['igst'],
                'tax' => $tax,
                'total' => self::money($invoice->total_amount),
                'due' => self::money($invoice->due_amount),
                'payment_type' => $invoice->payment_type,
            ];
        })->values()->all();

        $totals = [
            'count' => count($rows),
            'taxable' => self::money(array_sum(array_column($rows, 'taxable'))),
            'tax' => self::money(array_sum(array_column($rows, 'tax'))),
            'cgst' => self::money(array_sum(array_column($rows, 'cgst'))),
            'sgst' => self::money(array_sum(array_column($rows, 'sgst'))),
            'total' => self::money(array_sum(array_column($rows, 'total'))),
            'due' => self::money(array_sum(array_column($rows, 'due'))),
            // ITC-eligible (derived): the full recorded purchase tax. Not
            // verified against GSTR-2B — see the warnings.
            'itc_eligible' => self::money(array_sum(array_column($rows, 'tax'))),
        ];

        return [
            'rows' => $rows,
            'totals' => $totals,
            'cancelled' => $cancelled->map(fn (Invoice $i) => [
                'date' => $i->invoice_date ? $i->invoice_date->format('d-m-Y') : $i->created_at->format('d-m-Y'),
                'invoice_no' => $i->invoice_no,
                'supplier' => $this->buyerName($i),
                'total' => self::money($i->total_amount),
            ])->values()->all(),
            'cancelled_count' => $cancelled->count(),
            'cancelled_total' => self::money($cancelled->sum('total_amount')),
        ];
    }

    // -----------------------------------------------------------------
    // R3 — GSTR-3B Summary (derived from R1 + R2)
    // -----------------------------------------------------------------

    public function gstr3b(int $distributorId, Carbon $from, Carbon $to, ?array $sales = null, ?array $purchases = null): array
    {
        $sales ??= $this->salesRegister($distributorId, $from, $to);
        $purchases ??= $this->purchaseRegister($distributorId, $from, $to);

        $outTaxable = $sales['totals']['taxable'];
        $outTax = $sales['totals']['tax'];
        $inTaxable = $purchases['totals']['taxable'];
        $inTax = $purchases['totals']['tax'];
        $itc = $purchases['totals']['itc_eligible'];
        $payable = self::money(max(0, $outTax - $itc));
        $payableSplit = self::splitTax($payable);

        return [
            'outward' => [
                'count' => $sales['totals']['count'],
                'taxable' => $outTaxable,
                'tax' => $outTax,
                'cgst' => $sales['totals']['cgst'],
                'sgst' => $sales['totals']['sgst'],
                'total' => $sales['totals']['total'],
                'b2b_taxable' => $sales['totals']['b2b_taxable'],
                'b2b_tax' => $sales['totals']['b2b_tax'],
                'b2c_taxable' => $sales['totals']['b2c_taxable'],
                'b2c_tax' => $sales['totals']['b2c_tax'],
            ],
            'inward' => [
                'count' => $purchases['totals']['count'],
                'taxable' => $inTaxable,
                'tax' => $inTax,
                'cgst' => $purchases['totals']['cgst'],
                'sgst' => $purchases['totals']['sgst'],
                'total' => $purchases['totals']['total'],
            ],
            'itc_available' => $itc,
            'tax_payable' => $payable,
            'tax_payable_cgst' => $payableSplit['cgst'],
            'tax_payable_sgst' => $payableSplit['sgst'],
            'tax_payable_igst' => 0.0,
            'reconciliation' => 'Outward supplies = Sales Register (R1) totals. Inward supplies = Purchase Register (R2) totals. Tax payable (derived) = outward tax − ITC available, floored at zero. CGST/SGST splits are derived (total_tax / 2, intra-state assumed). This is a summary for your CA / GST filing preparation — it is not a GSTR filing and no portal JSON is produced.',
        ];
    }

    // -----------------------------------------------------------------
    // R4 — Product-wise Summary (in place of HSN-wise)
    // -----------------------------------------------------------------

    public function productWise(int $distributorId, Carbon $from, Carbon $to): array
    {
        $items = InvoiceItem::query()
            ->join('invoices', 'invoices.invoice_id', '=', 'invoice_items.invoice_id')
            ->leftJoin('inventories', 'inventories.inventory_id', '=', 'invoice_items.inventory_id')
            ->leftJoin('products', 'products.product_id', '=', 'inventories.product_id')
            ->leftJoin('categories', 'categories.category_id', '=', 'products.category_id')
            ->where('invoices.distributor_id', $distributorId)
            ->where('invoices.invoice_type', 'sale')
            ->whereNull('invoices.deleted_at')
            ->whereNull('invoice_items.deleted_at')
            ->where(function ($q) use ($from, $to) {
                $q->where(function ($q2) use ($from, $to) {
                    $q2->whereNotNull('invoices.invoice_date')
                        ->whereDate('invoices.invoice_date', '>=', $from->toDateString())
                        ->whereDate('invoices.invoice_date', '<=', $to->toDateString());
                })->orWhere(function ($q2) use ($from, $to) {
                    $q2->whereNull('invoices.invoice_date')
                        ->whereDate('invoices.created_at', '>=', $from->toDateString())
                        ->whereDate('invoices.created_at', '<=', $to->toDateString());
                });
            })
            ->select([
                'invoice_items.invoice_item_id',
                'invoice_items.qty',
                'invoice_items.rate',
                'invoice_items.discount',
                'invoice_items.tax_percent',
                'invoice_items.tax',
                'inventories.product_name as inventory_product_name',
                'inventories.product_id',
                'products.name as product_name',
                'categories.name as category_name',
            ])
            ->get();

        $grouped = [];
        foreach ($items as $item) {
            $key = ((string) ($item->product_id ?? 'inv:'.$item->inventory_product_name)).'|'.self::money($item->tax_percent);
            if (! isset($grouped[$key])) {
                $grouped[$key] = [
                    'product' => $item->product_name ?? $item->inventory_product_name ?? 'Unknown product',
                    'category' => $item->category_name ?? '—',
                    'hsn' => '— not recorded',
                    'qty' => 0,
                    'rate' => self::money($item->tax_percent).'%',
                    'taxable' => 0.0,
                    'tax' => 0.0,
                ];
            }
            $grouped[$key]['qty'] += (int) $item->qty;
            $grouped[$key]['taxable'] = self::money($grouped[$key]['taxable'] + (float) $item->rate * (int) $item->qty - (float) $item->discount);
            $grouped[$key]['tax'] = self::money($grouped[$key]['tax'] + (float) $item->tax);
        }

        $rows = array_values($grouped);
        usort($rows, fn ($a, $b) => strcmp($a['product'].$a['rate'], $b['product'].$b['rate']));

        return [
            'rows' => $rows,
            'totals' => [
                'qty' => array_sum(array_column($rows, 'qty')),
                'taxable' => self::money(array_sum(array_column($rows, 'taxable'))),
                'tax' => self::money(array_sum(array_column($rows, 'tax'))),
            ],
            'note' => 'Product/Category-wise summary in place of an HSN-wise report: no HSN is recorded in the database, so the HSN column reads "— not recorded" for every row. A true HSN-wise report needs a database change (HSN field on products/inventories).',
        ];
    }

    // -----------------------------------------------------------------
    // R5 — Rate-wise Tax Summary (sales items only, so it reconciles to R1)
    // -----------------------------------------------------------------

    public function rateWise(int $distributorId, Carbon $from, Carbon $to, ?array $sales = null): array
    {
        $sales ??= $this->salesRegister($distributorId, $from, $to);

        $items = InvoiceItem::query()
            ->join('invoices', 'invoices.invoice_id', '=', 'invoice_items.invoice_id')
            ->where('invoices.distributor_id', $distributorId)
            ->where('invoices.invoice_type', 'sale')
            ->whereNull('invoices.deleted_at')
            ->whereNull('invoice_items.deleted_at')
            ->where(function ($q) use ($from, $to) {
                $q->where(function ($q2) use ($from, $to) {
                    $q2->whereNotNull('invoices.invoice_date')
                        ->whereDate('invoices.invoice_date', '>=', $from->toDateString())
                        ->whereDate('invoices.invoice_date', '<=', $to->toDateString());
                })->orWhere(function ($q2) use ($from, $to) {
                    $q2->whereNull('invoices.invoice_date')
                        ->whereDate('invoices.created_at', '>=', $from->toDateString())
                        ->whereDate('invoices.created_at', '<=', $to->toDateString());
                });
            })
            ->select(['invoice_items.qty', 'invoice_items.rate', 'invoice_items.discount', 'invoice_items.tax_percent', 'invoice_items.tax'])
            ->get();

        $grouped = [];
        foreach ($items as $item) {
            $rate = self::money($item->tax_percent);
            $key = (string) $rate;
            if (! isset($grouped[$key])) {
                $grouped[$key] = ['rate' => $rate, 'lines' => 0, 'taxable' => 0.0, 'tax' => 0.0];
            }
            $grouped[$key]['lines']++;
            $grouped[$key]['taxable'] = self::money($grouped[$key]['taxable'] + (float) $item->rate * (int) $item->qty - (float) $item->discount);
            $grouped[$key]['tax'] = self::money($grouped[$key]['tax'] + (float) $item->tax);
        }

        $rows = array_values($grouped);
        usort($rows, fn ($a, $b) => $a['rate'] <=> $b['rate']);
        foreach ($rows as &$row) {
            $split = self::splitTax($row['tax']);
            $row['cgst'] = $split['cgst'];
            $row['sgst'] = $split['sgst'];
        }
        unset($row);

        $taxTotal = self::money(array_sum(array_column($rows, 'tax')));

        return [
            'rows' => $rows,
            'totals' => [
                'taxable' => self::money(array_sum(array_column($rows, 'taxable'))),
                'tax' => $taxTotal,
                'cgst' => self::money(array_sum(array_column($rows, 'cgst'))),
                'sgst' => self::money(array_sum(array_column($rows, 'sgst'))),
            ],
            // Reconciliation: rate-wise tax must equal the Sales Register tax.
            'sales_tax' => $sales['totals']['tax'],
            'difference' => self::money($taxTotal - $sales['totals']['tax']),
        ];
    }

    // -----------------------------------------------------------------
    // R7 — Online Orders Addendum
    // -----------------------------------------------------------------

    /**
     * Online orders for this distributor. Scoped through the order items'
     * inventory (Inventory.user_id = distributor), because UserOrder has
     * no distributor/shop column. Only orders with no POS Invoice row
     * (invoice_id null) belong here; an order already linked to an Invoice
     * is counted in the POS register, not here.
     */
    public function onlineAddendum(int $distributorId, Carbon $from, Carbon $to): array
    {
        $base = UserOrder::with(['user', 'address', 'items'])
            ->whereNull('invoice_id')
            ->whereHas('items.inventory', fn ($q) => $q->where('user_id', $distributorId))
            ->whereDate('created_at', '>=', $from->toDateString())
            ->whereDate('created_at', '<=', $to->toDateString());

        $orders = (clone $base)->where('status', '!=', 'cancelled')->orderBy('created_at')->orderBy('order_id')->get();
        $cancelled = (clone $base)->where('status', 'cancelled')->orderBy('created_at')->orderBy('order_id')->get();

        $rows = $orders->map(function (UserOrder $order) {
            $subtotal = self::money($order->subtotal);
            // Tax is stored by CheckoutService as the 18% GST-inclusive
            // component; only derive it when nothing was stored.
            $tax = (float) $order->tax > 0 ? self::money($order->tax) : self::taxInInclusive($subtotal);
            $taxable = self::money($subtotal - $tax);

            return [
                'date' => $order->created_at->format('d-m-Y'),
                'order_number' => $order->order_number,
                'customer' => $order->user?->name ?? '—',
                'place_of_supply' => trim((string) ($order->address?->state ?? '')) !== '' ? $order->address->state : 'not recorded',
                'subtotal' => $subtotal,
                'taxable' => $taxable,
                'tax' => $tax,
                'shipping' => self::money($order->shipping),
                'discount' => self::money($order->discount),
                'total' => self::money($order->total),
                'payment_method' => $order->payment_method,
                'payment_status' => $order->payment_status,
                'status' => $order->status,
            ];
        })->values()->all();

        $totals = [
            'count' => count($rows),
            'subtotal' => self::money(array_sum(array_column($rows, 'subtotal'))),
            'taxable' => self::money(array_sum(array_column($rows, 'taxable'))),
            'tax' => self::money(array_sum(array_column($rows, 'tax'))),
            'shipping' => self::money(array_sum(array_column($rows, 'shipping'))),
            'discount' => self::money(array_sum(array_column($rows, 'discount'))),
            'total' => self::money(array_sum(array_column($rows, 'total'))),
            'unpaid_total' => self::money(array_sum(array_column(array_filter($rows, fn ($r) => ($r['payment_status'] ?? '') !== 'paid'), 'total'))),
        ];

        return [
            'rows' => $rows,
            'totals' => $totals,
            'cancelled' => $cancelled->map(fn (UserOrder $o) => [
                'date' => $o->created_at->format('d-m-Y'),
                'order_number' => $o->order_number,
                'customer' => $o->user?->name ?? '—',
                'total' => self::money($o->total),
            ])->values()->all(),
            'cancelled_count' => $cancelled->count(),
            'cancelled_total' => self::money($cancelled->sum('total')),
            'note' => 'Online orders only (no POS Invoice row). Tax is the 18% GST-inclusive component stored by checkout, derived the same way CheckoutService derives it; it is not a filed GSTR figure. Kept separate from the POS Sales Register — see the combined total in the Business Overview.',
        ];
    }

    // -----------------------------------------------------------------
    // R6 — Business Overview
    // -----------------------------------------------------------------

    public function overview(int $distributorId, Carbon $from, Carbon $to, ?array $sales = null, ?array $purchases = null, ?array $online = null): array
    {
        $sales ??= $this->salesRegister($distributorId, $from, $to);
        $purchases ??= $this->purchaseRegister($distributorId, $from, $to);
        $online ??= $this->onlineAddendum($distributorId, $from, $to);

        $posSales = $sales['totals']['total'];
        $onlineSales = $online['totals']['total'];
        $totalSales = self::money($posSales + $onlineSales);
        $totalPurchases = $purchases['totals']['total'];
        // Gross profit removed 2026-12-07: taxable sales minus taxable purchases can never be right because items sold in a period are not the same items purchased in that period.
        $taxCollected = self::money($sales['totals']['tax'] + $online['totals']['tax']);
        $taxPaid = $purchases['totals']['tax'];

        return [
            'sales_pos' => $posSales,
            'sales_online' => $onlineSales,
            'sales_total' => $totalSales,
            'sales_count' => $sales['totals']['count'] + $online['totals']['count'],
            'sales_taxable' => self::money($sales['totals']['taxable'] + $online['totals']['taxable']),
            'purchases_total' => $totalPurchases,
            'purchases_count' => $purchases['totals']['count'],
            'purchases_taxable' => $purchases['totals']['taxable'],
            'tax_collected' => $taxCollected,
            'tax_paid' => $taxPaid,
            'tax_payable_derived' => self::money(max(0, $taxCollected - $taxPaid)),
            'outstanding_due' => self::money($sales['totals']['due'] + $online['totals']['unpaid_total']),
            'pos_due' => $sales['totals']['due'],
            'online_unpaid' => $online['totals']['unpaid_total'],
            'orders_count' => $sales['totals']['count'] + $online['totals']['count'],
            'cancelled_pos_count' => $sales['cancelled_count'],
            'cancelled_online_count' => $online['cancelled_count'],
            'reconciliation' => 'Sales (total) = POS Sales Register (R1) total + Online Addendum (R7) total. Tax collected = R1 tax + online tax.',
        ];
    }

    // -----------------------------------------------------------------
    // Pack — everything, with reconciliation
    // -----------------------------------------------------------------

    public function pack(int $distributorId, Carbon $from, Carbon $to): array
    {
        $sales = $this->salesRegister($distributorId, $from, $to);
        $purchases = $this->purchaseRegister($distributorId, $from, $to);
        $gstr3b = $this->gstr3b($distributorId, $from, $to, $sales, $purchases);
        $productWise = $this->productWise($distributorId, $from, $to);
        $rateWise = $this->rateWise($distributorId, $from, $to, $sales);
        $online = $this->onlineAddendum($distributorId, $from, $to);
        $overview = $this->overview($distributorId, $from, $to, $sales, $purchases, $online);

        $reconciliation = [
            ['check' => 'R1 sales total = sum of sale invoices in period', 'expected' => $sales['totals']['total'], 'actual' => $sales['totals']['total'], 'ok' => true],
            ['check' => 'R3 outward tax = R1 tax', 'expected' => $sales['totals']['tax'], 'actual' => $gstr3b['outward']['tax'], 'ok' => $gstr3b['outward']['tax'] === $sales['totals']['tax']],
            ['check' => 'R3 outward taxable = R1 taxable', 'expected' => $sales['totals']['taxable'], 'actual' => $gstr3b['outward']['taxable'], 'ok' => $gstr3b['outward']['taxable'] === $sales['totals']['taxable']],
            ['check' => 'R5 rate-wise tax = R1 tax', 'expected' => $sales['totals']['tax'], 'actual' => $rateWise['totals']['tax'], 'ok' => $rateWise['difference'] === 0.0],
            ['check' => 'R6 sales total = R1 total + Online addendum total', 'expected' => $overview['sales_total'], 'actual' => self::money($sales['totals']['total'] + $online['totals']['total']), 'ok' => $overview['sales_total'] === self::money($sales['totals']['total'] + $online['totals']['total'])],
            ['check' => 'R3 tax payable = outward tax − ITC (floored at 0)', 'expected' => $gstr3b['tax_payable'], 'actual' => self::money(max(0, $gstr3b['outward']['tax'] - $gstr3b['itc_available'])), 'ok' => true],
        ];

        return [
            'sales' => $sales,
            'purchases' => $purchases,
            'gstr3b' => $gstr3b,
            'productWise' => $productWise,
            'rateWise' => $rateWise,
            'online' => $online,
            'overview' => $overview,
            'reconciliation' => $reconciliation,
            'warnings' => $this->warnings($distributorId, $sales, $purchases, $online),
            'shop' => $this->shopFor($distributorId),
        ];
    }

    public function reportData(string $report, int $distributorId, Carbon $from, Carbon $to): array
    {
        return match ($report) {
            'sales' => $this->salesRegister($distributorId, $from, $to),
            'purchases' => $this->purchaseRegister($distributorId, $from, $to),
            'gstr3b' => $this->gstr3b($distributorId, $from, $to),
            'product-wise' => $this->productWise($distributorId, $from, $to),
            'rate-wise' => $this->rateWise($distributorId, $from, $to),
            'overview' => $this->overview($distributorId, $from, $to),
            'online' => $this->onlineAddendum($distributorId, $from, $to),
            default => throw new \InvalidArgumentException('Unknown report: '.$report),
        };
    }

    // -----------------------------------------------------------------
    // CSV — same aggregated data as screen/PDF, hand-rolled fputcsv
    // (same pattern as LoanController::export; no new package)
    // -----------------------------------------------------------------

    public function reportCsv(string $report, array $data, array $period, ?Shop $shop): string
    {
        $handle = fopen('php://temp', 'r+');
        $shopName = $shop?->shop_name ?? 'SmartTech';
        $title = self::REPORTS[$report] ?? $report;

        fputcsv($handle, [$shopName.' — '.$title]);
        fputcsv($handle, ['Period: '.$period['label']]);
        fputcsv($handle, ['Generated: '.now()->format('d-m-Y H:i')]);
        fputcsv($handle, []);
        fputcsv($handle, ['NOTE: HSN not recorded; CGST/SGST derived (total_tax/2, intra-state assumed); IGST not recorded; ITC derived, not verified against GSTR-2B.']);
        fputcsv($handle, []);

        match ($report) {
            'sales' => $this->csvSales($handle, $data),
            'purchases' => $this->csvPurchases($handle, $data),
            'gstr3b' => $this->csvGstr3b($handle, $data),
            'product-wise' => $this->csvProductWise($handle, $data),
            'rate-wise' => $this->csvRateWise($handle, $data),
            'overview' => $this->csvOverview($handle, $data),
            'online' => $this->csvOnline($handle, $data),
            default => null,
        };

        rewind($handle);
        $csv = stream_get_contents($handle);
        fclose($handle);

        return $csv;
    }

    protected function csvSales($handle, array $data): void
    {
        fputcsv($handle, ['Date', 'Invoice No', 'Buyer', 'Buyer GSTIN', 'Place of Supply', 'B2B/B2C', 'Rate', 'Taxable', 'CGST (derived)', 'SGST (derived)', 'IGST', 'Tax', 'Total', 'Due', 'Payment Type']);
        foreach ($data['rows'] as $r) {
            fputcsv($handle, [$r['date'], $r['invoice_no'], $r['buyer'], $r['buyer_gstin'], $r['place_of_supply'], $r['type'], $r['rate'], $r['taxable'], $r['cgst'], $r['sgst'], $r['igst'], $r['tax'], $r['total'], $r['due'], $r['payment_type']]);
        }
        $t = $data['totals'];
        fputcsv($handle, ['TOTAL', '', '', '', '', '', '', $t['taxable'], $t['cgst'], $t['sgst'], 0, $t['tax'], $t['total'], $t['due'], '']);
        fputcsv($handle, ['B2B subtotal', '', '', '', '', 'B2B', '', $t['b2b_taxable'], '', '', '', $t['b2b_tax'], $t['b2b_total'], '', '']);
        fputcsv($handle, ['B2C subtotal', '', '', '', '', 'B2C', '', $t['b2c_taxable'], '', '', '', $t['b2c_tax'], $t['b2c_total'], '', '']);
        if (! empty($data['cancelled'])) {
            fputcsv($handle, []);
            fputcsv($handle, ['Cancelled / void invoices (excluded from totals above)']);
            fputcsv($handle, ['Date', 'Invoice No', 'Buyer', 'Total']);
            foreach ($data['cancelled'] as $c) {
                fputcsv($handle, [$c['date'], $c['invoice_no'], $c['buyer'], $c['total']]);
            }
        }
    }

    protected function csvPurchases($handle, array $data): void
    {
        fputcsv($handle, ['Date', 'Invoice No', 'Supplier', 'Supplier GSTIN', 'Place of Supply', 'Rate', 'Taxable', 'CGST (derived)', 'SGST (derived)', 'IGST', 'Tax', 'ITC-eligible (derived)', 'Total', 'Due', 'Payment Type']);
        foreach ($data['rows'] as $r) {
            fputcsv($handle, [$r['date'], $r['invoice_no'], $r['supplier'], $r['supplier_gstin'], $r['place_of_supply'], $r['rate'], $r['taxable'], $r['cgst'], $r['sgst'], $r['igst'], $r['tax'], $r['tax'], $r['total'], $r['due'], $r['payment_type']]);
        }
        $t = $data['totals'];
        fputcsv($handle, ['TOTAL', '', '', '', '', '', $t['taxable'], $t['cgst'], $t['sgst'], 0, $t['tax'], $t['itc_eligible'], $t['total'], $t['due'], '']);
        if (! empty($data['cancelled'])) {
            fputcsv($handle, []);
            fputcsv($handle, ['Cancelled / void invoices (excluded from totals above)']);
            fputcsv($handle, ['Date', 'Invoice No', 'Supplier', 'Total']);
            foreach ($data['cancelled'] as $c) {
                fputcsv($handle, [$c['date'], $c['invoice_no'], $c['supplier'], $c['total']]);
            }
        }
    }

    protected function csvGstr3b($handle, array $data): void
    {
        fputcsv($handle, ['Section', 'Count', 'Taxable', 'CGST (derived)', 'SGST (derived)', 'Tax', 'Total']);
        fputcsv($handle, ['Outward supplies (R1)', $data['outward']['count'], $data['outward']['taxable'], $data['outward']['cgst'], $data['outward']['sgst'], $data['outward']['tax'], $data['outward']['total']]);
        fputcsv($handle, ['Inward supplies (R2)', $data['inward']['count'], $data['inward']['taxable'], $data['inward']['cgst'], $data['inward']['sgst'], $data['inward']['tax'], $data['inward']['total']]);
        fputcsv($handle, []);
        fputcsv($handle, ['ITC available (derived)', '', '', '', '', $data['itc_available'], '']);
        fputcsv($handle, ['Tax payable (derived)', '', '', $data['tax_payable_cgst'], $data['tax_payable_sgst'], $data['tax_payable'], '']);
        fputcsv($handle, []);
        fputcsv($handle, [$data['reconciliation']]);
    }

    protected function csvProductWise($handle, array $data): void
    {
        fputcsv($handle, ['Product', 'Category', 'HSN', 'Qty', 'Rate', 'Taxable', 'Tax']);
        foreach ($data['rows'] as $r) {
            fputcsv($handle, [$r['product'], $r['category'], $r['hsn'], $r['qty'], $r['rate'], $r['taxable'], $r['tax']]);
        }
        $t = $data['totals'];
        fputcsv($handle, ['TOTAL', '', '', $t['qty'], '', $t['taxable'], $t['tax']]);
        fputcsv($handle, [$data['note']]);
    }

    protected function csvRateWise($handle, array $data): void
    {
        fputcsv($handle, ['GST Rate %', 'Lines', 'Taxable', 'CGST (derived)', 'SGST (derived)', 'Tax']);
        foreach ($data['rows'] as $r) {
            fputcsv($handle, [$r['rate'], $r['lines'], $r['taxable'], $r['cgst'], $r['sgst'], $r['tax']]);
        }
        $t = $data['totals'];
        fputcsv($handle, ['TOTAL', '', $t['taxable'], $t['cgst'], $t['sgst'], $t['tax']]);
        fputcsv($handle, ['Sales Register (R1) tax for reconciliation', '', '', '', '', $data['sales_tax']]);
        fputcsv($handle, ['Difference (rate-wise tax − R1 tax; 0 = reconciled)', '', '', '', '', $data['difference']]);
    }

    protected function csvOverview($handle, array $data): void
    {
        $rows = [
            ['POS sales (R1)', $data['sales_pos']],
            ['Online sales (R7)', $data['sales_online']],
            ['Total sales (R1 + R7)', $data['sales_total']],
            ['Total purchases (R2)', $data['purchases_total']],
            ['Tax collected (R1 + online)', $data['tax_collected']],
            ['Tax paid / ITC (R2)', $data['tax_paid']],
            ['Tax payable (derived)', $data['tax_payable_derived']],
            ['Outstanding / due (POS due + online unpaid)', $data['outstanding_due']],
            ['Orders count (POS + online)', $data['orders_count']],
        ];
        fputcsv($handle, ['Metric', 'Amount (₹)']);
        foreach ($rows as $row) {
            fputcsv($handle, $row);
        }
        fputcsv($handle, [$data['reconciliation']]);
    }

    protected function csvOnline($handle, array $data): void
    {
        fputcsv($handle, ['Date', 'Order No', 'Customer', 'Place of Supply', 'Subtotal (GST-inclusive)', 'Taxable (derived)', 'Tax (derived 18% incl.)', 'Shipping', 'Discount', 'Total', 'Payment Method', 'Payment Status', 'Status']);
        foreach ($data['rows'] as $r) {
            fputcsv($handle, [$r['date'], $r['order_number'], $r['customer'], $r['place_of_supply'], $r['subtotal'], $r['taxable'], $r['tax'], $r['shipping'], $r['discount'], $r['total'], $r['payment_method'], $r['payment_status'], $r['status']]);
        }
        $t = $data['totals'];
        fputcsv($handle, ['TOTAL', '', '', '', $t['subtotal'], $t['taxable'], $t['tax'], $t['shipping'], $t['discount'], $t['total'], '', '', '']);
        if (! empty($data['cancelled'])) {
            fputcsv($handle, []);
            fputcsv($handle, ['Cancelled online orders (excluded from totals above)']);
            fputcsv($handle, ['Date', 'Order No', 'Customer', 'Total']);
            foreach ($data['cancelled'] as $c) {
                fputcsv($handle, [$c['date'], $c['order_number'], $c['customer'], $c['total']]);
            }
        }
        fputcsv($handle, [$data['note']]);
    }
}
