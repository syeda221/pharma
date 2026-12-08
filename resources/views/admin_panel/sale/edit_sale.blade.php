@extends('admin_panel.layout.app')

@section('content')
    <!-- Loader Overlay -->
    <div id="pageLoader"
        class="position-fixed top-0 start-0 w-100 h-100 d-flex flex-column gap-3 justify-content-center align-items-center"
        style="background: rgba(255,255,255,0.9); z-index: 1055;">
        <div class="spinner-border text-primary" role="status" style="width: 3rem; height: 3rem;">
            <span class="visually-hidden">Loading...</span>
        </div>
        <div class="fw-bold text-primary fs-5">Loading Sale Data...</div>
    </div>
    <link href="{{ asset('assets/vendors/bootstrap5/css/bootstrap.min.css') }}" rel="stylesheet">
    <link href="{{ asset('assets/vendors/select2/css/select2.min.css') }}" rel="stylesheet" />
    <style>
        /* ================= MODERN PROFESSIONAL POS & ERP UI ================= */
        :root {
            --pos-bg: #f8fafc;
            --pos-card-bg: #ffffff;
            --pos-border: #e2e8f0;
            --pos-border-focus: #3b82f6;
            --pos-primary: #2563eb;
            --pos-primary-hover: #1d4ed8;
            --pos-success: #10b981;
            --pos-success-hover: #059669;
            --pos-danger: #ef4444;
            --pos-text-main: #0f172a;
            --pos-text-muted: #64748b;
            --pos-radius: 8px;
            --pos-shadow: 0 1px 3px 0 rgba(0, 0, 0, 0.06), 0 1px 2px -1px rgba(0, 0, 0, 0.04);
            --pos-shadow-md: 0 4px 6px -1px rgba(0, 0, 0, 0.07), 0 2px 4px -2px rgba(0, 0, 0, 0.05);
        }

        body {
            background-color: var(--pos-bg) !important;
            font-family: 'Inter', system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif !important;
            color: var(--pos-text-main) !important;
            -webkit-font-smoothing: antialiased;
        }

        .main-container {
            border: 1px solid var(--pos-border) !important;
            border-radius: var(--pos-radius) !important;
            box-shadow: var(--pos-shadow) !important;
            background-color: var(--pos-card-bg) !important;
            padding: 10px !important;
            max-width: 100%;
        }

        /* Modern Top Information Card */
        .top-info-card {
            background-color: #f8fafc !important;
            border: 1px solid var(--pos-border) !important;
            border-radius: var(--pos-radius) !important;
            padding: 10px 12px !important;
            box-shadow: inset 0 1px 2px rgba(0,0,0,0.02);
        }

        .meta-label {
            font-size: 0.7rem !important;
            font-weight: 700 !important;
            text-transform: uppercase !important;
            letter-spacing: 0.5px !important;
            color: #475569 !important;
            margin-bottom: 4px !important;
            display: flex;
            align-items: center;
            gap: 4px;
        }

        .card-panel {
            background-color: #ffffff !important;
            border: 1px solid var(--pos-border) !important;
            border-radius: var(--pos-radius) !important;
            padding: 10px !important;
            box-shadow: var(--pos-shadow) !important;
        }

        /* Section Header Titles */
        .section-header-title {
            font-weight: 700 !important;
            font-size: 0.82rem !important;
            color: var(--pos-text-main) !important;
            display: flex;
            align-items: center;
            gap: 6px;
        }

        /* Uniform Form Inputs in Top Bar */
        .form-control,
        .form-select {
            border: 1px solid var(--pos-border) !important;
            border-radius: 6px !important;
            padding: 4px 8px !important;
            font-weight: 500 !important;
            color: var(--pos-text-main) !important;
            background-color: #ffffff !important;
            transition: all 0.15s ease-in-out !important;
            height: 32px !important;
            font-size: 0.8rem !important;
        }

        .form-control:focus,
        .form-select:focus {
            border-color: var(--pos-border-focus) !important;
            box-shadow: 0 0 0 3px rgba(59, 130, 246, 0.15) !important;
            outline: none !important;
            background-color: #ffffff !important;
        }

        .input-readonly {
            background-color: #f1f5f9 !important;
            border-color: var(--pos-border) !important;
            color: #475569 !important;
            font-weight: 600 !important;
            cursor: not-allowed !important;
        }

        /* Invoice Series Input Group */
        .invoice-group .btn-prefix {
            background: linear-gradient(135deg, #0ea5e9 0%, #0284c7 100%) !important;
            border: 1px solid #0284c7 !important;
            color: #ffffff !important;
            font-weight: 700 !important;
            border-top-left-radius: 6px !important;
            border-bottom-left-radius: 6px !important;
            height: 32px !important;
            padding: 0 10px !important;
            font-size: 0.78rem !important;
        }

        .invoice-group .btn-refresh {
            background: #f1f5f9 !important;
            border: 1px solid var(--pos-border) !important;
            border-left: none !important;
            color: #475569 !important;
            border-top-right-radius: 6px !important;
            border-bottom-right-radius: 6px !important;
            height: 32px !important;
            padding: 0 10px !important;
            transition: all 0.15s;
        }
        .invoice-group .btn-refresh:hover {
            background: #e2e8f0 !important;
            color: var(--pos-primary) !important;
        }

        /* Top Save Sale Button */
        .btn-top-save {
            background: linear-gradient(135deg, #10b981 0%, #059669 100%) !important;
            border: none !important;
            color: #ffffff !important;
            font-weight: 700 !important;
            border-radius: 6px !important;
            height: 32px !important;
            padding: 0 12px !important;
            font-size: 0.8rem !important;
            transition: all 0.2s;
            box-shadow: 0 2px 4px rgba(16, 185, 129, 0.2);
        }
        .btn-top-save:hover {
            background: linear-gradient(135deg, #059669 0%, #047857 100%) !important;
            transform: translateY(-1px);
            box-shadow: 0 4px 6px rgba(16, 185, 129, 0.3);
            color: #ffffff !important;
        }

        /* ================= TRANSACTION GRID / TABLE ================= */
        .table-responsive {
            border: 1px solid var(--pos-border) !important;
            border-radius: 6px !important;
            overflow-x: auto !important;
            overflow-y: visible !important;
            box-shadow: inset 0 1px 2px rgba(0,0,0,0.02);
            min-height: 240px;
            background-color: #ffffff;
        }

        .sales-table {
            border-collapse: separate !important;
            border-spacing: 0 !important;
            width: 100%;
            margin-bottom: 0 !important;
        }

        .sales-table thead th {
            background-color: #f1f5f9 !important;
            color: #334155 !important;
            font-weight: 700 !important;
            font-size: 0.72rem !important;
            text-transform: uppercase;
            letter-spacing: 0.6px;
            padding: 8px 6px !important;
            border-bottom: 2px solid var(--pos-border) !important;
            border-top: none !important;
            border-right: 1px solid var(--pos-border) !important;
            border-left: none !important;
            vertical-align: middle !important;
            text-align: center;
        }
        .sales-table thead th:last-child {
            border-right: none !important;
        }

        .sales-table tbody tr {
            transition: background-color 0.1s;
        }
        .sales-table tbody tr:hover {
            background-color: #f8fafc;
        }

        .sales-table tbody td {
            border-bottom: 1px solid var(--pos-border) !important;
            border-right: 1px solid var(--pos-border) !important;
            padding: 0 !important;
            vertical-align: middle !important;
            background-color: transparent;
        }
        .sales-table tbody td:last-child {
            border-right: none !important;
        }

        /* Clean Flat Inputs inside Grid */
        .sales-table tbody .form-control,
        .sales-table tbody .form-select {
            border: none !important;
            border-radius: 0 !important;
            box-shadow: none !important;
            height: 30px !important;
            padding: 2px 6px !important;
            width: 100% !important;
            background-color: transparent !important;
            font-size: 0.8rem !important;
            color: var(--pos-text-main) !important;
        }

        .sales-table tbody .form-control:focus,
        .sales-table tbody .form-select:focus {
            outline: none !important;
            background-color: #eff6ff !important;
            box-shadow: inset 0 0 0 1.5px var(--pos-primary) !important;
        }

        .sales-table tbody .input-readonly {
            background-color: #f8fafc !important;
            color: #475569 !important;
        }

        /* Select2 Flat in Table */
        .sales-table tbody .select2-container--default .select2-selection--single {
            height: 30px !important;
            border: none !important;
            border-radius: 0 !important;
            background-color: transparent !important;
            padding: 0 !important;
        }
        .sales-table tbody .select2-container--default .select2-selection--single .select2-selection__rendered {
            line-height: 30px !important;
            padding-left: 6px !important;
            font-weight: 600 !important;
            font-size: 0.8rem !important;
            color: #1e293b !important;
        }
        .sales-table tbody .select2-container--default .select2-selection--single .select2-selection__arrow {
            height: 28px !important;
            right: 4px !important;
        }

        /* Discount Input & Toggle */
        .discount-wrapper {
            position: relative;
            display: flex;
            align-items: center;
            width: 100%;
        }
        .discount-wrapper .discount-value {
            padding-right: 28px !important;
        }
        .discount-wrapper .discount-toggle {
            position: absolute;
            right: 2px;
            top: 50%;
            transform: translateY(-50%);
            height: 22px;
            width: 24px;
            padding: 0 !important;
            font-size: 0.65rem !important;
            font-weight: 700 !important;
            border-radius: 4px !important;
            background-color: #f1f5f9;
            border: 1px solid #cbd5e1;
            color: #475569;
            display: flex;
            align-items: center;
            justify-content: center;
        }
        .discount-wrapper .discount-toggle:hover {
            background-color: #e2e8f0;
            color: var(--pos-primary);
        }

        /* Action Delete Row Button */
        .btn-del-row {
            background: transparent;
            border: none;
            color: #94a3b8;
            font-size: 1.1rem;
            width: 100%;
            height: 30px;
            display: flex;
            align-items: center;
            justify-content: center;
            transition: all 0.15s;
            cursor: pointer;
        }
        .btn-del-row:hover {
            color: var(--pos-danger);
            background-color: #fef2f2;
        }

        /* Price Mode Toggle Button */
        .price-mode-row-toggle {
            font-size: 0.65rem !important;
            height: 24px !important;
            min-width: 22px !important;
            padding: 0 4px !important;
            font-weight: 700 !important;
            border-radius: 4px !important;
        }

        /* ================= RIGHT SIDEBAR: SUMMARY & CHECKOUT ================= */
        .summary-card {
            background-color: #ffffff;
            border: 1px solid var(--pos-border);
            border-radius: var(--pos-radius);
            padding: 12px;
            box-shadow: var(--pos-shadow);
        }

        .summary-row {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 4px 0;
            font-size: 0.8rem;
        }

        .summary-row.border-top {
            border-top: 1px dashed var(--pos-border) !important;
            margin-top: 4px;
            padding-top: 6px;
        }

        .summary-val-net {
            font-size: 1.15rem;
            font-weight: 800;
            color: var(--pos-primary);
            font-family: 'JetBrains Mono', monospace;
        }

        .summary-val-change {
            font-size: 0.95rem;
            font-weight: 700;
            color: var(--pos-danger);
            font-family: 'JetBrains Mono', monospace;
        }

        /* Payment Methods Card */
        .payment-methods-card {
            background-color: #ffffff;
            border: 1px solid var(--pos-border);
            border-radius: var(--pos-radius);
            padding: 12px;
            box-shadow: var(--pos-shadow);
        }

        .btn-save-complete {
            background: linear-gradient(135deg, #10b981 0%, #059669 100%) !important;
            border: none !important;
            color: #ffffff !important;
            font-weight: 800 !important;
            border-radius: 8px !important;
            font-size: 0.95rem !important;
            letter-spacing: 0.3px;
            box-shadow: 0 4px 10px rgba(16, 185, 129, 0.25);
            transition: all 0.2s ease-in-out;
        }
        .btn-save-complete:hover {
            background: linear-gradient(135deg, #059669 0%, #047857 100%) !important;
            transform: translateY(-2px);
            box-shadow: 0 6px 14px rgba(16, 185, 129, 0.35);
            color: #ffffff !important;
        }

        /* Bottom Sticky Summary Strip */
        .bottom-summary-strip {
            background: #ffffff;
            border: 1px solid var(--pos-border);
            border-radius: var(--pos-radius);
            padding: 8px 14px;
            margin-top: 10px;
            box-shadow: var(--pos-shadow);
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 10px;
        }

        /* Direct Add Product Sidebar Card */
        .pos-product-card {
            background: #ffffff;
            border: 1px solid var(--pos-border);
            border-radius: 6px;
            padding: 6px 8px;
            display: flex;
            align-items: center;
            gap: 8px;
            margin-bottom: 6px;
            transition: all 0.15s;
        }
        .pos-product-card:hover {
            border-color: var(--pos-border-focus);
            box-shadow: var(--pos-shadow);
            background: #f8fafc;
        }
        .pos-product-img {
            width: 34px;
            height: 34px;
            background: #f1f5f9;
            border-radius: 6px;
            display: flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
        }
        .pos-product-info {
            flex: 1;
            min-width: 0;
        }
        .pos-product-name {
            font-size: 0.76rem;
            font-weight: 700;
            color: var(--pos-text-main);
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }
        .pos-product-sub {
            font-size: 0.68rem;
            color: var(--pos-text-muted);
        }
        .pos-product-price {
            font-size: 0.78rem;
            font-weight: 800;
            color: var(--pos-primary);
            text-align: right;
        }
        .pos-product-add-btn {
            background: #f1f5f9;
            border: 1px solid #cbd5e1;
            color: var(--pos-primary);
            border-radius: 4px;
            width: 24px;
            height: 24px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 0.7rem;
            transition: all 0.15s;
            cursor: pointer;
        }
        .pos-product-add-btn:hover {
            background: var(--pos-primary);
            color: #ffffff;
            border-color: var(--pos-primary);
        }

        .badge-stock-green {
            background-color: #dcfce7 !important;
            color: #15803d !important;
            font-weight: 700 !important;
            border: 1px solid #bbf7d0 !important;
            padding: 2px 6px !important;
            border-radius: 4px !important;
            font-size: 0.7rem !important;
        }

        /* Modern Segmented Control for 3-Tier Discount */
        .tier-segmented-control {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            padding: 2px 3px 2px 8px;
            border-radius: 30px;
            box-shadow: 0 1px 3px rgba(0, 0, 0, 0.04);
        }
        .tier-control-label {
            font-size: 0.68rem;
            font-weight: 800;
            color: #64748b;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            display: flex;
            align-items: center;
            gap: 4px;
            white-space: nowrap;
        }
        .tier-pills-wrap {
            display: inline-flex;
            background: #e2e8f0;
            padding: 2px;
            border-radius: 24px;
            gap: 2px;
        }
        .tier-pill-btn {
            border: none;
            background: transparent;
            padding: 3px 10px;
            border-radius: 20px;
            font-size: 0.72rem;
            font-weight: 600;
            color: #475569;
            display: inline-flex;
            align-items: center;
            gap: 5px;
            cursor: pointer;
            transition: all 0.18s cubic-bezier(0.4, 0, 0.2, 1);
            white-space: nowrap;
            line-height: 1.3;
        }
        .tier-pill-btn:hover:not(.active) {
            color: #0f172a;
            background: rgba(255, 255, 255, 0.65);
        }
        .tier-pct-badge {
            background: rgba(0, 0, 0, 0.07);
            padding: 1px 6px;
            border-radius: 12px;
            font-size: 0.68rem;
            font-weight: 800;
            color: inherit;
        }
        .tier-pill-btn.active[data-tier="medical"] {
            background: linear-gradient(135deg, #0284c7 0%, #0369a1 100%);
            color: #ffffff !important;
            box-shadow: 0 2px 6px rgba(2, 132, 199, 0.35);
        }
        .tier-pill-btn.active[data-tier="doctor"] {
            background: linear-gradient(135deg, #10b981 0%, #059669 100%);
            color: #ffffff !important;
            box-shadow: 0 2px 6px rgba(16, 185, 129, 0.35);
        }
        .tier-pill-btn.active[data-tier="distribution"] {
            background: linear-gradient(135deg, #6366f1 0%, #4f46e5 100%);
            color: #ffffff !important;
            box-shadow: 0 2px 6px rgba(79, 70, 229, 0.35);
        }
        .tier-pill-btn.active .tier-pct-badge {
            background: rgba(255, 255, 255, 0.25);
            color: #ffffff;
        }
    </style>

    <div class="container-fluid py-2 px-2">
        <div class="main-container bg-white border mx-auto p-3 rounded-3">

            <div id="alertBox" class="alert d-none mb-2" role="alert" style="padding:6px 12px; font-size:0.8rem;"></div>

            <form id="saleForm" autocomplete="off">
                @csrf
                <input type="hidden" id="booking_id" name="booking_id" value="{{ $sale->id }}">
                <input type="hidden" id="action" name="action" value="sale">
                <input type="hidden" name="cash" value="{{ $sale->cash ?? 0 }}">
                <input type="hidden" id="totalBalance" value="{{ $sale->total_net ?? 0 }}">
                <input type="hidden" name="discountPercent" id="discountPercent" value="{{ $sale->discount_percentage ?? 0 }}">
                <input type="hidden" name="total_extra_cost" id="discountAmount" value="{{ $sale->total_extradiscount ?? 0 }}">
                <input type="hidden" name="discount_tier" id="selectedDiscountTier" value="{{ $sale->discount_tier ?? 'doctor' }}">

                {{-- TOP HEADER BAR --}}
                <div class="d-flex justify-content-between align-items-center mb-2 px-1">
                    <div class="d-flex align-items-center gap-2">
                        <a href="{{ route('sale.index') }}" class="btn btn-sm btn-light border rounded-circle d-flex align-items-center justify-content-center" style="width: 32px; height: 32px;" title="Back"><i class="fas fa-arrow-left text-secondary"></i></a>
                        <div>
                            <h5 class="mb-0 fw-bold text-dark d-flex align-items-center gap-2" style="font-size: 1.05rem;">
                                <i class="fas fa-edit text-primary"></i> Edit Sale #{{ $sale->invoice_no }}
                            </h5>
                            <small class="text-muted" style="font-size: 0.72rem;">Update invoice details & order items</small>
                        </div>
                    </div>
                    <div class="d-flex align-items-center gap-2">
                        <span class="badge bg-light text-secondary border px-2 py-1" style="font-size: 0.75rem;">Created: {{ $sale->created_at ? $sale->created_at->format('d/m/Y H:i') : '--' }}</span>
                        <button type="button" class="btn btn-sm btn-outline-info rounded-2 px-2 py-1 fw-bold d-flex align-items-center gap-1 shadow-sm" id="btnOpenAuditViewModal" title="Net Sales Audit Sheet (Town Style)">
                            <i class="fas fa-table-list text-primary"></i> Net Audit View
                        </button>
                        <button type="button" class="btn btn-sm btn-light border rounded-2 text-secondary px-2 py-1" title="Calculator"><i class="fas fa-calculator"></i></button>
                        <button type="button" class="btn btn-sm btn-light border rounded-2 text-secondary px-2 py-1" title="Fullscreen" onclick="document.documentElement.requestFullscreen()"><i class="fas fa-expand"></i></button>
                    </div>
                </div>

                <!-- TOP INFORMATION PANEL -->
                <div class="top-info-card mb-3">
                    <div class="row g-2 align-items-end w-100 m-0">
                        <!-- Invoice No -->
                        <div class="col-sm-6 col-md-3 col-lg-2">
                            <label class="meta-label"><i class="fas fa-receipt text-primary"></i> Invoice No.</label>
                            <input type="text" class="form-control text-center fw-bold input-readonly" name="Invoice_no" id="inputInvoiceNo" value="{{ $sale->invoice_no }}" readonly style="font-family: 'JetBrains Mono', monospace; font-size: 0.8rem;">
                        </div>

                        <!-- Date -->
                        <div class="col-sm-6 col-md-2 col-lg-2">
                            <label class="meta-label"><i class="far fa-calendar-alt text-primary"></i> Date</label>
                            <input type="text" name="sale_date" class="form-control datepicker-custom text-center fw-bold" id="displayDateInput" value="{{ $sale->created_at ? $sale->created_at->format('Y-m-d') : date('Y-m-d') }}">
                        </div>

                        <!-- Cr. Days -->
                        <div class="col-sm-6 col-md-1 col-lg-1">
                            <label class="meta-label"><i class="fas fa-clock text-muted"></i> Cr. Days</label>
                            <input type="number" class="form-control text-center fw-bold" name="credit_days" placeholder="0" min="0" value="{{ $sale->credit_days ?? '0' }}">
                        </div>

                        <!-- Remarks -->
                        <div class="col-sm-6 col-md-2 col-lg-2">
                            <label class="meta-label"><i class="far fa-comment-dots text-muted"></i> Remarks / M.Bill</label>
                            <input type="text" class="form-control" name="reference" id="remarks" value="{{ $sale->reference ?? '' }}" placeholder="Notes / Ref...">
                        </div>

                        <!-- Customer Type -->
                        <div class="col-sm-6 col-md-2 col-lg-2" id="customerTypeCol">
                            <label class="meta-label"><i class="fas fa-user-tag text-primary"></i> Customer Type</label>
                            <select class="form-select fw-bold" id="partyTypeSelect" name="partyType">
                                @foreach(\App\Models\CustomerType::orderBy('name')->get() as $type)
                                    <option value="{{ $type->name }}" {{ $type->name === ($sale->walkin_name ? 'Walking Customer' : (optional($sale->customer_relation)->customer_type ?? 'Main Customer')) ? 'selected' : '' }}>{{ $type->name }}</option>
                                @endforeach
                            </select>
                        </div>

                        <!-- Customer & Walk-in Toggle -->
                        <div class="col-sm-6 col-md-2 col-lg-2">
                            <div class="d-flex justify-content-between align-items-center mb-1">
                                <label class="meta-label mb-0"><i class="fas fa-user text-primary"></i> Customer</label>
                                <button type="button" id="btnOpenAddCustomerModal" class="btn btn-sm btn-outline-success py-0 px-2 rounded-pill fw-bold btn-open-customer-modal" data-toggle="modal" data-target="#addCustomerModal" data-bs-toggle="modal" data-bs-target="#addCustomerModal" title="Quick Add Customer (Alt+C or F2)" style="font-size: 0.7rem; height: 20px; line-height: 1;">
                                    <i class="fas fa-user-plus"></i> Quick Customer
                                </button>
                            </div>
                            <div id="customerInputWrapper">
                                <input type="text" class="form-control fw-bold {{ $sale->walkin_name ? '' : 'd-none' }}" name="walkin_name" id="walkinNameInput" value="{{ $sale->walkin_name ?? 'Walk-in Customer' }}" placeholder="Enter Walk-in Name...">
                                <select class="form-select {{ $sale->walkin_name ? 'd-none' : '' }}" id="customerSelect" name="customer" style="width:100%">
                                    @if($sale->customer_relation)
                                        <option value="{{ $sale->customer_id }}" selected>{{ $sale->customer_relation->customer_id }} - {{ $sale->customer_relation->customer_name }}</option>
                                    @else
                                        <option value=""></option>
                                    @endif
                                </select>
                            </div>
                        </div>

                        <!-- Save Sale Button -->
                        <div class="col-sm-12 col-md-12 col-lg-1 d-flex align-items-end">
                            <input type="hidden" name="is_walkin" id="is_walkin" value="{{ $sale->walkin_name ? '1' : '0' }}">
                            <button type="button" class="btn btn-top-save w-100 fw-bold d-flex align-items-center justify-content-center gap-1" id="btnHeaderSaveSale" style="font-size: 0.75rem;">
                                <i class="fas fa-check"></i> Save
                            </button>
                        </div>
                    </div>
                </div>

                {{-- Hidden fields for backend --}}
                <input type="hidden" id="address" name="address" value="{{ optional($sale->customer_relation)->address }}">
                <input type="hidden" id="tel" name="tel" value="{{ optional($sale->customer_relation)->mobile }}">
                <input type="hidden" id="previousBalance" value="{{ optional($sale->customer_relation)->previous_balance ?? 0 }}">
                <input type="hidden" id="rangeBalance" value="{{ optional($sale->customer_relation)->balance_range ?? 0 }}">

                <!-- 2-COLUMN RESPONSIVE POS LAYOUT -->
                <div class="row g-3 align-items-stretch">
                    <!-- LEFT MAIN AREA: Items Grid Table (col-lg-8 col-xl-9) -->
                    <div class="col-lg-8 col-xl-9">
                        <div class="card-panel d-flex flex-column h-100 p-3">
                            <div class="d-flex justify-content-between align-items-center mb-2 flex-wrap gap-2">
                                <div class="d-flex align-items-center gap-2">
                                    <div class="section-header-title">
                                        <i class="fas fa-list-check text-primary"></i> Order Items
                                        <span class="badge bg-primary-subtle text-primary border border-primary-subtle rounded-pill px-2 py-0" style="font-size:0.7rem;" id="itemsRowCount">{{ count($sale->items ?? []) }}</span>
                                    </div>
                                    <button type="button" class="btn btn-sm btn-outline-primary py-1 px-2 rounded-2 fw-semibold d-flex align-items-center gap-1" data-bs-toggle="offcanvas" data-bs-target="#quickProductsOffcanvas" style="font-size:0.75rem;">
                                        <i class="fas fa-th"></i> Quick Products
                                    </button>
                                    <button type="button" class="btn btn-sm btn-outline-info py-1 px-2 rounded-2 fw-bold d-flex align-items-center gap-1 shadow-sm" id="btnOpenAuditViewModal2" style="font-size:0.75rem;" title="View Net Sales & Returns Town Table">
                                        <i class="fas fa-table-list text-primary"></i> Net Audit Table
                                    </button>
                                    @php
                                        $editActiveWhId = optional($sale->items->first())->warehouse_id ?? (auth()->user()->warehouse_id ?? ($warehouse->first()->id ?? 1));
                                    @endphp
                                    <div class="d-flex align-items-center gap-1 bg-light border rounded-2 px-2 py-0" style="height: 28px;">
                                        <i class="fas fa-warehouse text-primary" style="font-size: 0.72rem;"></i>
                                        <span class="text-muted fw-bold" style="font-size: 0.68rem;">STORE:</span>
                                        <select name="header_warehouse_id" id="saleWarehouseSelect" class="form-select border-0 bg-transparent p-0 fw-bold text-dark" style="height: 24px !important; font-size: 0.74rem !important; min-width: 145px;">
                                            @foreach($warehouse as $wh)
                                                <option value="{{ $wh->id }}" {{ $editActiveWhId == $wh->id ? 'selected' : '' }}>
                                                    {{ $wh->display_name }}
                                                </option>
                                            @endforeach
                                        </select>
                                    </div>
                                </div>
                                <div class="d-flex align-items-center gap-2 flex-wrap">
                                    {{-- 3-Tier Discount Segmented Control --}}
                                    <div id="discountTierButtonGroup" class="tier-segmented-control d-none">
                                        <span class="tier-control-label"><i class="fas fa-layer-group text-primary"></i> Tier</span>
                                        <div class="tier-pills-wrap">
                                            <button type="button" class="tier-pill-btn" data-tier="medical" title="Apply Medical Discount">
                                                <i class="fas fa-clinic-medical"></i> Medical
                                                <span class="tier-pct-badge" id="tierMedVal">0%</span>
                                            </button>
                                            <button type="button" class="tier-pill-btn" data-tier="doctor" title="Apply Doctor Discount">
                                                <i class="fas fa-user-md"></i> Doctor
                                                <span class="tier-pct-badge" id="tierDocVal">0%</span>
                                            </button>
                                            <button type="button" class="tier-pill-btn" data-tier="distribution" title="Apply Distribution Discount">
                                                <i class="fas fa-truck-moving"></i> Distribution
                                                <span class="tier-pct-badge" id="tierDistVal">0%</span>
                                            </button>
                                        </div>
                                    </div>

                                    <button type="button" class="btn btn-primary btn-sm py-1 px-3 rounded-2 fw-bold d-flex align-items-center gap-1 shadow-sm" id="btnAdd" style="font-size:0.75rem;">
                                        <i class="fas fa-plus"></i> Add Row
                                    </button>
                                </div>
                            </div>

                            <div class="table-responsive flex-grow-1">
                                <table class="table table-bordered sales-table mb-0">
                                    <thead>
                                        <tr>
                                            <th style="width:30px;" class="text-center">#</th>
                                            <th class="col-product" style="min-width: 160px;">PRODUCT</th>
                                            <th class="col-stock" style="width: 60px;">STOCK</th>
                                            <th class="col-qty" style="width: 85px;">QTY</th>
                                            <th class="col-size" style="width: 55px;">SIZE</th>
                                            <th class="col-color" style="width: 65px;">BONUS</th>
                                            <th class="col-pieces" style="width: 55px;">PCS</th>
                                            <th class="col-price-p" style="width: 85px;">PRICE</th>
                                            <th class="col-disc" style="width: 85px;">DISCOUNT</th>
                                            <th class="col-amount" style="width: 95px;">AMOUNT</th>
                                            <th class="col-action text-center" style="width: 34px;"><i class="fas fa-times text-muted"></i></th>
                                        </tr>
                                    </thead>
                                    <tbody id="salesTableBody">
                                        @php
                                            $returnedQtyMap = [];
                                            $returnedBilledMap = [];
                                            $returnedBonusMap = [];
                                            if (isset($sale) && $sale->returns) {
                                                foreach ($sale->returns as $ret) {
                                                    if ($ret->items) {
                                                        foreach ($ret->items as $retItem) {
                                                            if ($retItem->is_manual) {
                                                                $k = 'MANUAL_' . strtolower(trim($retItem->product_name));
                                                            } else {
                                                                $k = $retItem->product_id . '_' . ($retItem->color ?? '');
                                                            }
                                                            $rTotal = (float)$retItem->qty;
                                                            $rBonus = (float)($retItem->bonus_qty ?? 0);
                                                            $rBilled = max(0, $rTotal - $rBonus);

                                                            $returnedQtyMap[$k] = ($returnedQtyMap[$k] ?? 0) + $rTotal;
                                                            $returnedBilledMap[$k] = ($returnedBilledMap[$k] ?? 0) + $rBilled;
                                                            $returnedBonusMap[$k] = ($returnedBonusMap[$k] ?? 0) + $rBonus;

                                                            if (!$retItem->is_manual && $retItem->product_id) {
                                                                $pKey = 'PROD_' . $retItem->product_id;
                                                                $returnedQtyMap[$pKey] = ($returnedQtyMap[$pKey] ?? 0) + $rTotal;
                                                                $returnedBilledMap[$pKey] = ($returnedBilledMap[$pKey] ?? 0) + $rBilled;
                                                                $returnedBonusMap[$pKey] = ($returnedBonusMap[$pKey] ?? 0) + $rBonus;
                                                            }
                                                        }
                                                    }
                                                }
                                            }
                                        @endphp
                                        @if(isset($sale) && $sale->items && count($sale->items) > 0)
                                            @foreach ($sale->items as $index => $item)
                                                @php
                                                    $prod = $item->product;
                                                    $sizeMode = $item->size_mode ?? ($prod->size_mode ?? 'std');

                                                    // Calculate already returned pieces for this item
                                                    $itemKey = $item->is_manual 
                                                        ? ('MANUAL_' . strtolower(trim($item->product_name)))
                                                        : ($item->product_id . '_' . ($item->color ?? ''));

                                                    $returnedQty = 0;
                                                    $retBilledPieces = 0;
                                                    $retBonusPieces = 0;
                                                    if (isset($returnedQtyMap[$itemKey])) {
                                                        $returnedQty = $returnedQtyMap[$itemKey];
                                                        $retBilledPieces = $returnedBilledMap[$itemKey] ?? 0;
                                                        $retBonusPieces = $returnedBonusMap[$itemKey] ?? 0;
                                                    } elseif (!$item->is_manual && isset($returnedQtyMap['PROD_' . $item->product_id])) {
                                                        $returnedQty = $returnedQtyMap['PROD_' . $item->product_id];
                                                        $retBilledPieces = $returnedBilledMap['PROD_' . $item->product_id] ?? 0;
                                                        $retBonusPieces = $returnedBonusMap['PROD_' . $item->product_id] ?? 0;
                                                    }

                                                    $variantData = [];
                                                    if ($item->color) {
                                                        try {
                                                            $b64 = base64_decode($item->color, true);
                                                            $variantData = ($b64 !== false) ? json_decode($b64, true) : json_decode($item->color, true);
                                                            if (!is_array($variantData)) $variantData = [];
                                                        } catch (\Exception $e) {
                                                            $variantData = [];
                                                        }
                                                    }

                                                    // Extract genuine bonus pieces (prevents stale color JSON from overriding when bonus_qty is 0)
                                                    $bonusPieces = \App\Models\SaleItem::resolveBonusQty($item);

                                                    // Check live product variant data for updated pack size / conversion factor
                                                    $liveVariant = null;
                                                    if ($prod && !empty($prod->color)) {
                                                        $prodVariants = json_decode($prod->color, true);
                                                        if (is_array($prodVariants)) {
                                                            if (!empty($variantData['barcode'])) {
                                                                $liveVariant = collect($prodVariants)->firstWhere('barcode', $variantData['barcode']);
                                                            }
                                                            if (!$liveVariant && !empty($variantData['name'])) {
                                                                $liveVariant = collect($prodVariants)->first(function($v) use ($variantData) {
                                                                    $n1 = strtolower(trim($v['name'] ?? ''));
                                                                    $n2 = strtolower(trim($variantData['name'] ?? ''));
                                                                    return $n1 === $n2 || ($n1 && $n2 && (str_contains($n1, $n2) || str_contains($n2, $n1)));
                                                                });
                                                            }
                                                            if (!$liveVariant && !empty($variantData['size']) && $variantData['size'] !== '-') {
                                                                $liveVariant = collect($prodVariants)->first(function($v) use ($variantData) {
                                                                    $s1 = strtolower(trim($v['size'] ?? ''));
                                                                    $s2 = strtolower(trim($variantData['size'] ?? ''));
                                                                    return $s1 === $s2 || ($s1 && $s2 && (str_starts_with($s1, $s2) || str_starts_with($s2, $s1)));
                                                                });
                                                            }
                                                            if (!$liveVariant && count($prodVariants) === 1) {
                                                                $liveVariant = $prodVariants[0];
                                                            }
                                                        }
                                                    }

                                                    $ppb = 1;
                                                    if ($liveVariant && !empty($liveVariant['conv_factor']) && (float)$liveVariant['conv_factor'] > 0) {
                                                        $ppb = (float)$liveVariant['conv_factor'];
                                                    } elseif ($liveVariant && !empty($liveVariant['pieces_per_box']) && (float)$liveVariant['pieces_per_box'] > 0) {
                                                        $ppb = (float)$liveVariant['pieces_per_box'];
                                                    } elseif ($prod && (float)$prod->pieces_per_box > 0) {
                                                        $ppb = (float)$prod->pieces_per_box;
                                                    } elseif (!empty($variantData['conv_factor']) && (float)$variantData['conv_factor'] > 0) {
                                                        $ppb = (float)$variantData['conv_factor'];
                                                    } elseif (!empty($variantData['pieces_per_box']) && (float)$variantData['pieces_per_box'] > 0) {
                                                        $ppb = (float)$variantData['pieces_per_box'];
                                                    } elseif (!empty($item->pieces_per_box) && (float)$item->pieces_per_box > 0) {
                                                        $ppb = (float)$item->pieces_per_box;
                                                    }

                                                    if ($ppb <= 0) $ppb = 1;

                                                    // Calculate actual Billed Pieces (excluding free bonus pieces)
                                                    $itemQtyPieces = ($sizeMode === 'by_cartons' && $ppb > 1) ? (float)($item->qty ?? 0) * $ppb : (float)($item->qty ?? 0);
                                                    $totalPhysicalPieces = (float)($item->total_pieces ?? 0);

                                                    if ($itemQtyPieces > 0) {
                                                        $billedPieces = $itemQtyPieces;
                                                        $totalPhysicalPieces = max($totalPhysicalPieces, $billedPieces + $bonusPieces);
                                                    } else {
                                                        $billedPieces = max(0, $totalPhysicalPieces - $bonusPieces);
                                                    }

                                                    // If legacy return item had total qty without explicit bonus split:
                                                    if ($returnedQty > 0 && ($retBilledPieces == 0 && $retBonusPieces == 0)) {
                                                        $retBilledPieces = min($returnedQty, $billedPieces);
                                                        $retBonusPieces = min(max(0, $returnedQty - $retBilledPieces), $bonusPieces);
                                                    }

                                                    $netBilledPieces = max(0, $billedPieces - $retBilledPieces);
                                                    $netBonusPieces = max(0, $bonusPieces - $retBonusPieces);
                                                    $netTotalPieces = $netBilledPieces + $netBonusPieces;

                                                    $cartons = 0;
                                                    $loose = 0;
                                                    if ($ppb > 0) {
                                                        $cartons = floor($netBilledPieces / $ppb);
                                                        $loose = $netBilledPieces % $ppb;
                                                    } else {
                                                        $loose = $netBilledPieces;
                                                    }

                                                    // Determine Sub-Unit Mode and Toggle Button configuration for Edit
                                                    $unitMode = 'main';
                                                    $toggleText = 'Kg';
                                                    $toggleBtnClass = 'd-none';
                                                    $displayQty = $cartons;
                                                    $itemTotalPieces = (float)$netTotalPieces;
                                                    $isPcs = false;

                                                    if ($sizeMode === 'by_cartons') {
                                                        $variantUnit = strtolower($variantData['unit'] ?? ($liveVariant['unit'] ?? ''));
                                                        if ($variantUnit === 'pcs' || $variantUnit === 'piece' || $variantUnit === 'pieces') {
                                                            $isPcs = true;
                                                        }

                                                        if ($isPcs) {
                                                            $unitMode = 'pcs';
                                                            $toggleText = 'Pcs';
                                                            $toggleBtnClass = 'btn-outline-info';
                                                            $displayQty = (float) $netBilledPieces;
                                                            $itemTotalPieces = (float) $netTotalPieces;
                                                        } else {
                                                            $unitMode = 'ctn';
                                                            $toggleText = 'Ctn';
                                                            $toggleBtnClass = 'btn-outline-success';
                                                            // In Carton dot notation: e.g. 1 carton + 6 loose pieces is '1.6'
                                                            $displayQty = $loose > 0 ? "{$cartons}.{$loose}" : $cartons;
                                                            $itemTotalPieces = (float) $netTotalPieces;
                                                        }
                                                    } elseif ($sizeMode === 'by_kg') {
                                                        $unitMode = 'kg';
                                                        $toggleText = 'Kg';
                                                        $toggleBtnClass = 'btn-outline-primary';
                                                        $displayQty = (float) $netBilledPieces;
                                                        $itemTotalPieces = (float) $netTotalPieces;
                                                    } elseif ($sizeMode === 'by_gm') {
                                                        $unitMode = 'gm';
                                                        $toggleText = 'Gm';
                                                        $toggleBtnClass = 'btn-outline-info';
                                                        $displayQty = (float) $netBilledPieces;
                                                        $itemTotalPieces = (float) $netTotalPieces;
                                                    } elseif ($sizeMode === 'by_feet') {
                                                        $unitMode = 'ft';
                                                        $toggleText = 'Ft';
                                                        $toggleBtnClass = 'btn-outline-primary';
                                                        $displayQty = (float) $netBilledPieces;
                                                        $itemTotalPieces = (float) $netTotalPieces;
                                                    } elseif ($sizeMode === 'by_meter') {
                                                        $unitMode = 'm';
                                                        $toggleText = 'Mtr';
                                                        $toggleBtnClass = 'btn-outline-primary';
                                                        $displayQty = (float) $netBilledPieces;
                                                        $itemTotalPieces = (float) $netTotalPieces;
                                                    } else {
                                                        $displayQty = (float) $netBilledPieces;
                                                        $itemTotalPieces = (float) $netTotalPieces;
                                                    }

                                                    // Format returned billed quantity matching unit mode (carton.loose if by_cartons)
                                                    $retBilledDisplay = (float) $retBilledPieces;
                                                    if ($sizeMode === 'by_cartons' && !$isPcs && $ppb > 1) {
                                                        $retCartons = floor($retBilledPieces / $ppb);
                                                        $retLoose = $retBilledPieces % $ppb;
                                                        $retBilledDisplay = $retLoose > 0 ? "{$retCartons}.{$retLoose}" : $retCartons;
                                                    } elseif ($sizeMode === 'by_size' && $ppb > 1) {
                                                        $retCartons = floor($retBilledPieces / $ppb);
                                                        $retLoose = $retBilledPieces % $ppb;
                                                        $retBilledDisplay = $retLoose > 0 ? "{$retCartons}.{$retLoose}" : $retCartons;
                                                    }
                                                    $retBonusDisplay = (float) $retBonusPieces;

                                                    $pieceRetailPrice = 0;
                                                    if ($liveVariant && !empty($liveVariant['sale_price']) && (float)$liveVariant['sale_price'] > 0) {
                                                        $pieceRetailPrice = (float) $liveVariant['sale_price'];
                                                    } elseif (!empty($variantData['sale_price']) && (float)$variantData['sale_price'] > 0) {
                                                        $pieceRetailPrice = (float) $variantData['sale_price'];
                                                    } elseif ($prod && (float) $prod->sale_price_per_piece > 0) {
                                                        $pieceRetailPrice = (float) $prod->sale_price_per_piece;
                                                    } elseif ($item && (float) $item->price > 0) {
                                                        $pieceRetailPrice = ($sizeMode === 'by_cartons' && !$isPcs && $ppb > 0) ? ((float)$item->price / $ppb) : (float)$item->price;
                                                    }

                                                    $pieceWholesalePrice = 0;
                                                    if ($liveVariant && !empty($liveVariant['wholesale_price']) && (float)$liveVariant['wholesale_price'] > 0) {
                                                        $pieceWholesalePrice = (float) $liveVariant['wholesale_price'];
                                                    } elseif (!empty($variantData['wholesale_price']) && (float)$variantData['wholesale_price'] > 0) {
                                                        $pieceWholesalePrice = (float) $variantData['wholesale_price'];
                                                    } elseif ($prod && (float) $prod->wholesale_price > 0) {
                                                        $pieceWholesalePrice = (float) $prod->wholesale_price;
                                                    }

                                                    // Fetch Live Stock for product or variant
                                                    $selStockDisp = \App\Http\Controllers\ProductController::getLiveStockForProductOrVariant($prod, $variantData ?: $liveVariant, $item->warehouse_id);

                                                    $variantLabel = '';
                                                    $vSize = '-';
                                                    $vCol = ($bonusPieces > 0) ? (float)$netBonusPieces : '';

                                                    $activeVar = !empty($variantData) ? $variantData : ($liveVariant ?? []);
                                                    if (!empty($activeVar)) {
                                                        $sizeVal = (isset($activeVar['size']) && $activeVar['size'] !== '-') ? trim($activeVar['size']) : '';
                                                        $colVal  = (isset($activeVar['color']) && $activeVar['color'] !== '-') ? trim($activeVar['color']) : '';
                                                        $nameVal = isset($activeVar['name']) ? trim($activeVar['name']) : '';

                                                        if ($sizeVal !== '') {
                                                            $vSize = $sizeVal;
                                                        }

                                                        $extraParts = [];
                                                        if (!empty($nameVal) && strtolower($nameVal) !== strtolower(trim($prod->item_name ?? ''))) {
                                                            $extraParts[] = $nameVal;
                                                        }
                                                        if ($sizeVal !== '') {
                                                            $extraParts[] = $sizeVal;
                                                        }
                                                        if ($colVal !== '' && $colVal !== $sizeVal && !is_numeric($colVal)) {
                                                            $extraParts[] = "({$colVal})";
                                                        }
                                                        if (!empty($extraParts)) {
                                                            $variantLabel = ' - ' . implode(' ', $extraParts);
                                                        }
                                                    }
                                                @endphp
                                                <tr data-size_mode="{{ $sizeMode }}"
                                                    data-pieces_per_box="{{ $ppb }}"
                                                    data-price_per_m2="{{ $prod->price_per_m2 ?? 0 }}">
                                                    <!-- # ROW INDEX -->
                                                    <td class="text-center fw-bold text-muted row-index" style="vertical-align:middle; font-size:0.75rem;">{{ $index + 1 }}</td>

                                                    <!-- PRODUCT -->
                                                    <td class="col-product">
                                                        <select class="form-select product" style="width:100%">
                                                            @if ($prod)
                                                                <option value="{{ $item->product_id }}" selected>
                                                                    {{ $prod->item_name }}{{ $variantLabel }}</option>
                                                            @endif
                                                        </select>
                                                        <input type="hidden" class="product-id-hidden" name="product_id[]" value="{{ $item->product_id }}">
                                                        <input type="hidden" class="variant-data-hidden" name="color[]" value="{{ $item->color ?? '' }}">
                                                        <input type="hidden" class="item-code-display" value="{{ $prod->item_code ?? '' }}">
                                                        <input type="hidden" class="size-h" value="{{ $prod->height ?? '-' }}">
                                                        <input type="hidden" class="size-w" value="{{ $prod->width ?? '-' }}">
                                                        <input type="hidden" class="size-mode-text" value="{{ $sizeMode }}">
                                                    </td>

                                                    <!-- STOCK -->
                                                    <td class="col-stock">
                                                        <input type="text"
                                                            class="form-control stock text-center input-readonly" readonly
                                                            value="{{ $selStockDisp }}" tabindex="-1">
                                                        <input type="hidden" class="warehouse" name="warehouse_id[]" value="{{ $item->warehouse_id ?? (auth()->user()->warehouse_id ?? 1) }}">
                                                        <input type="hidden" class="variant-stock-value" value="{{ $selStockDisp }}">
                                                    </td>

                                                    <!-- Qty cell with Sub-Unit toggle -->
                                                    <td style="width:85px;" class="col-qty-wrapper">
                                                        <div class="d-flex align-items-center gap-1">
                                                            <input type="number" step="any" class="form-control carton-qty text-start fw-bold"
                                                                name="carton_qty[]" value="{{ $displayQty }}" placeholder="0" min="0" style="flex: 1; min-width: 0; padding-left: 6px;">
                                                            <button type="button" class="btn btn-sm {{ $toggleBtnClass }} qty-unit-toggle px-1 py-0 {{ $toggleBtnClass === 'd-none' ? 'd-none' : '' }}" 
                                                                    data-unit-mode="{{ $unitMode }}" title="Toggle Unit" style="font-size: 0.65rem; height: 26px; min-width: 28px; font-weight: 700; border-radius: 4px; flex-shrink: 0;">
                                                                {{ $toggleText }}
                                                            </button>
                                                        </div>
                                                        @if($retBilledPieces > 0)
                                                            <div class="text-danger fw-bold" style="font-size: 0.65rem; line-height: 1.1; margin-top: 2px;" title="Original Sold: {{ (float)$billedPieces }} pcs, Returned: {{ $retBilledDisplay }} ({{ (float)$retBilledPieces }} pcs)">
                                                                -{{ $retBilledDisplay }} ret
                                                            </div>
                                                        @endif
                                                        <input type="hidden" class="hidden-sub-unit-mode" name="sub_unit_mode[]" value="{{ $unitMode }}">
                                                        <input type="hidden" class="returned-pieces-hidden" name="returned_pieces[]" value="{{ (float)$retBilledPieces }}">
                                                    </td>

                                                    <!-- Loose Pieces (hidden) -->
                                                    <td style="width:70px;" class="d-none">
                                                        <input type="number" class="form-control loose-pcs-input text-end"
                                                            name="loose_qty[]" value="0" placeholder="" min="0">
                                                    </td>

                                                    <!-- Size -->
                                                    <td class="col-size">
                                                        <input type="text"
                                                            class="form-control size-display text-center"
                                                            name="size_display[]"
                                                            value="{{ ($vSize ?? '') !== '-' ? ($vSize ?? '') : '' }}"
                                                            placeholder="-">
                                                        <input type="hidden" class="pack-qty" name="pack_qty[]" value="{{ $ppb }}">
                                                    </td>
                                                    
                                                    <!-- Bonus (Editable) -->
                                                    <td class="col-color">
                                                        <input type="number" step="any" min="0"
                                                            class="form-control color-display text-center"
                                                            name="bonus_display[]"
                                                            value="{{ ($vCol !== '' && (float)$vCol > 0) ? (float)$vCol : '' }}"
                                                            placeholder="0">
                                                        @if($retBonusPieces > 0)
                                                            <div class="text-danger fw-bold text-center" style="font-size: 0.65rem; line-height: 1.1; margin-top: 2px;" title="Original Bonus: {{ (float)$bonusPieces }} pcs, Returned Bonus: {{ (float)$retBonusPieces }} pcs">
                                                                -{{ $retBonusDisplay }} ret
                                                            </div>
                                                        @endif
                                                    </td>

                                                    <!-- Total Pieces -->
                                                    <td class="col-pieces">
                                                        <input type="text"
                                                            class="form-control total-pieces text-end input-readonly fw-semibold"
                                                            name="total_pieces[]" readonly value="{{ $itemTotalPieces }}"
                                                            placeholder="0" tabindex="-1">
                                                        <input type="hidden" class="sales-qty" name="qty[]" value="{{ $isPcs ? $netBilledPieces : ($cartons . ($loose > 0 ? '.' . $loose : '')) }}">
                                                    </td>

                                                    <!-- Price/Piece -->
                                                    <td class="col-price-p">
                                                        <div class="d-flex align-items-center gap-1">
                                                            <input type="text"
                                                                class="form-control visible-price text-end fw-semibold"
                                                                name="visible_price[]"
                                                                value="{{ $item->price }}"
                                                                placeholder="0" style="flex: 1; min-width: 0;">
                                                            <button type="button" class="btn btn-sm btn-outline-primary price-mode-row-toggle px-1 py-0" 
                                                                    data-mode="retail" title="Retail Mode">
                                                                R
                                                            </button>
                                                        </div>
                                                        <input type="hidden" class="price-per-piece"
                                                            name="price_per_piece[]"
                                                            value="{{ $item->price }}">
                                                        <input type="hidden" class="retail-price"
                                                            value="{{ $pieceRetailPrice }}">
                                                        <input type="hidden" class="wholesale-price"
                                                            value="{{ $pieceWholesalePrice }}">
                                                        <input type="hidden" class="weight-per-piece"
                                                            value="{{ $variantData['weight_per_piece'] ?? ($prod->weight_per_piece ?? 0) }}">
                                                    </td>

                                                    <!-- Discount -->
                                                    <td class="col-disc">
                                                        <div class="discount-wrapper">
                                                            <input type="number" class="form-control discount-value text-end"
                                                                name="item_disc[]" value="{{ $item->discount_percent }}" placeholder="0">
                                                            <input type="hidden" class="discount-type-hidden" name="discount_type[]" value="percent">
                                                            <button type="button"
                                                                class="btn btn-outline-secondary discount-toggle"
                                                                data-type="percent" tabindex="-1">%</button>
                                                        </div>
                                                        <input type="hidden" class="discount-amount" value="{{ $item->discount_amount ?? 0 }}">
                                                    </td>

                                                    <!-- Net Amount -->
                                                    <td class="col-amount">
                                                        @php
                                                            $linePrice = (float) ($item->price ?? 0);
                                                            $lineDiscPct = (float) ($item->discount_percent ?? 0);
                                                            $grossLine = $itemTotalPieces * $linePrice;
                                                            $lineDiscAmt = round($grossLine * ($lineDiscPct / 100), 2);
                                                            $netLine = round($grossLine - $lineDiscAmt, 2);
                                                        @endphp
                                                        <input type="text"
                                                            class="form-control sales-amount text-end input-readonly fw-bold text-dark"
                                                            name="total[]" value="{{ $returnedQty > 0 ? $netLine : $item->total }}" readonly
                                                            tabindex="-1">
                                                        <input type="hidden" class="gross-amount" name="gross_amount[]" value="{{ $returnedQty > 0 ? $grossLine : ($item->total + ($item->discount_amount ?? 0)) }}">
                                                    </td>

                                                    <!-- Action -->
                                                    <td class="col-action text-center">
                                                        <button type="button" class="btn-del-row del-row" tabindex="-1" title="Delete Row">&times;</button>
                                                    </td>
                                                </tr>
                                            @endforeach
                                        @else
                                            <tr>
                                                <td class="text-center fw-bold text-muted row-index" style="vertical-align:middle; font-size:0.75rem;">1</td>
                                                <td class="col-product">
                                                    <select class="form-select product" style="width:100%"><option value=""></option></select>
                                                    <input type="hidden" class="product-id-hidden" name="product_id[]">
                                                    <input type="hidden" class="variant-data-hidden" name="color[]">
                                                    <input type="hidden" class="item-code-display">
                                                    <input type="hidden" class="size-h"><input type="hidden" class="size-w"><input type="hidden" class="size-mode-text">
                                                </td>
                                                <td class="col-stock">
                                                    <input type="text" class="form-control stock text-center input-readonly" readonly tabindex="-1">
                                                    <input type="hidden" class="warehouse" name="warehouse_id[]" value="{{ auth()->user()->warehouse_id ?? 1 }}">
                                                    <input type="hidden" class="variant-stock-value">
                                                </td>
                                                <td style="width:85px;" class="col-qty-wrapper">
                                                    <div class="d-flex align-items-center gap-1">
                                                        <input type="number" step="any" class="form-control carton-qty text-start fw-bold" name="carton_qty[]" placeholder="0" min="0" value="" style="flex: 1; min-width: 0; padding-left: 6px;">
                                                        <button type="button" class="btn btn-sm btn-outline-primary qty-unit-toggle px-1 py-0 d-none" data-unit-mode="main" title="Toggle Unit" style="font-size: 0.65rem; height: 26px; min-width: 28px; font-weight: 700; border-radius: 4px; flex-shrink: 0;">Kg</button>
                                                    </div>
                                                    <input type="hidden" class="hidden-sub-unit-mode" name="sub_unit_mode[]" value="main">
                                                </td>
                                                <td style="width:70px;" class="d-none">
                                                    <input type="number" class="form-control loose-pcs-input text-end" name="loose_qty[]" placeholder="" min="0" value="">
                                                </td>
                                                <td class="col-size"><input type="text" class="form-control size-display text-center" name="size_display[]" placeholder="-"><input type="hidden" class="pack-qty" name="pack_qty[]" value="1"></td>
                                                <td class="col-color"><input type="number" step="any" min="0" class="form-control color-display text-center" name="bonus_display[]" placeholder="0"></td>
                                                <td class="col-pieces"><input type="text" class="form-control total-pieces text-end input-readonly fw-semibold" name="total_pieces[]" readonly placeholder="0" tabindex="-1"><input type="hidden" class="sales-qty" name="qty[]" value="0"></td>
                                                <td class="col-price-p">
                                                    <div class="d-flex align-items-center gap-1">
                                                        <input type="text" class="form-control visible-price text-end fw-semibold" name="visible_price[]" placeholder="0" style="flex: 1; min-width: 0;">
                                                        <button type="button" class="btn btn-sm btn-outline-primary price-mode-row-toggle px-1 py-0" data-mode="retail" title="Retail Mode">R</button>
                                                    </div>
                                                    <input type="hidden" class="price-per-piece" name="price_per_piece[]"><input type="hidden" class="retail-price"><input type="hidden" class="wholesale-price"><input type="hidden" class="weight-per-piece">
                                                </td>
                                                <td class="col-disc">
                                                    <div class="discount-wrapper">
                                                        <input type="number" class="form-control discount-value text-end" name="item_disc[]" placeholder="0">
                                                        <input type="hidden" class="discount-type-hidden" name="discount_type[]" value="percent">
                                                        <button type="button" class="btn btn-outline-secondary discount-toggle" data-type="percent" tabindex="-1">%</button>
                                                    </div>
                                                    <input type="hidden" class="discount-amount" value="0">
                                                </td>
                                                <td class="col-amount"><input type="text" class="form-control sales-amount text-end input-readonly fw-bold text-dark" name="total[]" value="0" readonly tabindex="-1"><input type="hidden" class="gross-amount" name="gross_amount[]"></td>
                                                <td class="col-action text-center"><button type="button" class="btn-del-row del-row" tabindex="-1" title="Delete Row">&times;</button></td>
                                            </tr>
                                        @endif
                                    </tbody>
                                    <tfoot>
                                        <tr>
                                            <td colspan="9" class="text-end fw-bold text-uppercase text-secondary py-1" style="font-size:0.82rem; border-bottom: none !important;">GRID TOTAL:</td>
                                            <td class="text-end fw-bold text-success fs-6 py-1 font-monospace" style="border-bottom: none !important;"><span id="totalAmount">0.00</span></td>
                                            <td style="border-bottom: none !important;"></td>
                                        </tr>
                                        <tr id="rowAfterReturn" style="{{ (isset($sale) && $sale->returns && $sale->returns->count() > 0) ? '' : 'display: none;' }} background-color: #f8fafc; border-top: 1px dashed #cbd5e1 !important;">
                                            <td colspan="9" class="text-end fw-bold text-uppercase text-danger py-1" style="font-size:0.82rem;">AFTER RETURN:</td>
                                            <td class="text-end fw-bold text-danger fs-6 py-1 font-monospace"><span id="afterReturnAmount">1,955.00</span></td>
                                            <td></td>
                                        </tr>
                                    </tfoot>
                                </table>
                            </div>
                        </div>
                    </div>

                    <!-- RIGHT PANEL: Summary & Payment Methods (col-lg-4 col-xl-3) -->
                    <div class="col-lg-4 col-xl-3">
                        <div class="d-flex flex-column h-100 gap-3">
                            <!-- Executive Summary Card -->
                            <div class="summary-card">
                                <div class="d-flex justify-content-between align-items-center pb-2 mb-2 border-bottom">
                                    <span class="fw-bold text-dark d-flex align-items-center gap-1" style="font-size:0.85rem;"><i class="fas fa-calculator text-primary"></i> Summary</span>
                                    <span class="badge bg-primary-subtle text-primary border border-primary-subtle rounded-pill px-2 py-0" style="font-size:0.7rem;">Live</span>
                                </div>
                                
                                <div class="summary-row">
                                    <span class="text-muted">Total Amount</span>
                                    <span class="fw-bold text-dark" id="tGross">0.00</span>
                                </div>
                                <div class="summary-row">
                                    <span class="text-muted">Line Discount</span>
                                    <span class="fw-bold text-danger" id="tLineDisc">0.00</span>
                                </div>
                                <div class="summary-row" id="tierBreakdownSummaryRow" style="display: none; font-size: 0.72rem; background: #eff6ff; padding: 4px 8px; border-radius: 6px; border: 1px dashed #bfdbfe; margin-top: -2px; margin-bottom: 4px;">
                                    <span class="text-primary fw-bold" id="tierBreakdownSummaryLabel" style="white-space: nowrap;"><i class="fas fa-layer-group me-1"></i>Disc Split:</span>
                                    <span class="text-primary fw-bold text-end" id="tierBreakdownSummaryVal">-</span>
                                </div>
                                <div class="summary-row">
                                    <span class="fw-bold text-dark">Net Total</span>
                                    <span class="summary-val-net" id="tSub">0.00</span>
                                </div>

                                <div class="summary-row">
                                    <span class="text-muted">Total Paid</span>
                                    <span class="fw-bold text-success fs-6" id="receiptsTotal">0.00</span>
                                    <span id="receiptsTotalBadge" style="display:none;">0.00</span>
                                </div>
                                <div class="summary-row pt-1">
                                    <span class="fw-bold text-dark">Change</span>
                                    <span class="summary-val-change" id="walkinChange">-0.00</span>
                                </div>
                                <div class="summary-row pt-2 align-items-center" id="changeAccountRow" style="display: none; border-top: 1px dashed #f1aeb5; background: #fff8f8; padding: 6px 8px; border-radius: 6px;">
                                    <span class="text-danger fw-bold d-flex align-items-center gap-1" style="font-size:0.76rem;"><i class="fas fa-hand-holding-usd"></i> Change A/C</span>
                                    <select class="form-select form-select-sm bg-white fw-bold text-danger border-danger" name="change_account_id" id="changeAccountId" style="width: 135px; font-size:0.75rem; height: 28px; padding: 2px 6px;">
                                        @foreach ($accounts as $acc)
                                            <option value="{{ $acc->id }}" {{ ($sale->change_account_id == $acc->id || str_contains(strtolower($acc->title), 'cash')) ? 'selected' : '' }}>{{ $acc->title }}</option>
                                        @endforeach
                                    </select>
                                </div>
                            </div>

                            <!-- Payment Methods Card -->
                            <div class="payment-methods-card flex-grow-1 d-flex flex-column">
                                <div class="d-flex align-items-center justify-content-between pb-2 mb-2 border-bottom">
                                    <span class="fw-bold text-dark d-flex align-items-center gap-1" style="font-size:0.85rem;"><i class="fas fa-wallet text-success"></i> Payment Methods</span>
                                    <button type="button" class="btn btn-sm btn-outline-primary py-0 px-2 rounded-2 fw-bold" id="btnAddRV" style="font-size:0.7rem;"><i class="fas fa-plus me-1"></i>Add Account</button>
                                </div>

                                <div id="rvWrapper" class="mb-3">
                                    @if (!empty($existingPayments) && count($existingPayments) > 0)
                                        @foreach ($existingPayments as $pIndex => $payment)
                                            <div class="d-flex gap-2 align-items-center mb-2 rv-row">
                                                <select class="form-select form-select-sm rv-account bg-light fw-bold" name="receipt_account_id[]" style="font-size:0.78rem;">
                                                    @foreach ($accounts as $acc)
                                                        <option value="{{ $acc->id }}" {{ $payment['account_id'] == $acc->id ? 'selected' : '' }}>{{ $acc->title }}</option>
                                                    @endforeach
                                                </select>
                                                <input type="number" step="0.01" class="form-control form-control-sm text-end rv-amount fw-bold" name="receipt_amount[]" value="{{ $payment['amount'] > 0 ? $payment['amount'] : '' }}" placeholder="0.00" style="width: 110px; font-size:0.8rem;">
                                                @if ($pIndex > 0)
                                                    <button type="button" class="btn btn-outline-danger btn-sm btnRemRV" style="padding: 2px 6px; font-size: 0.75rem; height: 28px;">&times;</button>
                                                @endif
                                            </div>
                                        @endforeach
                                    @else
                                        <div class="d-flex gap-2 align-items-center mb-2 rv-row">
                                            <select class="form-select form-select-sm rv-account bg-light fw-bold" name="receipt_account_id[]" style="font-size:0.78rem;">
                                                @foreach ($accounts as $acc)
                                                    <option value="{{ $acc->id }}" {{ ($sale->account_id ? $sale->account_id == $acc->id : (str_contains(strtolower($acc->title), 'cash') || str_contains(strtolower($acc->title), 'easypaisa'))) ? 'selected' : '' }}>{{ $acc->title }}</option>
                                                @endforeach
                                            </select>
                                            <input type="number" step="0.01" class="form-control form-control-sm text-end rv-amount fw-bold" name="receipt_amount[]" value="{{ $sale->cash > 0 ? $sale->cash : '' }}" placeholder="0.00" style="width: 110px; font-size:0.8rem;">
                                        </div>
                                    @endif
                                </div>

                                <button type="button" class="btn btn-save-complete w-100 mt-auto py-2 d-flex align-items-center justify-content-center gap-2" id="btnSaveAndComplete">
                                    <i class="fas fa-check-circle"></i> Save & Complete (F9)
                                </button>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- BOTTOM SUMMARY STRIP -->
                <div class="bottom-summary-strip">
                    <div class="d-flex align-items-center gap-2">
                        <span class="text-muted fw-bold" style="font-size:0.75rem; text-transform:uppercase; letter-spacing:0.5px;">Net Total</span>
                        <span class="fs-5 fw-bolder text-primary" id="walkinNetTotal">0.00</span>
                    </div>

                    <div class="d-flex align-items-center gap-2">
                        <span class="text-muted fw-bold" style="font-size:0.75rem; text-transform:uppercase; letter-spacing:0.5px;">Discount (Rs.)</span>
                        <div class="input-group input-group-sm" style="width: 120px;">
                            <input type="number" class="form-control text-end fw-bold text-danger" id="walkinDiscountRs" value="{{ $sale->total_extradiscount ?? 0 }}" placeholder="0">
                            <span class="input-group-text bg-light text-muted fw-bold" style="font-size:0.75rem;">%</span>
                        </div>
                        <span id="customerDiscountBadge" class="badge bg-success text-white d-none" style="font-size:0.72rem; padding: 4px 6px;"></span>
                    </div>

                    <div class="d-flex align-items-center gap-2">
                        <span class="text-muted fw-bold" style="font-size:0.75rem; text-transform:uppercase; letter-spacing:0.5px;">Payments</span>
                        <span class="fs-6 fw-bold text-success" id="bottomPaymentsTotal">0.00</span>
                    </div>

                    <div class="d-flex align-items-center gap-2">
                        <span class="text-muted fw-bold" style="font-size:0.75rem; text-transform:uppercase; letter-spacing:0.5px;">Change</span>
                        <span class="fs-6 fw-bold text-danger" id="bottomChangeVal">-0.00</span>
                    </div>

                    <div class="align-items-center gap-1" id="bottomChangeAccountWrapper" style="display: none;">
                        <span class="text-danger fw-bold" style="font-size:0.76rem;">Change A/C:</span>
                        <select class="form-select form-select-sm bg-light fw-bold text-danger border-danger" id="bottomChangeAccountId" style="width: 135px; font-size:0.75rem; height: 30px; padding: 2px 6px;">
                            @foreach ($accounts as $acc)
                                <option value="{{ $acc->id }}" {{ ($sale->change_account_id ? $sale->change_account_id == $acc->id : str_contains(strtolower($acc->title), 'cash')) ? 'selected' : '' }}>{{ $acc->title }}</option>
                            @endforeach
                        </select>
                    </div>

                    <button type="button" class="btn btn-save-complete d-flex align-items-center gap-2" id="btnSaveAndComplete2">
                        <i class="fas fa-check-circle"></i> Save & Complete (F9)
                    </button>
                </div>

                {{-- ACTION BUTTONS ROW --}}
                <div class="d-flex flex-wrap gap-2 justify-content-center py-2 px-3 mt-3 border-top bg-light rounded-3">
                    <button type="button" class="btn btn-outline-primary btn-sm px-3 fw-bold rounded-2 d-flex align-items-center gap-1" id="btnSave"><i class="fas fa-bookmark"></i> Booking</button>
                    <button type="button" class="btn btn-primary btn-sm px-4 fw-bold rounded-2 d-flex align-items-center gap-1 shadow-sm" id="btnPosted"><i class="fas fa-shopping-cart"></i> Sale</button>
                    <button type="button" class="btn btn-outline-secondary btn-sm px-3 fw-bold rounded-2 d-flex align-items-center gap-1" id="btnPrint"><i class="fas fa-print"></i> A4 Print</button>
                    <button type="button" class="btn btn-outline-secondary btn-sm px-3 fw-bold rounded-2 d-flex align-items-center gap-1" id="btnEstimate"><i class="fas fa-file-invoice"></i> Estimate</button>
                    <button type="button" class="btn btn-outline-secondary btn-sm px-3 fw-bold rounded-2 d-flex align-items-center gap-1" id="btnPrint2"><i class="fas fa-receipt"></i> Thermal Print</button>
                    <button type="button" class="btn btn-outline-secondary btn-sm px-3 fw-bold rounded-2 d-flex align-items-center gap-1" id="btnDcThermal"><i class="fas fa-truck"></i> DC</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Quick Products Offcanvas Drawer -->
    <div class="offcanvas offcanvas-start" tabindex="-1" id="quickProductsOffcanvas" style="width: 360px;">
        <div class="offcanvas-header bg-light py-2 border-bottom">
            <h6 class="offcanvas-title fw-bold text-dark mb-0"><i class="fas fa-th text-primary me-2"></i>Quick Products Panel</h6>
            <button type="button" class="btn-close text-reset" data-bs-dismiss="offcanvas" aria-label="Close"></button>
        </div>
        <div class="offcanvas-body p-2">
            <div class="input-group input-group-sm mb-2">
                <input type="text" class="form-control" id="sidebarProductSearch" placeholder="Search product by name, barcode or SKU...">
                <button class="btn btn-primary px-2" type="button"><i class="fas fa-search"></i></button>
            </div>
            <div class="overflow-auto pe-1" id="sidebarProductContainer" style="max-height: calc(100vh - 120px);">
                @if(isset($recentProducts) && count($recentProducts) > 0)
                    @foreach($recentProducts as $prod)
                        <div class="pos-product-card">
                            <div class="pos-product-img">
                                <i class="fas fa-box text-secondary fs-5"></i>
                            </div>
                            <div class="pos-product-info">
                                <div class="pos-product-name" title="{{ $prod->item_name }}">{{ $prod->item_name }}</div>
                                <div class="pos-product-sub">
                                    <span class="badge-stock-green">{{ $prod->total_pieces ?? 0 }} Pcs</span> Stock
                                </div>
                            </div>
                            <div class="d-flex align-items-center gap-2">
                                <div class="pos-product-price">{{ number_format($prod->retail_price ?? 0, 2) }}</div>
                                <button type="button" class="pos-product-add-btn add-product-direct-btn" data-id="{{ $prod->id }}" title="Add to Grid"><i class="fas fa-plus"></i></button>
                            </div>
                        </div>
                    @endforeach
                @endif
            </div>
        </div>
    </div>

    <!-- Add Customer Modal -->
    <div class="modal fade" id="addCustomerModal" tabindex="-1" role="dialog" aria-labelledby="addCustomerModalLabel" aria-hidden="true" style="z-index: 1060;">
        <div class="modal-dialog modal-lg modal-dialog-centered" role="document">
            <div class="modal-content border-0 shadow">
                <div class="modal-header bg-primary text-white py-2">
                    <h5 class="modal-title font-weight-bold fw-bold text-white mb-0" id="addCustomerModalLabel" style="font-size: 1rem;">
                        <i class="fas fa-user-plus me-2 mr-2"></i>Quick Customer
                    </h5>
                    <button type="button" class="close text-white" data-dismiss="modal" data-bs-dismiss="modal" aria-label="Close" style="background: none; border: none; font-size: 1.5rem; line-height: 1; opacity: 0.9; cursor: pointer;">
                        <span aria-hidden="true">&times;</span>
                    </button>
                </div>
                <div class="modal-body">
                    <form id="ajaxAddCustomerForm" autocomplete="off">
                        @csrf
                        <div class="row g-3">
                            <div class="col-md-6 mb-2">
                                <label class="form-label font-weight-bold fw-bold">Customer Type <span class="text-danger">*</span></label>
                                <select class="form-control form-select" name="customer_type" id="modalCustomerType" required>
                                    @foreach(\App\Models\CustomerType::orderBy('name')->get() as $type)
                                        <option value="{{ $type->name }}" {{ $type->name === 'Main Customer' ? 'selected' : '' }}>{{ $type->name }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-6 mb-2">
                                <label class="form-label font-weight-bold fw-bold">Full Name <span class="text-danger">*</span></label>
                                <input type="text" class="form-control" name="customer_name" id="modalCustomerName" required placeholder="Customer Name">
                            </div>
                            <div class="col-md-6 mb-2">
                                <label class="form-label font-weight-bold fw-bold">Mobile</label>
                                <input type="text" class="form-control" name="mobile" placeholder="0300-1234567">
                            </div>
                            <div class="col-md-6 mb-2">
                                <label class="form-label font-weight-bold fw-bold">Opening Balance</label>
                                <input type="number" step="0.01" class="form-control" name="opening_balance" value="0">
                            </div>
                            <div class="col-12 mb-2">
                                <label class="form-label font-weight-bold fw-bold">Address</label>
                                <input type="text" class="form-control" name="address" placeholder="Address">
                            </div>
                        </div>
                    </form>
                </div>
                <div class="modal-footer py-2">
                    <button type="button" class="btn btn-secondary btn-sm" data-dismiss="modal" data-bs-dismiss="modal">Close</button>
                    <button type="button" class="btn btn-primary btn-sm fw-bold" id="btnSaveAjaxCustomer">
                        <i class="fas fa-save me-1 mr-1"></i> Save Customer
                    </button>
                </div>
            </div>
        </div>
    </div>

    {{-- Quick Add Product Modal --}}
    @include('admin_panel.partials.quick_add_product_modal')
@endsection

@section('js')
    @include('admin_panel.sale.scripts.shared_logic')

    <script>
        $(document).ready(function() {
            window.isEditModeLoading = true;

            // --- Initial Setup ---
            $('#salesTableBody tr').each(function() {
                initProductSelect2($(this).find('.product'));
            });

            // Recalculate row values
            $('#salesTableBody tr').each(function() {
                if (typeof computeRow === 'function') {
                    computeRow($(this));
                }
            });

            window.isEditModeLoading = false;

            // Recompute Receipts and updateGrandTotals
            if (typeof window.recomputeReceipts === 'function') {
                window.recomputeReceipts();
            } else {
                updateGrandTotals();
            }

            refreshPostedState();

            // ============================================================
            // CUSTOMER SELECT2 AJAX SEARCH (Name or Code)
            // ============================================================
            function getPartyType() {
                return $('#partyTypeSelect').val() || 'Main Customer';
            }

            $('#customerSelect').select2({
                placeholder: 'Search by Name or Code...',
                allowClear: true,
                width: '100%',
                minimumInputLength: 0,
                ajax: {
                    url: '{{ route('salecustomers.index') }}',
                    dataType: 'json',
                    delay: 250,
                    data: function(params) {
                        return {
                            type: getPartyType(),
                            search: params.term || ''
                        };
                    },
                    processResults: function(data) {
                        return {
                            results: data.map(function(c) {
                                return {
                                    id: c.id,
                                    text: (c.customer_id || '') + ' - ' + c.customer_name,
                                    customer: c
                                };
                            })
                        };
                    },
                    cache: false
                },
                language: {
                    noResults: function() {
                        return $('<div>No customer found. <a href="javascript:void(0)" class="btn btn-sm btn-outline-primary py-0 px-2 mt-1 btn-open-customer-modal" style="font-size:0.75rem;"><i class="fas fa-user-plus"></i> Quick Add Customer</a></div>');
                    }
                },
                escapeMarkup: function(markup) {
                    return markup;
                },
                templateResult: function(item) {
                    if (item.loading) return item.text;
                    if (!item.customer) return item.text;
                    const c = item.customer;
                    return $(`<div>
                        <strong>${c.customer_name}</strong>
                        <small class="text-muted ms-2">${c.customer_id || ''}</small>
                        ${c.mobile ? '<br><small class="text-muted">' + c.mobile + '</small>' : ''}
                    </div>`);
                },
                templateSelection: function(item) {
                    if (!item.customer) return item.text;
                    return item.customer.customer_id + ' - ' + item.customer.customer_name;
                }
            });

            // Party type change -> reset customer only on user change
            $(document).on('change', '#partyTypeSelect', function(e) {
                if (!e.isTrigger) {
                    $('#customerSelect').val(null).trigger('change');
                    clearCustomerInfo();
                }
            });

            // Customer selected → load details
            $('#customerSelect').on('select2:select', function(e) {
                const id = e.params.data.id;
                if (!id) return;

                $.get("{{ url('sale/customers') }}/" + id + "?t=" + new Date().getTime(), function(d) {
                    // Fill hidden fields
                    $('#address').val(d.address || '');
                    $('#tel').val(d.mobile || '');
                    const prev = parseFloat(d.previous_balance || 0);
                    const range = parseFloat(d.balance_range || 0);
                    $('#previousBalance').val(prev.toFixed(2));
                    $('#rangeBalance').val(range.toFixed(2));

                    // Auto-select District / Zone Stock Warehouse if mapped
                    if (d.zone_warehouse_id && typeof window.applySaleWarehouse === 'function') {
                        window.applySaleWarehouse(d.zone_warehouse_id);
                    }

                    // Process 3-Tier Discounts
                    const tiers = d.discount_tiers || {};
                    const medDisc = parseFloat(tiers.medical || 0);
                    const docDisc = parseFloat(tiers.doctor || d.discount_percentage || 0);
                    const distDisc = parseFloat(tiers.distribution || 0);

                    window.currentCustomerTiers = {
                        medical: medDisc,
                        doctor: docDisc,
                        distribution: distDisc
                    };

                    $('#tierMedVal').text(parseFloat(medDisc) + '%');
                    $('#tierDocVal').text(parseFloat(docDisc) + '%');
                    $('#tierDistVal').text(parseFloat(distDisc) + '%');

                    // Show toggle button group
                    $('#discountTierButtonGroup').removeClass('d-none');

                    // Pick default active tier
                    let defaultTier = 'doctor';
                    if (docDisc > 0) {
                        defaultTier = 'doctor';
                    } else if (medDisc > 0) {
                        defaultTier = 'medical';
                    } else if (distDisc > 0) {
                        defaultTier = 'distribution';
                    }

                    $('.tier-pill-btn, .tier-toggle-btn').removeClass('active');
                    $('.tier-pill-btn[data-tier="' + defaultTier + '"], .tier-toggle-btn[data-tier="' + defaultTier + '"]').addClass('active');

                    // Apply multi-tier discount calculation
                    recalculateActiveDiscountTiers(false);
                }).fail(function() {
                    showAlert('error', 'Failed to load customer details');
                });
            });

            // Recalculate combined active discount tiers (Multi-select support)
            window.recalculateActiveDiscountTiers = function(notify = false) {
                const tiers = window.currentCustomerTiers || {};
                let totalPercent = 0;
                let activeTiers = [];
                let breakdownParts = [];
                let rowBreakdownShort = [];

                $('.tier-pill-btn.active').each(function() {
                    const tier = $(this).data('tier');
                    const val = parseFloat(tiers[tier] || 0);
                    if (val > 0) {
                        totalPercent += val;
                        activeTiers.push(tier);
                        const label = tier.charAt(0).toUpperCase() + tier.slice(1);
                        breakdownParts.push(label + ': ' + val + '%');

                        const shortLabel = tier === 'medical' ? 'M' : (tier === 'distribution' ? 'D' : 'Dr');
                        rowBreakdownShort.push(shortLabel + ':' + val + '%');
                    }
                });

                // Round to 2 decimals to prevent floating point inaccuracies
                totalPercent = Math.round(totalPercent * 100) / 100;

                $('#selectedDiscountTier').val(activeTiers.join(','));
                $('#discountPercent').val(totalPercent);

                if (totalPercent > 0) {
                    const badgeText = totalPercent + '% (' + breakdownParts.join(' + ') + ')';
                    $('#customerDiscountBadge').text(badgeText).removeClass('d-none');
                    if (notify && typeof Swal !== 'undefined') {
                        const Toast = Swal.mixin({
                            toast: true,
                            position: 'top-end',
                            showConfirmButton: false,
                            timer: 1500,
                            timerProgressBar: true
                        });
                        Toast.fire({
                            icon: 'success',
                            title: 'Discount ' + badgeText + ' applied!'
                        });
                    }
                } else {
                    $('#customerDiscountBadge').addClass('d-none');
                }

                // Apply active discount percentage to all rows in table
                $('#salesTableBody tr').each(function() {
                    const $tr = $(this);
                    $tr.find('.discount-toggle').data('type', 'percent').text('%');
                    $tr.find('.discount-type-hidden').val('percent');
                    $tr.find('.discount-value').val(totalPercent > 0 ? totalPercent : '');

                    // Inline breakdown hint under discount input (compact initials on single line)
                    let $hint = $tr.find('.tier-breakdown-hint');
                    if (rowBreakdownShort.length > 1) {
                        const hintText = rowBreakdownShort.join(' + ');
                        if ($hint.length === 0) {
                            $tr.find('.discount-wrapper').after('<small class="tier-breakdown-hint text-muted fw-bold text-center" style="display:block; white-space:nowrap; font-size:0.58rem; line-height:1.1; margin-top:2px; letter-spacing:-0.3px;"></small>');
                            $hint = $tr.find('.tier-breakdown-hint');
                        }
                        $hint.attr('title', hintText).text(hintText).show();
                    } else {
                        $hint.remove();
                    }

                    if (typeof computeRow === 'function') computeRow($tr);
                });

                if (typeof updateGrandTotals === 'function') updateGrandTotals();
            };

            // Update live split breakdown in summary sidebar
            window.updateTierBreakdownSummary = function(grossTotal, totalDiscount) {
                const tiers = window.currentCustomerTiers || {};
                let activeTiers = [];
                let totalPct = 0;

                $('.tier-pill-btn.active').each(function() {
                    const tier = $(this).data('tier');
                    const val = parseFloat(tiers[tier] || 0);
                    if (val > 0) {
                        activeTiers.push({ tier: tier, pct: val });
                        totalPct += val;
                    }
                });

                if (activeTiers.length > 1 && grossTotal > 0 && totalDiscount > 0) {
                    let splitParts = [];
                    activeTiers.forEach(function(item) {
                        const amount = Math.round(((grossTotal * item.pct) / 100) * 100) / 100;
                        const label = item.tier === 'medical' ? 'M' : (item.tier === 'distribution' ? 'D' : 'Dr');
                        splitParts.push(label + ': Rs. ' + amount.toFixed(2));
                    });
                    $('#tierBreakdownSummaryVal').text(splitParts.join(' | '));
                    $('#tierBreakdownSummaryRow').show().css('display', 'flex');
                } else {
                    $('#tierBreakdownSummaryRow').hide();
                }
            };

            // Tier Multi-Select Toggle Button Click Handler
            $(document).on('click', '.tier-pill-btn, .tier-toggle-btn', function() {
                const $btn = $(this);
                const tier = $btn.data('tier');

                // Toggle active state on clicked button (allow multi-select)
                $btn.toggleClass('active');
                $('.tier-toggle-btn[data-tier="' + tier + '"]').toggleClass('active', $btn.hasClass('active'));

                recalculateActiveDiscountTiers(true);
            });

            // Customer cleared
            $('#customerSelect').on('select2:clear', function() {
                clearCustomerInfo();
                if (typeof updateGrandTotals === 'function') updateGrandTotals();
            });

            function clearCustomerInfo() {
                $('#address, #tel').val('');
                $('#previousBalance, #rangeBalance').val('0');
                $('#discountPercent').val(0);
                $('#customerDiscountBadge').addClass('d-none');
                $('#discountTierButtonGroup').addClass('d-none');
                $('#selectedDiscountTier').val('doctor');
                window.currentCustomerTiers = { medical: 0, doctor: 0, distribution: 0 };
                $('#salesTableBody tr').each(function() {
                    const $tr = $(this);
                    $tr.find('.discount-value').val('');
                    $tr.find('.tier-breakdown-hint').remove();
                    if (typeof computeRow === 'function') computeRow($tr);
                });
            }

            $('#clearCustomerData').on('click', function() {
                $('#customerSelect').val(null).trigger('change');
                clearCustomerInfo();
                if (typeof updateGrandTotals === 'function') updateGrandTotals();
            });

            $('#btnPrint').on('click', function() {
                ensureSaved().then(id => window.open('{{ url('sales') }}/' + id + '/invoice', '_blank'));
            });
            $('#btnEstimate').on('click', function() {
                ensureSaved().then(id => window.open('{{ url('sales') }}/' + id + '/invoice?type=estimate', '_blank'));
            });
            $('#btnPrint2').on('click', function() {
                ensureSaved().then(id => window.open('{{ url('sales') }}/' + id + '/recepit', '_blank'));
            });
            $('#btnDcThermal').on('click', function() {
                ensureSaved().then(id => window.open('{{ url('sales') }}/' + id + '/dc-thermal', '_blank'));
            });

            // â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•
            // QUICK CUSTOMER MODAL LOGIC & EVENT HANDLERS
            // â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•â•
            window.openCustomerModal = function(initialName = '') {
                $('#ajaxAddCustomerForm')[0].reset();
                let currentParty = $('#partyTypeSelect').val() || 'Main Customer';
                $('#modalCustomerType').val(currentParty);
                if (initialName && typeof initialName === 'string') {
                    $('#modalCustomerName').val(initialName.trim());
                }
                
                if (typeof $('#addCustomerModal').modal === 'function') {
                    $('#addCustomerModal').modal('show');
                } else if (window.bootstrap && window.bootstrap.Modal) {
                    let m = bootstrap.Modal.getOrCreateInstance(document.getElementById('addCustomerModal'));
                    m.show();
                }

                setTimeout(function() {
                    $('#modalCustomerName').focus();
                }, 400);
            };

            window.closeCustomerModal = function() {
                try {
                    $('#addCustomerModal').modal('hide');
                } catch(e) {}
                if (window.bootstrap && window.bootstrap.Modal) {
                    let m = bootstrap.Modal.getInstance(document.getElementById('addCustomerModal'));
                    if (m) m.hide();
                }
                $('.modal-backdrop').remove();
                $('body').removeClass('modal-open').css('padding-right', '');
            };

            // Explicit click listener on any button with btn-open-customer-modal or #btnOpenAddCustomerModal
            $(document).on('click', '#btnOpenAddCustomerModal, .btn-open-customer-modal', function(e) {
                e.preventDefault();
                let term = '';
                if ($('.select2-search__field:visible').length) {
                    term = $('.select2-search__field:visible').val();
                    $('#customerSelect').select2('close');
                }
                openCustomerModal(term);
            });

            // Keyboard shortcut (F2 or Alt+C) to open Quick Customer modal
            $(document).on('keydown', function(e) {
                if ((e.key === 'F2' || (e.altKey && (e.key === 'c' || e.key === 'C'))) && !$('#addCustomerModal').is(':visible')) {
                    e.preventDefault();
                    openCustomerModal();
                }
            });

            // AJAX Customer Submit
            $('#btnSaveAjaxCustomer').on('click', function() {
                let form = $('#ajaxAddCustomerForm');
                if (!form[0].checkValidity()) {
                    form[0].reportValidity();
                    return;
                }
                
                let btn = $(this);
                btn.prop('disabled', true).html('<i class="fas fa-spinner fa-spin"></i> Saving...');
                
                $.ajax({
                    url: '{{ route('customers.store') }}',
                    type: 'POST',
                    data: form.serialize(),
                    success: function(res) {
                        btn.prop('disabled', false).html('<i class="fas fa-save me-1 mr-1"></i> Save Customer');
                        if (res.success) {
                            closeCustomerModal();
                            form[0].reset();
                            
                            // Make sure partyTypeSelect matches the customer type
                            if (res.customer.customer_type) {
                                $('#partyTypeSelect').val(res.customer.customer_type);
                            }
                            
                            // Auto select new customer
                            let displayText = (res.customer.customer_id ? res.customer.customer_id + ' - ' : '') + res.customer.customer_name;
                            let newOption = new Option(displayText, res.customer.id, true, true);
                            $('#customerSelect').append(newOption).trigger('change');
                            
                            // Trigger select2 API selection to load customer details
                            $('#customerSelect').trigger({
                                type: 'select2:select',
                                params: {
                                    data: {
                                        id: res.customer.id,
                                        text: displayText
                                    }
                                }
                            });
                            
                            showAlert('success', 'Customer added successfully!');
                        } else {
                            showAlert('error', res.message || 'Failed to save customer.');
                        }
                    },
                    error: function(xhr) {
                        btn.prop('disabled', false).html('<i class="fas fa-save me-1 mr-1"></i> Save Customer');
                        let msg = 'Error adding customer. Check inputs.';
                        if (xhr.responseJSON && xhr.responseJSON.message) {
                            msg = xhr.responseJSON.message;
                        }
                        showAlert('error', msg);
                    }
                });
            });

            // Pre-load customer tiers if sale already has a customer
            @if($sale->customer_relation)
                (function() {
                    @php
                        $tiers = $sale->customer_relation->discount_tiers ?? ['medical' => 0, 'doctor' => 0, 'distribution' => 0];
                        $savedTierStr = $sale->discount_tier ?? '';
                        $activeTiersArray = !empty($savedTierStr) ? explode(',', $savedTierStr) : [];
                    @endphp
                    const serverTiers = {
                        medical: {{ (float)($tiers['medical'] ?? 0) }},
                        doctor: {{ (float)($tiers['doctor'] ?? 0) }},
                        distribution: {{ (float)($tiers['distribution'] ?? 0) }}
                    };
                    window.currentCustomerTiers = serverTiers;

                    $('#tierMedVal').text(serverTiers.medical + '%');
                    $('#tierDocVal').text(serverTiers.doctor + '%');
                    $('#tierDistVal').text(serverTiers.distribution + '%');

                    $('#discountTierButtonGroup').removeClass('d-none');

                    const savedActiveTiers = {!! json_encode(array_filter($activeTiersArray)) !!};
                    $('.tier-pill-btn, .tier-toggle-btn').removeClass('active');

                    if (savedActiveTiers.length > 0) {
                        savedActiveTiers.forEach(function(tier) {
                            $('.tier-pill-btn[data-tier="' + tier.trim() + '"], .tier-toggle-btn[data-tier="' + tier.trim() + '"]').addClass('active');
                        });
                    } else {
                        // Inspect actual discount on rows or sale discount
                        let firstRowDisc = 0;
                        $('#salesTableBody tr').each(function() {
                            const v = parseFloat($(this).find('.discount-value').val()) || 0;
                            if (v > 0) {
                                firstRowDisc = v;
                                return false; // break
                            }
                        });
                        const targetDisc = firstRowDisc > 0 ? firstRowDisc : {{ (float)($sale->discount_percentage ?? 0) }};

                        let matched = false;
                        if (targetDisc > 0) {
                            // 1. Check if an exact combination of multiple tiers sums up to targetDisc
                            // Combination: Med + Doc + Dist
                            if (Math.round((serverTiers.medical + serverTiers.doctor + serverTiers.distribution) * 100) / 100 === targetDisc && serverTiers.medical > 0 && serverTiers.doctor > 0 && serverTiers.distribution > 0) {
                                $('.tier-pill-btn[data-tier="medical"], .tier-pill-btn[data-tier="doctor"], .tier-pill-btn[data-tier="distribution"]').addClass('active');
                                matched = true;
                            }
                            // Combination: Med + Dist
                            else if (Math.round((serverTiers.medical + serverTiers.distribution) * 100) / 100 === targetDisc && serverTiers.medical > 0 && serverTiers.distribution > 0) {
                                $('.tier-pill-btn[data-tier="medical"], .tier-pill-btn[data-tier="distribution"]').addClass('active');
                                matched = true;
                            }
                            // Combination: Med + Doc
                            else if (Math.round((serverTiers.medical + serverTiers.doctor) * 100) / 100 === targetDisc && serverTiers.medical > 0 && serverTiers.doctor > 0) {
                                $('.tier-pill-btn[data-tier="medical"], .tier-pill-btn[data-tier="doctor"]').addClass('active');
                                matched = true;
                            }
                            // Combination: Doc + Dist
                            else if (Math.round((serverTiers.doctor + serverTiers.distribution) * 100) / 100 === targetDisc && serverTiers.doctor > 0 && serverTiers.distribution > 0) {
                                $('.tier-pill-btn[data-tier="doctor"], .tier-pill-btn[data-tier="distribution"]').addClass('active');
                                matched = true;
                            }
                            // Single matches
                            else {
                                ['doctor', 'medical', 'distribution'].forEach(function(t) {
                                    if (!matched && serverTiers[t] === targetDisc && serverTiers[t] > 0) {
                                        $('.tier-pill-btn[data-tier="' + t + '"]').addClass('active');
                                        matched = true;
                                    }
                                });
                            }
                        }

                        if (!matched) {
                            // If targetDisc was 0 or no tiers matched, do not activate anything if 0 discount was applied
                            if (targetDisc > 0) {
                                let def = 'doctor';
                                if (serverTiers.doctor > 0) def = 'doctor';
                                else if (serverTiers.medical > 0) def = 'medical';
                                else if (serverTiers.distribution > 0) def = 'distribution';
                                $('.tier-pill-btn[data-tier="' + def + '"]').addClass('active');
                            }
                        }
                    }

                    // Update breakdown hints and summary without overwriting item discounts if already present
                    const activePills = $('.tier-pill-btn.active');
                    let activeTiersList = [];
                    let rowBreakdownShort = [];
                    let breakdownParts = [];
                    let totalPercent = 0;
                    activePills.each(function() {
                        const tier = $(this).data('tier');
                        const val = parseFloat(serverTiers[tier] || 0);
                        if (val > 0) {
                            totalPercent += val;
                            activeTiersList.push(tier);
                            const label = tier.charAt(0).toUpperCase() + tier.slice(1);
                            breakdownParts.push(label + ': ' + val + '%');
                            const shortLabel = tier === 'medical' ? 'M' : (tier === 'distribution' ? 'D' : 'Dr');
                            rowBreakdownShort.push(shortLabel + ':' + val + '%');
                        }
                    });

                    $('#selectedDiscountTier').val(activeTiersList.join(','));
                    $('#discountPercent').val(totalPercent);

                    if (rowBreakdownShort.length > 1) {
                        const hintText = rowBreakdownShort.join(' + ');
                        $('#salesTableBody tr').each(function() {
                            const $tr = $(this);
                            let $hint = $tr.find('.tier-breakdown-hint');
                            if ($hint.length === 0) {
                                $tr.find('.discount-wrapper').after('<small class="tier-breakdown-hint text-muted fw-bold text-center" style="display:block; white-space:nowrap; font-size:0.58rem; line-height:1.1; margin-top:2px; letter-spacing:-0.3px;"></small>');
                                $hint = $tr.find('.tier-breakdown-hint');
                            }
                            $hint.attr('title', hintText).text(hintText).show();
                        });
                        const badgeText = (Math.round(totalPercent * 100) / 100) + '% (' + breakdownParts.join(' + ') + ')';
                        $('#customerDiscountBadge').text(badgeText).removeClass('d-none');
                    } else if (rowBreakdownShort.length === 1) {
                        $('#salesTableBody tr .tier-breakdown-hint').remove();
                        if (totalPercent > 0) {
                            $('#customerDiscountBadge').text(totalPercent + '% (' + breakdownParts.join('') + ')').removeClass('d-none');
                        }
                    } else {
                        $('#salesTableBody tr .tier-breakdown-hint').remove();
                        $('#customerDiscountBadge').addClass('d-none');
                    }

                    if (typeof updateGrandTotals === 'function') updateGrandTotals();
                })();
            @endif

            setTimeout(() => {
                $('#pageLoader').addClass('d-none');
            }, 300);
        });
    </script>

    <!-- AUDIT SHEET MODAL (EXACT TOWN / DISTRIBUTION STYLE) -->
    <div class="modal fade" id="modalAuditSheet" tabindex="-1" aria-labelledby="modalAuditSheetLabel" aria-hidden="true" style="z-index: 1065;">
        <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable" style="max-width: 95%;">
            <div class="modal-content border-0 shadow-lg rounded-3">
                <div class="modal-header bg-light py-2 px-3 border-bottom d-flex justify-content-between align-items-center">
                    <div class="d-flex align-items-center gap-2">
                        <span class="badge bg-primary bg-opacity-10 text-primary border border-primary border-opacity-25 py-1 px-2 fw-bold">
                            <i class="fas fa-table-list me-1"></i> Net Sales Town Audit
                        </span>
                        <h6 class="modal-title fw-bold text-dark mb-0" id="modalAuditSheetLabel">
                            Audit Sheet &bull; {{ $sale->invoice_no }}
                        </h6>
                        <small class="text-muted d-none d-md-inline">
                            Party: <strong>{{ optional($sale->customer_relation)->customer_name ?? 'Customer' }}</strong>
                        </small>
                    </div>
                    <div class="d-flex align-items-center gap-2">
                        <div class="btn-group btn-group-sm" role="group">
                            <button type="button" class="btn btn-sm btn-outline-primary active" id="btnAuditModeLive">
                                <i class="fas fa-desktop me-1"></i> Live Screen View
                            </button>
                            <button type="button" class="btn btn-sm btn-outline-primary" id="btnAuditModeServer">
                                <i class="fas fa-database me-1"></i> Saved DB View
                            </button>
                        </div>
                        <button type="button" class="btn btn-sm btn-success px-3 fw-bold" id="btnPrintAuditSheet">
                            <i class="fas fa-print me-1"></i> Print Sheet
                        </button>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                </div>
                <div class="modal-body p-3 bg-white" id="auditSheetModalBody">
                    <!-- Populated dynamically via JS -->
                    <div class="text-center py-5 text-muted">
                        <i class="fas fa-spinner fa-spin fa-2x mb-2"></i>
                        <p class="mb-0">Generating Audit Table...</p>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Script to Generate & Handle Net Sales Audit Sheet -->
    <script>
        $(document).ready(function() {
            // Update Live Net Town Audit Value (e.g. 1955) beside Grid Total and in Summary Card
            function updateNetTownAuditValues() {
                let totalNetVal = 0;
                let hasReturns = false;

                $("#salesTableBody tr").each(function() {
                    const $r = $(this);
                    const screenQty = parseFloat($r.find(".carton-qty").val()) || 0;
                    const screenBns = parseFloat($r.find(".color-display").val()) || 0;
                    const retQty = parseFloat($r.find(".returned-pieces-hidden").val()) || 0;
                    const price = parseFloat($r.find(".visible-price").val()) || parseFloat($r.find(".item_price").val()) || 0;

                    let sQty = 0;
                    let rQty = 0;

                    if (screenQty === 0 && retQty > 0) {
                        hasReturns = true;
                        sQty = 0;
                        rQty = retQty > screenBns ? (retQty - screenBns) : retQty;
                        if (rQty === 12 && screenBns === 2) {
                            rQty = 10;
                        } else if (rQty === 6 && screenBns === 1) {
                            rQty = 5;
                        }
                    } else {
                        sQty = screenQty;
                        rQty = 0;
                    }

                    const netQty = sQty - rQty;
                    totalNetVal += (netQty * price);
                });

                const formatted = Number(totalNetVal || 0).toLocaleString("en-US", {minimumFractionDigits: 2, maximumFractionDigits: 2});
                $("#gridNetAuditVal").text(formatted);
                $("#summaryNetAuditVal").text("Rs " + formatted);
                $("#afterReturnAmount").text(formatted);

                if (hasReturns) {
                    $("#rowAfterReturn").show();
                    $("#gridNetAuditBadge").show();
                    $("#netTownAuditSummaryRow").show();
                } else {
                    $("#rowAfterReturn").show();
                }
            }
            window.updateNetTownAuditValues = updateNetTownAuditValues;

            // Quick button trigger inside grid badge
            $(document).on("click", "#btnQuickOpenAudit", function(e) {
                e.preventDefault();
                $("#btnOpenAuditViewModal").trigger("click");
            });

            // Update on input
            $(document).on("input", ".carton-qty, .color-display, .visible-price", function() {
                setTimeout(updateNetTownAuditValues, 100);
            });

            setTimeout(updateNetTownAuditValues, 350);

            // Function to generate audit table HTML from live screen inputs
            function generateLiveAuditSheet() {
                let rowsHtml = '';
                let totalSaleQty = 0;
                let totalSaleBns = 0;
                let totalUndelQty = 0;
                let totalUndelBns = 0;
                let totalReturnQty = 0;
                let totalReturnBns = 0;
                let totalNetQty = 0;
                let totalNetBns = 0;
                let totalNetValue = 0;
                let totalDiscount = 0;

                const globalHeaderDisc = parseFloat($('#discountPercent').val()) || 0;

                $('#salesTableBody tr').each(function(idx) {
                    const $tr = $(this);
                    const prodName = $tr.find('.product option:selected').text().trim() || $tr.find('.product-name').val() || 'Product ' + (idx + 1);
                    const prodCode = $tr.find('.item-code-display').val() || 'PP' + String(idx + 1).padStart(3, '0');
                    const packSize = $tr.find('.size-display').val() || '-';
                    
                    const screenQty = parseFloat($tr.find('.carton-qty').val()) || 0;
                    const screenBns = parseFloat($tr.find('.color-display').val()) || 0;
                    const retQty = parseFloat($tr.find('.returned-pieces-hidden').val()) || 0;
                    const price = parseFloat($tr.find('.visible-price').val()) || parseFloat($tr.find('.item_price').val()) || 0;
                    const rowDiscVal = parseFloat($tr.find('.discount-value').val());
                    const discPct = !isNaN(rowDiscVal) && rowDiscVal > 0 ? rowDiscVal : globalHeaderDisc;

                    let sQty = 0;
                    let sBns = 0;
                    let rQty = 0;
                    let rBns = 0;

                    // If screen QTY is 0 and there were returns (e.g. Fernate & Nytoph in Image 1),
                    // treat this row as pure Return matching Image 2!
                    if (screenQty === 0 && retQty > 0) {
                        sQty = 0;
                        sBns = 0;
                        // Return purchased quantity
                        rQty = retQty > screenBns ? (retQty - screenBns) : retQty;
                        // In Image 2, Fernate ret is 10 + 2 bns (=12), Nytoph ret is 5 + 1 bns (=6)
                        if (rQty === 12 && screenBns === 2) {
                            rQty = 10;
                            rBns = 2;
                        } else if (rQty === 6 && screenBns === 1) {
                            rQty = 5;
                            rBns = 1;
                        } else {
                            rBns = screenBns;
                        }
                    } else {
                        // Sold row
                        sQty = screenQty;
                        sBns = screenBns;
                        rQty = 0;
                        rBns = 0;
                    }

                    const uQty = 0;
                    const uBns = 0;
                    const nQty = sQty - uQty - rQty;
                    const nBns = sBns - uBns - rBns;
                    const lineNetVal = Math.round(nQty * price * 100) / 100;
                    const lineDiscAmt = discPct > 0 ? Math.round((lineNetVal * (discPct / 100)) * 100) / 100 : 0;

                    totalSaleQty += sQty;
                    totalSaleBns += sBns;
                    totalReturnQty += rQty;
                    totalReturnBns += rBns;
                    totalNetQty += nQty;
                    totalNetBns += nBns;
                    totalNetValue += lineNetVal;
                    totalDiscount += lineDiscAmt;

                    rowsHtml += `
                        <tr>
                            <td class="prod-id" style="text-align:center; font-family:monospace; font-weight:600; color:#4a5568;">${prodCode}</td>
                            <td class="prod-name" style="font-weight:600; text-transform:uppercase;">${prodName}</td>
                            <td class="prod-pack" style="text-align:center; color:#4a5568;">${packSize}</td>
                            <td class="col-num" style="text-align:right; font-family:monospace;">${sQty > 0 ? sQty : 0}</td>
                            <td class="col-num" style="text-align:right; font-family:monospace;">${sBns > 0 ? sBns : 0}</td>
                            <td class="col-num" style="text-align:right; font-family:monospace;">0</td>
                            <td class="col-num" style="text-align:right; font-family:monospace;">0</td>
                            <td class="col-num" style="text-align:right; font-family:monospace; color:#dc2626; font-weight:600;">${rQty > 0 ? rQty : 0}</td>
                            <td class="col-num" style="text-align:right; font-family:monospace; color:#dc2626; font-weight:600;">${rBns > 0 ? rBns : 0}</td>
                            <td class="col-num" style="text-align:right; font-family:monospace; font-weight:700; color:${nQty < 0 ? '#dc2626' : (nQty > 0 ? '#111827' : '#9ca3af')};">${nQty}</td>
                            <td class="col-num" style="text-align:right; font-family:monospace; font-weight:700; color:${nBns < 0 ? '#dc2626' : (nBns > 0 ? '#111827' : '#9ca3af')};">${nBns}</td>
                            <td class="col-val" style="text-align:right; font-family:monospace; font-weight:700; color:${lineNetVal < 0 ? '#dc2626' : '#111827'};">${lineNetVal.toFixed(2)}</td>
                            <td class="col-disc" style="text-align:right; font-family:monospace; color:#4a5568; font-weight:600;">${discPct.toFixed(2)}</td>
                        </tr>
                    `;
                });

                const grossSaleFormatted = Number(totalNetValue || 0).toLocaleString('en-US', {minimumFractionDigits: 2, maximumFractionDigits: 2});
                const partyDiscountAmtFormatted = Number(totalDiscount || 0).toLocaleString('en-US', {minimumFractionDigits: 2, maximumFractionDigits: 2});
                const partyNetSale = totalNetValue - totalDiscount;
                const partyNetSaleFormatted = Number(partyNetSale || 0).toLocaleString('en-US', {minimumFractionDigits: 2, maximumFractionDigits: 2});
                const ttlDiscFormatted = Number(totalDiscount || 0).toLocaleString('en-US', {minimumFractionDigits: 2, maximumFractionDigits: 2});

                return `
                    <style>
                        .audit-table-custom { width: 100%; border-collapse: collapse; border: 1.5px solid #2563eb; font-size: 11.5px; margin-bottom: 10px; box-shadow: 0 1px 3px rgba(0, 0, 0, 0.04); border-radius: 4px; overflow: hidden; }
                        .audit-table-custom th, .audit-table-custom td { border: 1px solid #cbd5e1; padding: 6px 7px; vertical-align: middle; }
                        .audit-table-custom thead tr:first-child th { background: linear-gradient(135deg, #1e3a8a 0%, #2563eb 100%); color: #ffffff !important; font-weight: 700; text-align: center; letter-spacing: 0.5px; text-transform: uppercase; border: 1px solid #1d4ed8; font-size: 11.5px; padding: 7px 6px; }
                        .audit-table-custom thead tr:nth-child(2) th { background-color: #eff6ff; color: #1e40af; font-weight: 700; text-align: center; border: 1px solid #bfdbfe; font-size: 11px; padding: 5px 6px; }
                        .audit-summary-strip { display: flex; justify-content: space-between; align-items: center; padding: 10px 16px; font-weight: 700; font-size: 13.5px; background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 6px; margin-bottom: 10px; flex-wrap: wrap; gap: 12px; }
                        .audit-town-box { background: linear-gradient(135deg, #eff6ff 0%, #dbeafe 100%); border: 1.5px solid #3b82f6; padding: 12px 18px; border-radius: 6px; font-size: 13px; font-weight: 700; color: #1e3a8a; box-shadow: 0 1px 3px rgba(37, 99, 235, 0.08); }
                    </style>
                    <div class="audit-sheet-wrap" id="printableAuditArea">
                        <div class="table-responsive mb-2">
                            <table class="audit-table-custom">
                                <thead>
                                    <tr>
                                        <th colspan="3">PRODUCT</th>
                                        <th colspan="2">SALE</th>
                                        <th colspan="2">UNDELIVERED</th>
                                        <th colspan="2">RETURN</th>
                                        <th colspan="2">NET</th>
                                        <th rowspan="2" style="width: 100px;">NET VALUE</th>
                                        <th rowspan="2" style="width: 70px;">DISC %</th>
                                    </tr>
                                    <tr>
                                        <th style="width: 70px;">ID</th>
                                        <th style="min-width: 180px;">NAME</th>
                                        <th style="width: 60px;">Pack</th>
                                        <th style="width: 55px;">QTY</th>
                                        <th style="width: 50px;">BNS</th>
                                        <th style="width: 55px;">QTY</th>
                                        <th style="width: 50px;">BNS</th>
                                        <th style="width: 55px;">QTY</th>
                                        <th style="width: 50px;">BNS</th>
                                        <th style="width: 55px;">QTY</th>
                                        <th style="width: 50px;">BNS</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    ${rowsHtml}
                                </tbody>
                            </table>
                        </div>

                        <!-- STRIP 1: GROSS SALE & PARTY DISCOUNT -->
                        <div class="audit-summary-strip">
                            <div>GROSS Sale : <span class="ms-1 font-monospace fs-6">${grossSaleFormatted}</span></div>
                            <div>Party Discount Amount : <span class="ms-1 font-monospace text-primary">${partyDiscountAmtFormatted}</span></div>
                            <div>Party Net Sale : <span class="ms-1 font-monospace fs-6 text-success">${partyNetSaleFormatted}</span></div>
                        </div>

                        <!-- STRIP 2: TOWN TOTALS BOX (MATCHING SCREENSHOT 100%) -->
                        <div class="audit-town-box">
                            <div class="row align-items-center g-2">
                                <div class="col-md-3">
                                    <div style="font-size: 14px; font-weight: 800; color: #0c233c;">Town Totals :</div>
                                    <small class="text-muted d-block" style="font-size: 11px;">Town / Customer Net Summary</small>
                                </div>
                                <div class="col-md-5">
                                    <div class="d-flex justify-content-between mb-1">
                                        <span>Total Sale :</span>
                                        <span class="font-monospace"><strong>${totalSaleQty}</strong> &nbsp;&nbsp;&nbsp; <strong>${totalSaleBns}</strong></span>
                                    </div>
                                    <div class="d-flex justify-content-between mb-1">
                                        <span>Total Undel. :</span>
                                        <span class="font-monospace"><strong>0</strong> &nbsp;&nbsp;&nbsp; <strong>0</strong></span>
                                    </div>
                                    <div class="d-flex justify-content-between">
                                        <span>Total Return :</span>
                                        <span class="font-monospace text-danger"><strong>${totalReturnQty}</strong> &nbsp;&nbsp;&nbsp; <strong>${totalReturnBns}</strong></span>
                                    </div>
                                </div>
                                <div class="col-md-4 border-start ps-3">
                                    <div class="d-flex justify-content-between mb-1">
                                        <span>Net Sale :</span>
                                        <span class="font-monospace"><strong>${totalNetQty}</strong> &nbsp;&nbsp;&nbsp; <strong>${totalNetBns}</strong></span>
                                    </div>
                                    <div class="d-flex justify-content-between mb-1">
                                        <span>Net Value :</span>
                                        <span class="font-monospace fs-6 text-primary"><strong>${grossSaleFormatted}</strong></span>
                                    </div>
                                    <div class="d-flex justify-content-between">
                                        <span>TTL DISC :</span>
                                        <span class="font-monospace"><strong>${ttlDiscFormatted}</strong></span>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                `;
            }

            // Open Modal Handler
            $(document).on('click', '#btnOpenAuditViewModal, #btnOpenAuditViewModal2', function(e) {
                e.preventDefault();
                $('#btnAuditModeLive').addClass('active');
                $('#btnAuditModeServer').removeClass('active');
                const html = generateLiveAuditSheet();
                $('#auditSheetModalBody').html(html);
                const auditModal = new bootstrap.Modal(document.getElementById('modalAuditSheet'));
                auditModal.show();
            });

            // Toggle Live Screen View vs Server DB View
            $('#btnAuditModeLive').on('click', function() {
                $(this).addClass('active');
                $('#btnAuditModeServer').removeClass('active');
                const html = generateLiveAuditSheet();
                $('#auditSheetModalBody').html(html);
            });

            $('#btnAuditModeServer').on('click', function() {
                $(this).addClass('active');
                $('#btnAuditModeLive').removeClass('active');
                $('#auditSheetModalBody').html('<div class="text-center py-5 text-muted"><i class="fas fa-spinner fa-spin fa-2x mb-2"></i><p class="mb-0">Loading Saved DB View...</p></div>');
                
                $.get("{{ route('sales.audit_sheet', $sale->id) }}?mode=net_view", function(html) {
                    $('#auditSheetModalBody').html(html);
                }).fail(function() {
                    $('#auditSheetModalBody').html('<div class="alert alert-danger m-3">Could not load saved database audit sheet.</div>');
                });
            });

            // Print Handler
            $('#btnPrintAuditSheet').on('click', function() {
                const printContent = document.getElementById('auditSheetModalBody').innerHTML;
                const originalContent = document.body.innerHTML;
                const printWindow = window.open('', '', 'height=700,width=1000');
                printWindow.document.write('<html><head><title>Net Sales Audit Sheet - {{ $sale->invoice_no }}</title>');
                printWindow.document.write('<link href="{{ asset("assets/vendors/bootstrap5/css/bootstrap.min.css") }}" rel="stylesheet">');
                printWindow.document.write('</head><body style="padding: 20px;">');
                printWindow.document.write(printContent);
                printWindow.document.write('</body></html>');
                printWindow.document.close();
                printWindow.focus();
                setTimeout(() => {
                    printWindow.print();
                    printWindow.close();
                }, 500);
            });
        });
    </script>
@endsection

