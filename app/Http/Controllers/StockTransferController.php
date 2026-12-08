<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\StockTransfer;
use App\Models\Warehouse;
use App\Models\WarehouseStock;
use Illuminate\Http\Request;

class StockTransferController extends Controller
{
    public function index()
    {
        $transfers = StockTransfer::with('fromWarehouse', 'toWarehouse', 'product')->get();

        return view('admin_panel.warehouses.stock_transfers.index', compact('transfers'));
    }

    public function create()
    {
        $warehouses = Warehouse::with('zone')->orderBy('warehouse_name')->get();
        $products = Product::all();

        return view('admin_panel.warehouses.stock_transfers.create', compact('warehouses', 'products'));
    }

    public function store(Request $request)
    {
        $request->validate([
            'from_warehouse_id' => 'required|integer|exists:warehouses,id',
            'to_warehouse_id' => 'nullable|integer|exists:warehouses,id',
            'product_id' => 'required|array',
            'product_id.*' => 'required|integer|exists:products,id',
            'quantity' => 'required|array',
            'quantity.*' => 'required|numeric|min:0.01',
        ]);

        $fromWarehouse = (int) $request->from_warehouse_id;
        $toWarehouse = $request->to_warehouse_id ? (int) $request->to_warehouse_id : null;
        $toShop = (bool) $request->to_shop;
        $remarks = $request->remarks;

        // Aggregate quantities by product
        $groupped = [];
        foreach ($request->product_id as $index => $pid) {
            $qty = (float) ($request->quantity[$index] ?? 0);
            if ($qty > 0) {
                $groupped[$pid] = ($groupped[$pid] ?? 0) + $qty;
            }
        }

        if ($fromWarehouse == $toWarehouse && ! $toShop) {
            return back()->with('error', 'Source and Destination warehouses cannot be the same.');
        }

        if (! $toShop && ! $toWarehouse) {
            return back()->with('error', 'Please select a destination warehouse or Transfer to Shop.');
        }

        try {
            \Illuminate\Support\Facades\DB::transaction(function () use ($fromWarehouse, $toWarehouse, $toShop, $remarks, $groupped) {

                foreach ($groupped as $productId => $totalQty) {
                    $product = Product::find($productId);
                    $ppb = ($product && $product->pieces_per_box > 0) ? (float) $product->pieces_per_box : 1.0;
                    $productName = $product->item_name ?? 'Product #'.$productId;

                    $sourceStock = WarehouseStock::where('warehouse_id', $fromWarehouse)
                        ->where('product_id', $productId)
                        ->lockForUpdate()
                        ->first();

                    $availablePieces = $sourceStock
                        ? ((float) $sourceStock->total_pieces != 0.0 ? (float) $sourceStock->total_pieces : ((float) $sourceStock->quantity * $ppb))
                        : 0.0;

                    if (! $sourceStock || $availablePieces < $totalQty) {
                        throw new \Exception("Insufficient stock for {$productName}. Requested: {$totalQty} pcs, Available: {$availablePieces} pcs");
                    }

                    // Reduce stock (both total_pieces & quantity boxes)
                    $newSourcePieces = $availablePieces - $totalQty;
                    $sourceStock->total_pieces = $newSourcePieces;
                    $sourceStock->quantity = $newSourcePieces / $ppb;
                    $sourceStock->save();

                    // Add to destination warehouse
                    if (! $toShop && $toWarehouse) {
                        $destStock = WarehouseStock::where('warehouse_id', $toWarehouse)
                            ->where('product_id', $productId)
                            ->lockForUpdate()
                            ->first();

                        if (! $destStock) {
                            $destStock = WarehouseStock::create([
                                'warehouse_id' => $toWarehouse,
                                'product_id' => $productId,
                                'total_pieces' => 0,
                                'quantity' => 0,
                            ]);
                        }

                        $destAvailable = (float) $destStock->total_pieces != 0.0
                            ? (float) $destStock->total_pieces
                            : ((float) $destStock->quantity * $ppb);
                        $newDestPieces = $destAvailable + $totalQty;
                        $destStock->total_pieces = $newDestPieces;
                        $destStock->quantity = $newDestPieces / $ppb;
                        $destStock->save();
                    }

                    $transfer = StockTransfer::create([
                        'from_warehouse_id' => $fromWarehouse,
                        'to_warehouse_id' => $toShop ? null : $toWarehouse,
                        'to_shop' => $toShop,
                        'product_id' => $productId,
                        'quantity' => $totalQty,
                        'remarks' => $remarks,
                    ]);

                    // Log Movement (OUT) with explicit from warehouse
                    \Illuminate\Support\Facades\DB::table('stock_movements')->insert([
                        'product_id' => $productId,
                        'warehouse_id' => $fromWarehouse,
                        'type' => 'out',
                        'qty' => -1 * abs($totalQty),
                        'ref_type' => 'TRANSFER_OUT',
                        'ref_id' => $transfer->id,
                        'note' => 'Transfer to '.($toShop ? 'Shop' : "Warehouse #{$toWarehouse}"),
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);

                    // Log Movement (IN) with explicit destination warehouse
                    if (! $toShop && $toWarehouse) {
                        \Illuminate\Support\Facades\DB::table('stock_movements')->insert([
                            'product_id' => $productId,
                            'warehouse_id' => $toWarehouse,
                            'type' => 'in',
                            'qty' => abs($totalQty),
                            'ref_type' => 'TRANSFER_IN',
                            'ref_id' => $transfer->id,
                            'note' => "Transfer from Warehouse #{$fromWarehouse}",
                            'created_at' => now(),
                            'updated_at' => now(),
                        ]);
                    }
                }
            });

        } catch (\Exception $e) {
            return back()->with('error', 'Transfer Failed: '.$e->getMessage());
        }

        return redirect()->route('stock_transfers.index')->with('success', 'Stock transferred successfully.');
    }

    public function destroy(StockTransfer $stockTransfer)
    {
        // Optional: reverse the transfer if needed
        return back()->with('error', 'Deleting transfers not allowed.');
    }

    public function getStockQuantity(Request $request)
    {
        $stock = WarehouseStock::with('product')
            ->where('warehouse_id', $request->warehouse_id)
            ->where('product_id', $request->product_id)
            ->first();

        $pieces = 0;
        if ($stock) {
            $ppb = ($stock->product && $stock->product->pieces_per_box > 0) ? (float) $stock->product->pieces_per_box : 1.0;
            $pieces = (float) $stock->total_pieces != 0.0 ? (float) $stock->total_pieces : ((float) $stock->quantity * $ppb);
        }

        return response()->json([
            'quantity' => $pieces,
        ]);
    }

    public function getProductsByWarehouse(Request $request)
    {
        $warehouseId = $request->warehouse_id;
        if (! $warehouseId) {
            return response()->json([]);
        }

        $products = Product::join('warehouse_stocks', 'products.id', '=', 'warehouse_stocks.product_id')
            ->where('warehouse_stocks.warehouse_id', $warehouseId)
            ->where(function ($q) {
                $q->where('warehouse_stocks.total_pieces', '>', 0)
                    ->orWhere('warehouse_stocks.quantity', '>', 0);
            })
            ->select('products.id', 'products.item_name')
            ->get();

        return response()->json($products);
    }
}

// delvivery challan
// convet out per  stock ledger maintain
