<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\Warehouse;
use App\Models\WarehouseStock;
use App\Services\StockEntryService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class WarehouseStockController extends Controller
{
    protected $stockService;

    public function __construct(StockEntryService $stockService)
    {
        $this->stockService = $stockService;
    }

    // /////////
    public function getByWarehouse($warehouseId)
    {
        $products = WarehouseStock::with('product')
            ->where('warehouse_id', $warehouseId)
            ->get()
            ->map(function ($row) {
                return [
                    'id' => $row->product->id,
                    'name' => $row->product->item_name,
                    'qty' => $row->quantity,
                ];
            });

        return response()->json($products);
    }

    // ////////////////

    public function searchWarehouses(Request $request)
    {
        $term = $request->get('q', '');

        $warehouses = Warehouse::with('zone')
            ->when($term, function ($query) use ($term) {
                $query->where('warehouse_name', 'like', "%{$term}%")
                    ->orWhereHas('zone', fn ($zq) => $zq->where('zone', 'like', "%{$term}%"));
            })
            ->orderBy('warehouse_name')
            ->limit(30)
            ->get();

        return response()->json($warehouses->map(function ($w) {
            return [
                'id' => $w->id,
                'text' => $w->display_name,
            ];
        }));
    }

    public function index(Request $request)
    {
        $warehouses = Warehouse::with('zone')->orderBy('warehouse_name')->get();
        $products = Product::where('is_active', true)
            ->orderBy('item_name')
            ->get(['id', 'item_name', 'item_code', 'pieces_per_box', 'size_mode']);

        $query = WarehouseStock::with('warehouse.zone', 'product')->latest();
        if ($request->filled('warehouse_id')) {
            $query->where('warehouse_id', $request->warehouse_id);
        }

        $stocks = $query->paginate(20)->appends($request->query());

        $openingMap = collect();
        if ($stocks->count() > 0) {
            $warehouseIds = $stocks->pluck('warehouse_id')->unique()->values();
            $productIds = $stocks->pluck('product_id')->unique()->values();

            $openingMap = DB::table('stock_movements')
                ->where('ref_type', 'OPENING')
                ->whereIn('warehouse_id', $warehouseIds)
                ->whereIn('product_id', $productIds)
                ->selectRaw('warehouse_id, product_id, SUM(qty) as opening_qty')
                ->groupBy('warehouse_id', 'product_id')
                ->get()
                ->keyBy(fn ($r) => $r->warehouse_id . '_' . $r->product_id);
        }

        return view('admin_panel.warehouses.warehouse_stocks.index', compact('stocks', 'warehouses', 'products', 'openingMap'));
    }

    public function show($id)
    {
        return redirect()->route('warehouse_stocks.index');
    }

    // Removed create() and edit() pages as per request

    public function store(Request $request)
    {
        $validated = $request->validate([
            'warehouse_id' => 'required|exists:warehouses,id',
            'product_id' => 'required|exists:products,id',
            'total_pieces' => 'required|numeric|min:0',
            'total_box' => 'required|numeric|min:0',
            'remarks' => 'nullable|string|max:255',
        ]);

        try {
            $this->stockService->addStock(
                (int) $validated['warehouse_id'],
                (int) $validated['product_id'],
                (float) $validated['total_pieces'],
                (float) $validated['total_box'],
                $request->input('remarks')
            );

            return response()->json([
                'success' => true,
                'message' => 'Stock added successfully!',
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Error adding stock: '.$e->getMessage(),
            ], 500);
        }
    }

    /**
     * Get data for editing a stock record via AJAX.
     * This allows us to populate the same modal for editing.
     */
    public function editData($id)
    {
        $stock = WarehouseStock::with(['product', 'warehouse'])->findOrFail($id);

        $piecesPerBox = $stock->product->pieces_per_box ?? 0;

        // Calculate current boxes/loose for display if needed
        $boxes = 0;
        $loose = $stock->total_pieces;

        if ($piecesPerBox > 0) {
            $boxes = floor($stock->total_pieces / $piecesPerBox);
            $loose = $stock->total_pieces % $piecesPerBox;
        }

        return response()->json([
            'id' => $stock->id,
            'warehouse_id' => $stock->warehouse_id,
            'warehouse_name' => $stock->warehouse->warehouse_name ?? '',
            'product_id' => $stock->product_id,
            'product_name' => $stock->product->item_name,
            'product_code' => $stock->product->item_code,
            'pieces_per_box' => $piecesPerBox,
            'total_pieces' => $stock->total_pieces,
            'image' => $stock->product->image ? asset('uploads/products/'.$stock->product->image) : null,
            'remarks' => $stock->remarks,
            // For editing, we might want to let them adjust the total quantity directly or add to it.
            // But usually "Edit" means setting the state.
            // However, the prompt implies "Add Stock" modal style for both.
            // If it is a true "Edit", we usually allow changing the absolute value.
            // Given the context of "Add Stock" modal, we will pre-fill getting ready for an *update*.
            // Since the user asked for "Edit" to open the "same model", we'll treat it as managing that record.
        ]);
    }

    public function update(Request $request, $id)
    {
        // For now, let's assume 'update' means adjusting the stock to a new value OR adding to it.
        // If we reuse the "Add Stock" modal logic, it usually *adds* to stock.
        // But "Edit" button implies changing the existing record.
        // Let's implement a standard update that *sets* the value, but logs the difference.

        $warehouseStock = WarehouseStock::with('product')->findOrFail($id);

        $request->validate([
            'total_pieces' => 'required|numeric|min:0',
            'remarks' => 'nullable|string',
        ]);

        DB::transaction(function () use ($request, $warehouseStock) {
            $oldQty = (float) $warehouseStock->total_pieces;
            $newQty = (float) $request->total_pieces;
            $delta = $newQty - $oldQty;
            $ppb = ($warehouseStock->product && $warehouseStock->product->pieces_per_box > 0)
                ? (float) $warehouseStock->product->pieces_per_box
                : 1.0;

            if ($delta != 0) {
                // Update
                $warehouseStock->total_pieces = $newQty;
                $warehouseStock->quantity = $newQty / $ppb;
                $warehouseStock->remarks = $request->remarks;
                $warehouseStock->save();

                // Log Movement
                DB::table('stock_movements')->insert([
                    'product_id' => $warehouseStock->product_id,
                    'warehouse_id' => $warehouseStock->warehouse_id,
                    'type' => 'adjustment', // 'adjustment' for edit
                    'qty' => $delta, // Can be negative
                    'ref_type' => 'MANUAL_EDIT_MODAL',
                    'ref_id' => $warehouseStock->id,
                    'note' => 'Manual Stock Edit via Modal',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        });

        return response()->json([
            'success' => true,
            'message' => 'Stock updated successfully!',
        ]);
    }

    /**
     * Record initial / periodic Opening Stock entries for a specific Zone / Warehouse.
     */
    public function storeOpening(Request $request)
    {
        $validated = $request->validate([
            'warehouse_id' => 'required|exists:warehouses,id',
            'opening_date' => 'nullable|date',
            'mode' => 'required|in:add,set',
            'remarks' => 'nullable|string|max:500',
            'items' => 'required|array|min:1',
            'items.*.product_id' => 'required|exists:products,id',
            'items.*.total_pieces' => 'required|numeric|min:0',
        ]);

        try {
            $count = DB::transaction(function () use ($validated) {
                $warehouse = Warehouse::with('zone')->findOrFail((int) $validated['warehouse_id']);
                $openingTimestamp = ! empty($validated['opening_date'])
                    ? \Carbon\Carbon::parse($validated['opening_date'])->format('Y-m-d 00:00:00')
                    : now();
                $mode = $validated['mode'];
                $remarks = trim((string) ($validated['remarks'] ?? ''));

                $productIds = collect($validated['items'])->pluck('product_id')->unique()->all();
                $products = Product::whereIn('id', $productIds)->get()->keyBy('id');

                $processed = 0;
                foreach ($validated['items'] as $row) {
                    $pid = (int) $row['product_id'];
                    $qty = (float) $row['total_pieces'];
                    $product = $products->get($pid);
                    if (! $product) {
                        continue;
                    }
                    if ($mode === 'add' && $qty <= 0) {
                        continue;
                    }

                    $ppb = $product->pieces_per_box > 0 ? (float) $product->pieces_per_box : 1.0;

                    $stock = WarehouseStock::where('warehouse_id', $warehouse->id)
                        ->where('product_id', $pid)
                        ->lockForUpdate()
                        ->first();

                    if (! $stock) {
                        $stock = WarehouseStock::create([
                            'warehouse_id' => $warehouse->id,
                            'product_id' => $pid,
                            'total_pieces' => 0,
                            'quantity' => 0,
                        ]);
                    }

                    $oldPieces = (float) $stock->total_pieces;
                    $newPieces = $mode === 'set' ? $qty : ($oldPieces + $qty);
                    $delta = $newPieces - $oldPieces;

                    $stock->total_pieces = $newPieces;
                    $stock->quantity = $newPieces / $ppb;
                    if ($remarks !== '') {
                        $stock->remarks = $remarks;
                    }
                    $stock->save();

                    if ($delta != 0) {
                        DB::table('stock_movements')->insert([
                            'product_id' => $pid,
                            'warehouse_id' => $warehouse->id,
                            'type' => $delta >= 0 ? 'in' : 'adjustment',
                            'qty' => $delta,
                            'ref_type' => 'OPENING',
                            'ref_id' => $stock->id,
                            'note' => 'Zone Opening Stock | Warehouse #' . $warehouse->id . ' (' . $warehouse->display_name . ')' . ($remarks !== '' ? ' - ' . $remarks : ''),
                            'created_at' => $openingTimestamp,
                            'updated_at' => now(),
                        ]);
                    }
                    $processed++;
                }

                return $processed;
            });

            return response()->json([
                'success' => true,
                'message' => "Opening stock saved for {$count} item(s) successfully.",
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to save opening stock: ' . $e->getMessage(),
            ], 500);
        }
    }

    public function destroy(WarehouseStock $warehouseStock)
    {
        DB::transaction(function () use ($warehouseStock) {
            $qty = (float) $warehouseStock->total_pieces;
            $productId = $warehouseStock->product_id;
            $warehouseId = $warehouseStock->warehouse_id;
            $stockId = $warehouseStock->id;

            $warehouseStock->delete();

            if ($qty != 0) {
                DB::table('stock_movements')->insert([
                    'product_id' => $productId,
                    'warehouse_id' => $warehouseId,
                    'type' => 'adjustment',
                    'qty' => -$qty,
                    'ref_type' => 'MANUAL_DELETE',
                    'ref_id' => $stockId,
                    'note' => 'Manual Stock Deleted from Warehouse Stock',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        });

        return back()->with('success', 'Stock deleted successfully.');
    }

    // --- AJAX Methods ---

    public function searchProducts(Request $request)
    {
        $term = $request->get('q', '');

        $products = Product::query()
            ->select('id', 'item_name', 'item_code', 'pieces_per_box', 'image')
            ->when($term, function ($query) use ($term) {
                $query->where('item_name', 'like', "%{$term}%")
                    ->orWhere('item_code', 'like', "%{$term}%");
            })
            ->limit(20)
            ->get();

        return response()->json($products->map(function ($p) {
            return [
                'id' => $p->id,
                'text' => "{$p->item_code} - {$p->item_name}",
                'item_name' => $p->item_name,
                'item_code' => $p->item_code,
                'pieces_per_box' => $p->pieces_per_box ?? 0,
                'image' => $p->image ? asset('uploads/products/'.$p->image) : null,
            ];
        }));
    }

    public function getWarehouseStock(Request $request)
    {
        $request->validate([
            'warehouse_id' => 'required|exists:warehouses,id',
            'product_id' => 'required|exists:products,id',
        ]);

        $stock = WarehouseStock::where('warehouse_id', $request->warehouse_id)
            ->where('product_id', $request->product_id)
            ->first();

        return response()->json([
            'total_pieces' => $stock ? $stock->total_pieces : 0,
        ]);
    }
}
