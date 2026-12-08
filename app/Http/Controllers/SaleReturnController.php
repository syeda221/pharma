<?php

namespace App\Http\Controllers;

use App\Models\Sale;
use App\Models\SaleReturn;
use App\Models\SaleReturnItem;
use App\Models\Customer;
use App\Models\Warehouse;
use App\Models\Product;
use App\Models\WarehouseStock;
use App\Models\StockMovement;
use App\Models\Account;
use App\Models\CustomerLedger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

class SaleReturnController extends Controller
{

    /**
     * Show Standalone Direct Sale Return Form
     */
    public function showDirectReturnForm()
    {
        $customers = Customer::where("status", "active")
            ->orderBy("customer_name")
            ->get();
            
        $warehouses = Warehouse::all();
        
        $accounts = Account::whereHas("head", function($q) {
            $q->whereIn("name", ["Cash", "Bank"]);
        })->where("status", 1)->orderBy("title")->get();
        
        $products = Product::with(["brand", "unit"])
            ->where("is_active", true)
            ->orderBy("item_name")
            ->get();
            
        $productOptions = [];
        foreach ($products as $p) {
            $variants = [];
            if (!empty($p->color)) {
                $decoded = json_decode($p->color, true);
                if (is_array($decoded) && count($decoded) > 0) {
                    $variants = $decoded;
                }
            }
            if (empty($variants)) {
                $variants = [[
                    "name" => $p->item_name,
                    "size" => "-",
                    "color" => "-",
                    "sale_price" => (float)($p->retail_price ?? 0),
                    "wholesale_price" => (float)($p->wholesale_price ?? 0),
                    "purch_price" => (float)($p->purchase_price_per_piece ?? 0),
                    "conv_factor" => (float)($p->pieces_per_box ?: 1),
                    "unit" => $p->unit->name ?? "Pcs",
                    "barcode" => $p->barcode_path ?? ""
                ]];
            }
            foreach ($variants as $vIdx => $v) {
                $tpPrice = (float)($v["sale_price"] ?? ($v["price"] ?? 0));
                $vSize = $v["size"] ?? "-";
                $vUnit = $v["unit"] ?? ($p->unit->name ?? "Pcs");
                $label = $p->item_name . ($vSize !== "-" && $vSize ? " ({$vSize})" : "") . " [TP: Rs " . number_format($tpPrice, 2) . "]";
                $productOptions[] = [
                    "product_id" => $p->id,
                    "product_name" => $p->item_name,
                    "variant_index" => $vIdx,
                    "label" => $label,
                    "price" => $tpPrice,
                    "purch_price" => (float)($v["purch_price"] ?? ($p->purchase_price_per_piece ?? 0)),
                    "conv_factor" => (float)($v["conv_factor"] ?? ($p->pieces_per_box ?: 1)),
                    "size" => $vSize,
                    "unit" => $vUnit,
                    "color_payload" => base64_encode(json_encode($v))
                ];
            }
        }
        
        // Next Return Invoice
        $lastReturnId = SaleReturn::max("id") ?? 0;
        do {
            $lastReturnId++;
            $nextInvoice = "SR-" . str_pad($lastReturnId, 4, "0", STR_PAD_LEFT);
        } while (SaleReturn::where("return_invoice", $nextInvoice)->exists());

        $latestLockedDate = \App\Services\PeriodLockService::getLatestClosedDate('sales');
        $minReturnDate = $latestLockedDate ? \Carbon\Carbon::parse($latestLockedDate)->addDay()->format('Y-m-d') : null;

        return view("admin_panel.sale.sale_return.create_direct", compact(
            "customers", "warehouses", "accounts", "products", "productOptions", "nextInvoice", "minReturnDate"
        ));
    }

