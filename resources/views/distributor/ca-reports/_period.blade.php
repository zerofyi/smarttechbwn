{{-- Period picker shared by the CA Reports hub and every report page.
     Submits as GET to the current page. Default period: current month. --}}
<form method="GET" class="card mb-4">
    <div class="card-body">
        <div class="row g-3 align-items-end">
            <div class="col-md-3">
                <label class="form-label fw-bold" for="preset">Period</label>
                <select name="preset" id="preset" class="form-select" onchange="document.querySelectorAll('.ca-period-field').forEach(function(el){el.style.display='none'});document.querySelectorAll('[data-ca-field='+this.value+']').forEach(function(el){el.style.display='block'})">
                    <option value="month" {{ $period['preset'] === 'month' ? 'selected' : '' }}>Month</option>
                    <option value="quarter" {{ $period['preset'] === 'quarter' ? 'selected' : '' }}>Quarter</option>
                    <option value="fy" {{ $period['preset'] === 'fy' ? 'selected' : '' }}>Financial Year (Apr–Mar)</option>
                    <option value="custom" {{ $period['preset'] === 'custom' ? 'selected' : '' }}>Custom date range</option>
                </select>
            </div>
            <div class="col-md-3 ca-period-field" data-ca-field="month" style="{{ $period['preset'] === 'month' ? '' : 'display:none' }}">
                <label class="form-label" for="month">Month</label>
                <input type="month" name="month" id="month" class="form-control" value="{{ $period['input']['month'] ?? now()->format('Y-m') }}">
            </div>
            <div class="col-md-3 ca-period-field" data-ca-field="quarter" style="{{ $period['preset'] === 'quarter' ? '' : 'display:none' }}">
                <label class="form-label" for="quarter">Quarter (e.g. 2026-Q2)</label>
                <input type="text" name="quarter" id="quarter" class="form-control" value="{{ $period['input']['quarter'] ?? now()->format('Y').'-Q'.ceil(now()->month/3) }}" placeholder="YYYY-Q1..Q4">
            </div>
            <div class="col-md-3 ca-period-field" data-ca-field="fy" style="{{ $period['preset'] === 'fy' ? '' : 'display:none' }}">
                <label class="form-label" for="fy">FY starting year (e.g. 2026 = Apr 2026–Mar 2027)</label>
                <input type="text" name="fy" id="fy" class="form-control" value="{{ $period['input']['fy'] ?? (now()->month >= 4 ? now()->year : now()->year - 1) }}" placeholder="YYYY">
            </div>
            <div class="col-md-3 ca-period-field" data-ca-field="custom" style="{{ $period['preset'] === 'custom' ? '' : 'display:none' }}">
                <label class="form-label" for="from">From</label>
                <input type="date" name="from" id="from" class="form-control" value="{{ $period['input']['from'] ?? $period['from']->toDateString() }}">
            </div>
            <div class="col-md-3 ca-period-field" data-ca-field="custom" style="{{ $period['preset'] === 'custom' ? '' : 'display:none' }}">
                <label class="form-label" for="to">To</label>
                <input type="date" name="to" id="to" class="form-control" value="{{ $period['input']['to'] ?? $period['to']->toDateString() }}">
            </div>
            <div class="col-md-2">
                <button type="submit" class="btn btn-primary w-100">Show reports</button>
            </div>
        </div>
        <p class="text-muted small mb-0 mt-2">Showing: <strong>{{ $period['label'] }}</strong>
            ({{ $period['from']->format('d M Y') }} – {{ $period['to']->format('d M Y') }}, inclusive).
            {{ !empty($shop) ? 'Shop: '.$shop->shop_name.' · GSTIN: '.(!empty($shop->shop_gstin) ? $shop->shop_gstin : 'not recorded') : '' }}
        </p>
    </div>
</form>
