@extends('admin_panel.layout.app')

@section('content')
<style>
    .zone-summary-wrap {
        padding: 20px 24px;
        background: #f8fafc;
        min-height: calc(100vh - 120px);
    }
    .zone-store-card {
        background: #ffffff;
        border: 1.5px solid #e2e8f0;
        border-radius: 10px;
        padding: 12px 16px;
        transition: all .15s ease;
        text-decoration: none !important;
        display: block;
        color: inherit;
    }
    .zone-store-card:hover {
        border-color: #6366f1;
        transform: translateY(-2px);
        box-shadow: 0 4px 12px rgba(79, 70, 229, 0.08);
    }
    .zone-store-card.active-store {
        border-color: #4f46e5;
        background: linear-gradient(135deg, #eef2ff 0%, #ffffff 100%);
        box-shadow: 0 4px 12px rgba(79, 70, 229, 0.12);
    }
    .zs-panel {
        background: #ffffff;
        border: 1px solid #e2e8f0;
        border-radius: 12px;
        box-shadow: 0 1px 3px rgba(0,0,0,0.03);
    }
    .zs-table thead th {
        background-color: #0f172a !important;
        color: #f8fafc !important;
        font-size: .72rem;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 0.5px;
        padding: 10px 12px;
        white-space: nowrap;
        border-color: #1e293b !important;
    }
    .zs-table tbody td {
        padding: 9px 12px;
        font-size: .82rem;
        vertical-align: middle;
        border-color: #e2e8f0;
    }
    .zs-table tfoot th, .zs-table tfoot td {
        background-color: #f1f5f9 !important;
        font-weight: 800;
        font-size: .84rem;
        padding: 10px 12px;
        border-top: 2px solid #cbd5e1 !important;
    }
</style>

<div class="zone-summary-wrap">
    {{-- HEADER --}}
    <div class="d-flex align-items-center justify-content-between flex-wrap gap-3 mb-3">
        <div>
            <div class="d-flex align-items-center flex-wrap gap-2">
                <h4 class="fw-bold text-dark mb-0 d-flex align-items-center">
                    <i class="fas fa-chart-bar text-primary me-2"></i>Zone Monthly Stock Statement & Closing
                </h4>
                <span class="badge bg-primary-subtle text-primary border border-primary-subtle px-2.5 py-1 fw-semibold" style="font-size: 11.5px; border-radius: 6px;">
                    <i class="fas fa-warehouse me-1"></i>{{ $selectedWarehouse ? $selectedWarehouse->display_name : 'Warehouse #' . $selectedWarehouseId }}
                </span>
                <span class="badge bg-light text-dark border px-2.5 py-1 font-monospace" style="font-size: 11.5px; border-radius: 6px;">
                    {{ \Carbon\Carbon::createFromFormat('Y-m', $month)->format('F Y') }}
                </span>
            </div>
            <p class="text-muted small mb-0 mt-1">
                Per-district stock movement ledger: Opening Stock + Purchase + Transfers In - Sales - Transfers Out +/- Returns = Monthly Remaining Closing
            </p>
        </div>

        <div class="d-flex align-items-center gap-2 flex-wrap">
            <a href="{{ route('warehouse_stocks.index', ['warehouse_id' => $selectedWarehouseId]) }}" class="btn btn-outline-success btn-sm px-3 py-2 fw-semibold" style="border-radius: 8px;">
                <i class="fas fa-layer-group me-1"></i> Zone Opening Stock
            </a>
            <a href="{{ route('stock-closing.index', ['warehouse_id' => $selectedWarehouseId]) }}" class="btn btn-outline-secondary btn-sm px-3 py-2 fw-semibold" style="border-radius: 8px;">
                <i class="fas fa-history me-1"></i> Audit History
            </a>
            @if ($existingAudit)
                <a href="{{ route('stock-closing.show', $existingAudit->id) }}" class="btn btn-warning btn-sm px-3 py-2 fw-bold text-dark" style="border-radius: 8px;">
                    <i class="fas fa-clipboard-check me-1"></i> View Saved Audit ({{ $existingAudit->closing_code }})
                </a>
            @else
                <a href="{{ route('stock-closing.create', ['warehouse_id' => $selectedWarehouseId, 'month' => $month]) }}" class="btn btn-primary btn-sm px-3 py-2 fw-semibold" style="border-radius: 8px; background: #4f46e5; border-color: #4f46e5;">
                    <i class="fas fa-plus me-1"></i> Conduct Physical Closing
                </a>
            @endif
        </div>
    </div>

    {{-- QUICK ZONE / WAREHOUSE SWITCHER CARDS --}}
    <div class="row g-2 mb-3">
        @foreach($warehouses as $wh)
            @php
                $whLivePcs = (float) ($allWarehouseStocks[$wh->id] ?? 0);
            @endphp
            <div class="col-xl-2 col-md-4 col-sm-6">
                <a href="{{ route('stock-closing.zone-summary', ['warehouse_id' => $wh->id, 'month' => $month, 'show_zero' => $showZero ? 1 : null, 'search' => $search ?: null]) }}"
                   class="zone-store-card {{ (int) $selectedWarehouseId === (int) $wh->id ? 'active-store' : '' }}">
                    <div class="d-flex justify-content-between align-items-start">
                        <div class="fw-bold text-dark text-truncate" style="font-size: .84rem;">{{ $wh->warehouse_name }}</div>
                        @if((int) $selectedWarehouseId === (int) $wh->id)
                            <i class="fas fa-check-circle text-primary"></i>
                        @endif
                    </div>
                    <div class="small text-muted mb-1">
                        {{ $wh->zone ? 'Zone: ' . $wh->zone->zone : 'General / Main' }}
                    </div>
                    <div class="fw-bold font-monospace {{ $whLivePcs > 0 ? 'text-success' : ($whLivePcs < 0 ? 'text-danger' : 'text-secondary') }}" style="font-size: .9rem;">
                        {{ number_format($whLivePcs, 0) }} Pcs
                    </div>
                </a>
            </div>
        @endforeach
    </div>

    {{-- FILTER BAR --}}
    <div class="zs-panel p-3 mb-3">
        <form method="GET" action="{{ route('stock-closing.zone-summary') }}">
            <div class="row g-2 align-items-end">
                <div class="col-md-3">
                    <label class="form-label mb-1 fw-semibold text-secondary small">Zone / Warehouse</label>
                    <select name="warehouse_id" class="form-select form-select-sm fw-semibold" style="height: 34px;" onchange="this.form.submit()">
                        @foreach($warehouses as $wh)
                            <option value="{{ $wh->id }}" {{ (int) $selectedWarehouseId === (int) $wh->id ? 'selected' : '' }}>
                                {{ $wh->display_name }}
                            </option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label mb-1 fw-semibold text-secondary small">Month</label>
                    <input type="month" name="month" class="form-control form-control-sm fw-semibold" value="{{ $month }}" style="height: 34px;" onchange="this.form.submit()">
                </div>
                <div class="col-md-3">
                    <label class="form-label mb-1 fw-semibold text-secondary small">Search Product</label>
                    <input type="text" name="search" class="form-control form-control-sm" value="{{ $search }}" placeholder="Product name or SKU..." style="height: 34px;">
                </div>
                <div class="col-md-2">
                    <div class="form-check mb-2">
                        <input class="form-check-input" type="checkbox" name="show_zero" value="1" id="showZeroChk" {{ $showZero ? 'checked' : '' }} onchange="this.form.submit()">
                        <label class="form-check-label small fw-semibold text-secondary" for="showZeroChk">Show Zero Items</label>
                    </div>
                </div>
                <div class="col-md-2 d-flex gap-2">
                    <button type="submit" class="btn btn-primary btn-sm flex-fill fw-semibold" style="height: 34px; background:#4f46e5; border-color:#4f46e5;">
                        <i class="fas fa-filter me-1"></i> Filter
                    </button>
                    <a href="{{ route('stock-closing.zone-summary') }}" class="btn btn-light border btn-sm px-3" style="height: 34px;">
                        <i class="fas fa-undo"></i>
                    </a>
                </div>
            </div>
        </form>
    </div>

    {{-- SUMMARY TABLE --}}
    <div class="zs-panel overflow-hidden">
        <div class="table-responsive">
            <table class="table table-bordered table-hover zs-table mb-0">
                <thead>
                    <tr>
                        <th>#</th>
                        <th>PRODUCT</th>
                        <th class="text-end">OPENING</th>
                        <th class="text-end">PURCHASE (+)</th>
                        <th class="text-end">TRANSFER IN (+)</th>
                        <th class="text-end">SALE (-)</th>
                        <th class="text-end">SALE RET (+)</th>
                        <th class="text-end">TRANSFER OUT (-)</th>
                        <th class="text-end">PURCH RET (-)</th>
                        <th class="text-end">ADJ (+/-)</th>
                        <th class="text-end">MONTHLY CLOSING (REM)</th>
                        <th class="text-end">LIVE NOW</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($summaryRows as $idx => $r)
                        @php
                            $ppb = $r['ppb'] > 0 ? $r['ppb'] : 1;
                            $rem = (float) $r['closing'];
                            $remBoxes = $ppb > 1 ? floor(abs($rem) / $ppb) : 0;
                            $remLoose = $ppb > 1 ? round(abs($rem) - ($remBoxes * $ppb)) : 0;
                        @endphp
                        <tr>
                            <td class="text-muted">{{ $idx + 1 }}</td>
                            <td>
                                <div class="fw-bold text-dark">{{ $r['item_name'] }}</div>
                                <small class="text-muted">{{ $r['item_code'] ?? '-' }} &bull; {{ $r['category'] }}</small>
                            </td>
                            <td class="text-end font-monospace fw-semibold">{{ number_format($r['opening'], 2) }}</td>
                            <td class="text-end font-monospace text-success fw-semibold">{{ $r['purchased'] != 0 ? '+' . number_format($r['purchased'], 2) : '-' }}</td>
                            <td class="text-end font-monospace text-info fw-semibold">{{ $r['transfer_in'] != 0 ? '+' . number_format($r['transfer_in'], 2) : '-' }}</td>
                            <td class="text-end font-monospace text-danger fw-semibold">{{ $r['sold'] != 0 ? '-' . number_format($r['sold'], 2) : '-' }}</td>
                            <td class="text-end font-monospace text-primary">{{ $r['sale_return'] != 0 ? '+' . number_format($r['sale_return'], 2) : '-' }}</td>
                            <td class="text-end font-monospace text-warning">{{ $r['transfer_out'] != 0 ? '-' . number_format($r['transfer_out'], 2) : '-' }}</td>
                            <td class="text-end font-monospace text-danger">{{ $r['purch_return'] != 0 ? '-' . number_format($r['purch_return'], 2) : '-' }}</td>
                            <td class="text-end font-monospace">{{ $r['adjustments'] != 0 ? number_format($r['adjustments'], 2) : '-' }}</td>
                            <td class="text-end font-monospace fw-bold {{ $rem > 0 ? 'text-primary' : ($rem < 0 ? 'text-danger' : 'text-secondary') }}">
                                <div>{{ number_format($rem, 2) }}</div>
                                @if($ppb > 1 && $rem != 0)
                                    <small class="text-muted fw-normal">{{ $rem < 0 ? '-' : '' }}{{ $remBoxes }} Ctn{{ $remLoose > 0 ? ' ' . $remLoose . ' Pcs' : '' }}</small>
                                @endif
                            </td>
                            <td class="text-end font-monospace text-muted">{{ number_format($r['live_stock'], 2) }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="12" class="text-center py-5 text-muted">
                                <i class="fas fa-boxes fa-2x mb-2 opacity-50 d-block"></i>
                                Is month aur warehouse mein koi stock movement ya opening balance mojood nahi.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
                @if(count($summaryRows) > 0)
                    <tfoot>
                        <tr>
                            <th colspan="2" class="text-end">TOTAL ({{ count($summaryRows) }} Products):</th>
                            <th class="text-end font-monospace">{{ number_format($totals['opening'], 2) }}</th>
                            <th class="text-end font-monospace text-success">+{{ number_format($totals['purchased'], 2) }}</th>
                            <th class="text-end font-monospace text-info">+{{ number_format($totals['transfer_in'], 2) }}</th>
                            <th class="text-end font-monospace text-danger">-{{ number_format($totals['sold'], 2) }}</th>
                            <th class="text-end font-monospace text-primary">+{{ number_format($totals['sale_return'], 2) }}</th>
                            <th class="text-end font-monospace text-warning">-{{ number_format($totals['transfer_out'], 2) }}</th>
                            <th class="text-end font-monospace text-danger">-{{ number_format($totals['purch_return'], 2) }}</th>
                            <th class="text-end font-monospace">{{ number_format($totals['adjustments'], 2) }}</th>
                            <th class="text-end font-monospace text-primary">{{ number_format($totals['closing'], 2) }}</th>
                            <th></th>
                        </tr>
                    </tfoot>
                @endif
            </table>
        </div>
    </div>
</div>
@endsection