    public function showReturnForm($id)
    {
        $sale = Sale::with(['customer_relation', 'items.product.brand'])->findOrFail($id);
        $accounts = Account::whereHas('head', function($q) {
            $q->whereIn('name', ['Cash', 'Bank']);
        })->where('status', 1)->orderBy('title')->get();
        
        // Calculate already returned quantities
        $pastReturns = SaleReturn::where('sale_id', $id)
            ->with('items')
            ->get();
        
        $returnedQtyMap = [];
        foreach ($pastReturns as $sr) {
            foreach ($sr->items as $srItem) {
                if ($srItem->is_manual) {
                    $key = 'MANUAL_' . strtolower(trim($srItem->product_name));
                } else {
                    $key = $srItem->product_id . '_' . ($srItem->color ?? '');
                }
                if (!isset($returnedQtyMap[$key])) {
                    $returnedQtyMap[$key] = 0;
                }
                $returnedQtyMap[$key] += $srItem->qty;
            }
        }
        
        // Format sale items with complete product data
        $sale->items->each(function ($item) use ($returnedQtyMap) {
            $product = $item->product;
            if ($item->is_manual) {
                $key = 'MANUAL_' . strtolower(trim($item->product_name));
            } else {
                $key = $item->product_id . '_' . ($item->color ?? '');
            }
            $alreadyReturned = $returnedQtyMap[$key] ?? 0;
            
            // Extract variant information from sale item color field
            $variant = [];
            if (!empty($item->color)) {
                $b64Decoded = base64_decode($item->color, true);
                if ($b64Decoded !== false) {
                    $json = json_decode($b64Decoded, true);
                    if (is_array($json)) {
                        $variant = $json;
                    }
                }
                if (empty($variant)) {
                    $json = json_decode($item->color, true);
                    if (is_array($json)) {
                        $variant = $json;
                    }
                }
            }

            $sizeStr = $variant['size'] ?? ($variant['size_val'] ?? '-');
            $colorStr = $variant['color'] ?? ($variant['color_val'] ?? '-');

            $item->size_val = $sizeStr;
            $item->color_val = $colorStr;

            // Extract bonus quantity
            $bQty = (float)($item->bonus_qty ?? 0);
            if ($bQty <= 0 && is_array($variant) && !empty($variant['bonus']) && is_numeric($variant['bonus'])) {
                $bQty = (float)$variant['bonus'];
            }
            $item->bonus_val = $bQty > 0 ? (float)$bQty : ($variant['bonus'] ?? '-');
            $item->bonus_qty = $bQty;

            // Add product details
            $item->item_name = $product->product_name ?? $product->item_name ?? 'Unknown';
            $item->item_code = $product->product_code ?? $product->item_code ?? '';
            
            // Fix brand - get name from relationship
            if ($product->brand && is_object($product->brand)) {
                $item->brand = $product->brand->name ?? '';
            } else {
                $item->brand = $product->brand_name ?? '';
            }
            
            // Resolve live variant and accurate pieces_per_box
            $liveVariant = null;
            if ($product && !empty($product->color)) {
                $prodVariants = json_decode($product->color, true);
                if (is_array($prodVariants)) {
                    if (!empty($variant['barcode'])) {
                        $liveVariant = collect($prodVariants)->firstWhere('barcode', $variant['barcode']);
                    }
                    if (!$liveVariant && !empty($variant['name'])) {
                        $liveVariant = collect($prodVariants)->first(function($v) use ($variant) {
                            $n1 = strtolower(trim($v['name'] ?? ''));
                            $n2 = strtolower(trim($variant['name'] ?? ''));
                            return $n1 === $n2 || ($n1 && $n2 && (str_contains($n1, $n2) || str_contains($n2, $n1)));
                        });
                    }
                    if (!$liveVariant && !empty($variant['size']) && $variant['size'] !== '-') {
                        $liveVariant = collect($prodVariants)->first(function($v) use ($variant) {
                            $s1 = strtolower(trim($v['size'] ?? ''));
                            $s2 = strtolower(trim($variant['size'] ?? ''));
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
            } elseif (!empty($variant['conv_factor']) && (float)$variant['conv_factor'] > 0) {
                $ppb = (float)$variant['conv_factor'];
            } elseif (!empty($variant['pieces_per_box']) && (float)$variant['pieces_per_box'] > 0) {
                $ppb = (float)$variant['pieces_per_box'];
            } elseif (!empty($variant['size']) && is_numeric($variant['size']) && (float)$variant['size'] > 0) {
                $ppb = (float)$variant['size'];
            } elseif ($product && (float)$product->pieces_per_box > 0) {
                $ppb = (float)$product->pieces_per_box;
            } elseif (!empty($item->pieces_per_box) && (float)$item->pieces_per_box > 0) {
                $ppb = (float)$item->pieces_per_box;
            }

            if ($ppb <= 0) $ppb = 1;
            $item->pieces_per_box = $ppb;
            
            $item->size_mode = $product->size_mode ?? 'by_pieces';
            $item->pieces_per_m2 = $product->m2_of_box ?? 0;
            // Quantity calculations
            // $item->total_pieces includes bonus quantity ($bQty).
            // The purchased/sold quantity is total_pieces - bonus_qty.
            $totalPieces = (float)($item->total_pieces ?? 0);
            if ($totalPieces > 0) {
                $purchasedPieces = max(0, $totalPieces - $bQty);
            } else {
                $purchasedPieces = (float)($item->qty ?? 0);
                $totalPieces = $purchasedPieces + $bQty;
            }

            // Calculate remaining purchased pieces and remaining bonus pieces
            $remPurchased = max(0, $purchasedPieces - min($alreadyReturned, $purchasedPieces));
            $alreadyReturnedBonus = max(0, $alreadyReturned - $purchasedPieces);
            $remBonus = max(0, $bQty - $alreadyReturnedBonus);
            $maxReturnableTotal = max(0, $totalPieces - $alreadyReturned);

            $item->qty = $purchasedPieces;
            $item->purchased_qty = $purchasedPieces;
            $item->bonus_qty = $bQty;
            $item->total_physical_pieces = $totalPieces;
            $item->remaining_purchased = $remPurchased;
            $item->remaining_bonus = $remBonus;
            $item->original_qty = $purchasedPieces;
            $item->returned_qty = $alreadyReturned;
            $item->max_returnable = $maxReturnableTotal;
            
            // Pricing: use actual sale price (price_per_piece from POS/Sale), not product master price
            $item->price = (!empty($item->price_per_piece) && $item->price_per_piece > 0) 
                ? $item->price_per_piece 
                : ($item->price ?? $item->per_price ?? 0);
            // Discount calculations from sale item
            $discPercent = (float)($item->discount_percent ?? 0);
            $discAmount = (float)($item->discount_amount ?? 0);
            $purchasedQty = (float)($item->purchased_qty > 0 ? $item->purchased_qty : ($item->qty > 0 ? $item->qty : 1));

            $discountPerPiece = 0;
            if ($discPercent > 0) {
                $discountPerPiece = round(($item->price * $discPercent) / 100, 4);
            } elseif ($discAmount > 0 && $purchasedQty > 0) {
                $discountPerPiece = round($discAmount / $purchasedQty, 4);
            }

            $item->discount_percent = $discPercent;
            $item->discount_amount = $discAmount;
            $item->discount_per_piece = $discountPerPiece;
            $item->discount = $discountPerPiece;
        });
        
        $latestLockedDate = \App\Services\PeriodLockService::getLatestClosedDate('sales');
        $minReturnDate = $latestLockedDate ? \Carbon\Carbon::parse($latestLockedDate)->addDay()->format('Y-m-d') : null;

        return view('admin_panel.sale.sale_return.create', compact('sale', 'accounts', 'returnedQtyMap', 'minReturnDate'));
    }

    /**
     * Process the sale return
     */
    public function processSaleReturn(Request $request)
    {
        $validated = $request->validate([
            'sale_id' => 'nullable|exists:sales,id',
            'customer_id' => 'nullable',
            'warehouse_id' => 'required|exists:warehouses,id',
            'return_date' => 'required|date',
            'product_id' => 'required|array',
            'product_id.*' => 'required|exists:products,id',
            'color' => 'nullable|array',
            'qty' => 'required|array',
            'qty.*' => 'required|numeric|min:0',
            'price' => 'required|array',
            'price.*' => 'required|numeric|min:0',
            'item_disc' => 'nullable|array',
            'extra_discount' => 'nullable|numeric|min:0',
            'return_reason' => 'nullable|string',
            'payment_account_id' => 'nullable|array',
            'payment_amount' => 'nullable|array',
        ]);

        $returnDate = $validated['return_date'] ?? $request->input('return_date');
        if (\App\Services\PeriodLockService::isDateLocked($returnDate)) {
            return redirect()->back()->withInput()->with('error', 'Aap closed period (locked month) mein return create nahi kar sakte. Return date current open month ki select karein.');
        }

        DB::beginTransaction();

        try {
            // Generate Return Invoice Number
            $lastReturnId = SaleReturn::max('id') ?? 0;
            do {
                $lastReturnId++;
                $nextInvoice = 'SR-' . str_pad($lastReturnId, 4, '0', STR_PAD_LEFT);
            } while (SaleReturn::where('return_invoice', $nextInvoice)->exists());

            // Resolve Customer ID (fallback to Walking Customer if empty/null)
            $customerId = $validated['customer_id'] ?? null;
            if (!$customerId) {
                $walkingCustomer = \App\Models\Customer::where('customer_type', 'Walking Customer')->first();
                if ($walkingCustomer) {
                    $customerId = $walkingCustomer->id;
                } else {
                    $walkingCustomer = \App\Models\Customer::create([
                        'customer_id' => 'CUST-WALK',
                        'customer_name' => 'Walking Customer',
                        'customer_type' => 'Walking Customer',
                        'mobile' => '-',
                        'status' => 'active',
                        'opening_balance' => 0,
                    ]);
                    $customerId = $walkingCustomer->id;
                }
            }

            // Validate that at least one item has return quantity > 0
            $hasItems = false;
            foreach ($request->product_id as $idx => $productId) {
                $qVal = (float) ($request->qty[$idx] ?? 0);
                $bVal = (float) ($request->return_bonus[$idx] ?? 0);
                $bqVal = (float) ($request->billable_qty[$idx] ?? 0);
                if ($qVal > 0 || $bVal > 0 || $bqVal > 0) {
                    $hasItems = true;
                    break;
                }
            }
            if (!$hasItems) {
                throw new \Exception("Please enter a return quantity for at least one item.");
            }

            $saleId = !empty($validated['sale_id']) ? $validated['sale_id'] : ($request->input('sale_id') ?: null);
            // Create Sale Return Header
            $return = SaleReturn::create([
                'sale_id' => $saleId,
                'return_invoice' => $nextInvoice,
                'customer_id' => $customerId,
                'warehouse_id' => $validated['warehouse_id'] ?? $request->input('warehouse_id'),
                'return_date' => $validated['return_date'] ?? $request->input('return_date'),
                'remarks' => $request->input('return_reason'),
                'status' => 'posted',
            ]);

            $sale = $saleId ? Sale::find($saleId) : null;
            $now = Carbon::now();
            $movements = [];
            $grossSubtotal = 0;
            $subtotal = 0;
            $totalItemDiscount = 0;

            // Process Each Return Item
            foreach ($request->product_id as $idx => $productId) {
                $qty = (float) ($request->qty[$idx] ?? 0);
                $bonusReturnQty = isset($request->return_bonus[$idx]) && is_numeric($request->return_bonus[$idx])
                    ? (float) $request->return_bonus[$idx]
                    : 0;

                if (!empty($saleId)) {
                    // Invoice-based Return (sale_id is present)
                    $billableQty = $qty;
                    if (isset($request->billable_qty[$idx]) && is_numeric($request->billable_qty[$idx])) {
                        $billableQty = (float) $request->billable_qty[$idx];
                    } elseif ($bonusReturnQty > 0) {
                        $billableQty = max(0, $qty - $bonusReturnQty);
                    }
                    if ($billableQty > $qty) {
                        $billableQty = $qty;
                    }
                    $bonusReturnQty = max(0, $qty - $billableQty);
                } else {
                    // Standalone Direct Return (sale_id is null)
                    if (isset($request->billable_qty[$idx]) && is_numeric($request->billable_qty[$idx])) {
                        $billableQty = (float) $request->billable_qty[$idx];
                        if ($qty < ($billableQty + $bonusReturnQty)) {
                            $qty = $billableQty + $bonusReturnQty;
                        }
                    } else {
                        // Fallback: if direct form sent qty as billed qty without separate billable_qty
                        $billableQty = $qty;
                        $qty = $billableQty + $bonusReturnQty;
                    }
                }

                if ($qty <= 0) continue;

                $price = (float) $request->price[$idx];
                $itemDisc = (float) ($request->item_disc[$idx] ?? 0);
                // Get product for PPB and size_mode calculation
                $product = Product::find($productId);
                $sizeMode = $product->size_mode ?? 'by_pieces';
                $ppm2 = $product->m2_of_box ?? 0;

                $rColor = $request->color[$idx] ?? null;
                $vData = [];
                if (!empty($rColor)) {
                    $b64 = base64_decode($rColor, true);
                    $vData = ($b64 !== false) ? json_decode($b64, true) : json_decode($rColor, true);
                    if (!is_array($vData)) $vData = [];
                }

                $liveVariant = null;
                if ($product && !empty($product->color)) {
                    $prodVariants = json_decode($product->color, true);
                    if (is_array($prodVariants)) {
                        if (!empty($vData['barcode'])) {
                            $liveVariant = collect($prodVariants)->firstWhere('barcode', $vData['barcode']);
                        }
                        if (!$liveVariant && !empty($vData['name'])) {
                            $liveVariant = collect($prodVariants)->first(function($v) use ($vData) {
                                $n1 = strtolower(trim($v['name'] ?? ''));
                                $n2 = strtolower(trim($vData['name'] ?? ''));
                                return $n1 === $n2 || ($n1 && $n2 && (str_contains($n1, $n2) || str_contains($n2, $n1)));
                            });
                        }
                        if (!$liveVariant && !empty($vData['size']) && $vData['size'] !== '-') {
                            $liveVariant = collect($prodVariants)->first(function($v) use ($vData) {
                                $s1 = strtolower(trim($v['size'] ?? ''));
                                $s2 = strtolower(trim($vData['size'] ?? ''));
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
                } elseif (!empty($vData['conv_factor']) && (float)$vData['conv_factor'] > 0) {
                    $ppb = (float)$vData['conv_factor'];
                } elseif (!empty($vData['pieces_per_box']) && (float)$vData['pieces_per_box'] > 0) {
                    $ppb = (float)$vData['pieces_per_box'];
                } elseif (!empty($vData['size']) && is_numeric($vData['size']) && (float)$vData['size'] > 0) {
                    $ppb = (float)$vData['size'];
                } elseif ($product && (float)$product->pieces_per_box > 0) {
                    $ppb = (float)$product->pieces_per_box;
                }

                if ($ppb <= 0) $ppb = 1;

                // Calculate Line Total Logic based on size mode (using resolved billableQty)
                if ($sizeMode === 'by_size') {
                    $lineGross = round($ppm2 * $billableQty * $price, 2);
                } elseif ($sizeMode === 'by_cartons' || $sizeMode === 'by_carton') {
                    $lineGross = round(($ppb > 0 ? ($billableQty / $ppb) : $billableQty) * $price, 2);
                } else {
                    $lineGross = round($billableQty * $price, 2);
                }
                
                if ($itemDisc > $lineGross) {
                    $itemDisc = $lineGross;
                }
                $lineTotal = round(max(0, $lineGross - $itemDisc), 2);

                // Calculate boxes and loose pieces
                $boxes = floor($qty / $ppb);
                $loosePieces = $qty % $ppb;

                // Create Return Item
                SaleReturnItem::create([
                    'sale_return_id' => $return->id,
                    'product_id' => $productId,
                    'color' => $request->color[$idx] ?? null,
                    'warehouse_id' => $validated['warehouse_id'],
                    'qty' => $qty,
                    'bonus_qty' => $bonusReturnQty,
                    'boxes' => $boxes + ($loosePieces / $ppb), // Decimal boxes
                    'loose_pieces' => $loosePieces,
                    'price' => $price,
                    'item_discount' => $itemDisc,
                    'unit' => 'pc',
                    'line_total' => $lineTotal,
                ]);

                // Calculate Stock Qty with Variant Conv Factor
                $stockQty = $qty;
                if ($sizeMode === 'by_kg' || $sizeMode === 'by_gm') {
                    $rColor = $request->color[$idx] ?? null;
                    if (!empty($rColor)) {
                        try {
                            $variantData = is_string($rColor) ? json_decode($rColor, true) : $rColor;
                            if (is_array($variantData) && isset($variantData['conv_factor'])) {
                                $factor = (float)$variantData['conv_factor'];
                                if ($factor > 0) {
                                    $stockQty = $qty * $factor;
                                }
                            }
                        } catch (\Exception $e) {}
                    }
                }

                // Update Stock (INCREMENT - goods coming back)
                $stock = WarehouseStock::where('warehouse_id', $validated['warehouse_id'])
                    ->where('product_id', $productId)
                    ->lockForUpdate()
                    ->first();

                if ($stock) {
                    // Use total_pieces as primary source of truth to avoid losing loose pieces, fallback only if zero
                    $currentTotalPieces = $stock->total_pieces;
                    if ($currentTotalPieces == 0 && $stock->quantity > 0) {
                        $currentTotalPieces = $stock->quantity * $ppb;
                    }
                    $newTotalPieces = $currentTotalPieces + $stockQty;
                    
                    $stock->total_pieces = $newTotalPieces;
                    $stock->quantity = $newTotalPieces / $ppb;
                    $stock->save();
                } else {
                    // Create new stock entry
                    WarehouseStock::create([
                        'warehouse_id' => $validated['warehouse_id'],
                        'product_id' => $productId,
                        'total_pieces' => $stockQty,
                        'quantity' => $stockQty / $ppb,
                        'price' => 0
                    ]);
                }

                // Stock Movement (IN - goods returned to warehouse)
                $movements[] = [
                    'product_id' => $productId,
                    'warehouse_id' => (int) $validated['warehouse_id'],
                    'type' => 'in',
                    'qty' => $stockQty,
                    'ref_type' => 'SALE_RETURN',
                    'ref_id' => $return->id,
                    'note' => "Return #{$nextInvoice}" . ($bonusReturnQty > 0 ? " (incl. {$bonusReturnQty} bonus)" : ""),
                    'created_at' => $now,
                    'updated_at' => $now,
                ];

                $grossSubtotal += $lineGross;
                $subtotal += $lineTotal;
                $totalItemDiscount += $itemDisc;
            }

            // Bulk Insert Stock Movements
            if (!empty($movements)) {
                DB::table('stock_movements')->insert($movements);
            }

            $extraDiscount = (float) ($request->extra_discount ?? 0);
            $netAmount = max(0, round($grossSubtotal - $totalItemDiscount - $extraDiscount, 2));

            // Handle Refund Payment (Payment Voucher)
            $totalPaid = 0;
            if (!empty($request->payment_account_id)) {
                // Calculate total refund amount submitted
                $tempTotalPaid = 0;
                foreach ($request->payment_amount as $pAmt) {
                    $tempTotalPaid += (float)$pAmt;
                }
                
                if ($tempTotalPaid > $netAmount) {
                    throw new \Exception("Refund amount cannot exceed the Net Return Amount of " . number_format($netAmount, 2));
                }

                $voucherService = app(\App\Services\VoucherService::class);
                $arId = app(\App\Services\BalanceService::class)->getAccountsReceivableId();

                foreach ($request->payment_account_id as $idx => $accId) {
                    $amt = (float) ($request->payment_amount[$idx] ?? 0);
                    if ($accId && $amt > 0) {
                        $totalPaid += $amt;
                        
                        // Create Payment Voucher via Service
                        $voucherData = [
                            'voucher_type' => \App\Models\VoucherMaster::TYPE_PAYMENT,
                            'date' => $validated['return_date'],
                            'status' => \App\Models\VoucherMaster::STATUS_POSTED,
                            'party_type' => \App\Models\Customer::class,
                            'party_id' => $customerId,
                            'remarks' => "Refund for Return #{$nextInvoice}",
                        ];

                        $lines = [
                            [
                                'account_id' => $accId, 
                                'debit' => 0,
                                'credit' => $amt,
                                'narration' => 'Cash Refund Paid'
                            ],
                            [
                                'account_id' => $arId, 
                                'debit' => $amt,
                                'credit' => 0,
                                'narration' => 'Refund to Customer'
                            ]
                        ];

                        $voucherService->createVoucher($voucherData, $lines, auth()->id());
                    }
                }
            }

            // Update Return Totals
            $return->update([
                'bill_amount' => $grossSubtotal,
                'item_discount' => $totalItemDiscount,
                'extra_discount' => $extraDiscount,
                'net_amount' => $netAmount,
                'paid' => $totalPaid,
                'balance' => $netAmount - $totalPaid,
            ]);

            // Update Sale Status (only if it is a full return)
            if ($sale) {
                $totalSold = $sale->items->sum(function($item) {
                    $bonus = (float)($item->bonus_qty ?? 0);
                    $total = (float)($item->total_pieces ?? 0);
                    if ($total > 0) {
                        return max(0, $total - $bonus);
                    }
                    return (float)($item->qty ?? 0);
                });
                $totalReturned = SaleReturnItem::join('sale_returns', 'sale_returns.id', '=', 'sale_return_items.sale_return_id')
                    ->where('sale_returns.sale_id', $sale->id)
                    ->sum('sale_return_items.qty');
                
                if ($totalReturned >= $totalSold) {
                    $sale->update(['sale_status' => 'returned']);
                }
            }

            // Create Journal Voucher (Credit Note)
            $transactionService = app(\App\Services\TransactionService::class);
            if (method_exists($transactionService, 'createSaleReturnVoucher')) {
                $transactionService->createSaleReturnVoucher($return);
            }

            // Update Customer Ledger (if registered customer)
            // Unrefunded return amount reduces customer balance/debt
            if ($customerId) {
                $unrefundedReturn = $netAmount - $totalPaid;
                if (abs($unrefundedReturn) > 0.001) {
                    $lastEntry = CustomerLedger::where('customer_id', $customerId)
                        ->lockForUpdate()
                        ->orderBy('id', 'desc')
                        ->first();

                    $prevBal = $lastEntry ? (float) $lastEntry->closing_balance : (float) (Customer::where('id', $customerId)->value('previous_balance') ?? 0);
                    $newBal = $prevBal - $unrefundedReturn;

                    CustomerLedger::create([
                        'customer_id' => $customerId,
                        'admin_or_user_id' => auth()->id() ?? 1,
                        'description' => "Sale Return #{$return->return_invoice}" . ($sale ? " for Inv #{$sale->invoice_no}" : ""),
                        'previous_balance' => $prevBal,
                        'closing_balance' => $newBal,
                        'opening_balance' => 0,
                    ]);

                    $cust = Customer::find($customerId);
                    if ($cust) {
                        $cust->previous_balance = $newBal;
                        $cust->save();
                    }
                }
            }

            DB::commit();

            return redirect()->route('sale.return.index')->with('success', 'Sale return processed successfully.');

        } catch (\Exception $e) {
            DB::rollBack();
            return back()->with('error', 'Error processing return: ' . $e->getMessage());
        }
    }

    /**
     * Display all sale returns
     */
    public function saleReturnIndex()
    {
        $returns = SaleReturn::with(['customer', 'sale'])->latest()->get();
        
        // Calculate updated financial details
        $returns->each(function ($return) {
            if ($return->sale) {
                $sale = $return->sale;
                
                $return->original_net_amount = $sale->total_net;
                
                $totalReturned = SaleReturn::where('sale_id', $sale->id)
                    ->sum('net_amount');
                
                $return->new_net_amount = max(0, $sale->total_net - $totalReturned);
                $return->total_returned = $totalReturned;

                $originalDue = max(0, (float)$sale->total_net - ((float)$sale->cash + (float)$sale->card));
                $return->new_due_amount = max(0, $originalDue - $totalReturned);
            }
        });

        return view('admin_panel.sale.sale_return.index', compact('returns'));
    }

    /**
     * View a specific sale return
     */
    public function viewReturn($id)
    {
        $return = SaleReturn::with(['customer', 'sale', 'items.product'])->findOrFail($id);
        return view('admin_panel.sale.sale_return.show', compact('return'));
    }

    /**
     * Delete a sale return (full or partial) and cleanly reverse ledger, vouchers, stock, and sale status.
     */
    public function destroy(Request $request, $id)
    {
        DB::beginTransaction();

        try {
            $return = SaleReturn::with(['items.product', 'sale'])->findOrFail($id);

            if (\App\Services\PeriodLockService::isDateLocked($return->return_date ?? $return->created_at)) {
                DB::rollBack();
                return redirect()->back()->with('error', 'Yeh return closed period (locked month) ki hai aur freeze hai. Isay delete nahi kiya ja sakta.');
            }

            $customerId = $return->customer_id;
            $returnInvoice = $return->return_invoice;
            $saleId = $return->sale_id;
            $returnPattern = '/#' . preg_quote($returnInvoice, '/') . '(?!\d)/';

            // 1. Revert warehouse stocks (remove returned goods, matching creation conv_factor) and trigger model events
            foreach ($return->items as $item) {
                $stock = WarehouseStock::where('warehouse_id', $item->warehouse_id)
                    ->where('product_id', $item->product_id)
                    ->lockForUpdate()
                    ->first();
                if ($stock) {
                    $ppb = (int) ($item->product->pieces_per_box ?? 1);
                    if ($ppb <= 0) {
                        $ppb = 1;
                    }

                    $stockQty = (float) $item->qty;
                    $sizeMode = $item->product->size_mode ?? 'by_pieces';
                    if (($sizeMode === 'by_kg' || $sizeMode === 'by_gm') && !empty($item->color)) {
                        $b64 = base64_decode($item->color, true);
                        $variantData = ($b64 !== false) ? json_decode($b64, true) : json_decode($item->color, true);
                        if (is_array($variantData) && isset($variantData['conv_factor']) && (float) $variantData['conv_factor'] > 0) {
                            $stockQty = $stockQty * (float) $variantData['conv_factor'];
                        }
                    }

                    $stock->total_pieces = (float) $stock->total_pieces - $stockQty;
                    $stock->quantity = $stock->total_pieces / $ppb;
                    $stock->save();
                }

                // Individual delete fires SaleReturnItem::deleted (restoring DistributorStock when applicable)
                $item->delete();
            }

            // 2. Delete stock movements
            DB::table('stock_movements')
                ->whereIn('ref_type', ['SALE_RETURN', 'sale_return'])
                ->where('ref_id', $return->id)
                ->delete();

            // 3. Reverse journal entries (restoring Accounts.current_balance) & delete vouchers
            $journalService = app(\App\Services\JournalEntryService::class);
            $vouchers = \App\Models\VoucherMaster::with('details')
                ->where(function ($q) use ($returnInvoice) {
                    $q->where('remarks', 'LIKE', "%#{$returnInvoice}%")
                      ->orWhereHas('details', fn($dq) => $dq->where('narration', 'LIKE', "%#{$returnInvoice}%"));
                })
                ->get()
                ->filter(function ($vm) use ($returnPattern) {
                    if (preg_match($returnPattern, (string) ($vm->remarks ?? ''))) {
                        return true;
                    }
                    foreach ($vm->details as $d) {
                        if (preg_match($returnPattern, (string) ($d->narration ?? ''))) {
                            return true;
                        }
                    }
                    return false;
                });

            foreach ($vouchers as $vm) {
                $journalService->reverseEntriesForSource($vm);
                \App\Models\VoucherDetail::where('voucher_master_id', $vm->id)->delete();
                $vm->delete();
            }
            $journalService->reverseEntriesForSource($return);

            // 4. Revert CustomerLedger entries and adjust subsequent running balances & customer previous_balance
            if ($customerId) {
                $ledgerEntries = \App\Models\CustomerLedger::where('customer_id', $customerId)
                    ->where('description', 'LIKE', "%#{$returnInvoice}%")
                    ->orderBy('id', 'asc')
                    ->get()
                    ->filter(fn($row) => preg_match($returnPattern, (string) $row->description));

                $totalRestoreDelta = 0.0;
                foreach ($ledgerEntries as $ledgerRow) {
                    $rowDelta = (float) $ledgerRow->previous_balance - (float) $ledgerRow->closing_balance;
                    $totalRestoreDelta += $rowDelta;

                    if (abs($rowDelta) > 0.0001) {
                        DB::update(
                            'UPDATE customer_ledgers SET previous_balance = previous_balance + ?, closing_balance = closing_balance + ? WHERE customer_id = ? AND id > ?',
                            [$rowDelta, $rowDelta, $customerId, $ledgerRow->id]
                        );
                    }
                    $ledgerRow->delete();
                }

                if (abs($totalRestoreDelta) > 0.0001) {
                    // Use query builder increment so Customer::getPreviousBalanceAttribute() accessor does not overwrite legacy raw column
                    DB::table('customers')
                        ->where('id', $customerId)
                        ->update([
                            'previous_balance' => DB::raw('COALESCE(previous_balance, 0) + ' . sprintf('%.4F', $totalRestoreDelta)),
                            'updated_at' => now(),
                        ]);
                }
            }

            // 5. Restore Sale Status if it was marked 'returned'
            if ($saleId) {
                $sale = \App\Models\Sale::find($saleId);
                if ($sale) {
                    $otherReturns = SaleReturn::where('sale_id', $sale->id)
                        ->where('id', '!=', $return->id)
                        ->exists();
                    if (!$otherReturns && $sale->sale_status === 'returned') {
                        $sale->update(['sale_status' => 'posted']);
                    }
                }
            }

            // 6. Delete return header record
            $return->delete();

            DB::commit();

            $targetRoute = $request->input('redirect_to') === 'sale' ? 'sale.index' : 'sale.return.index';
            return redirect()->route($targetRoute)->with('success', "Sale Return #{$returnInvoice} deleted successfully. Stock, ledger, and vouchers have been restored.");

        } catch (\Exception $e) {
            DB::rollBack();
            return back()->with('error', 'Error deleting return: ' . $e->getMessage());
        }
    }
}
