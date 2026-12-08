<?php

namespace App\Services;

use App\Models\Product;
use App\Models\StockMovement;
use App\Models\Warehouse;
use App\Models\WarehouseStock;
use Exception;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class StockEntryService
{
    /**
     * Add stock to a warehouse.
     *
     * @return WarehouseStock
     *
     * @throws Exception
     */
    public function addStock(
        int $warehouseId,
        int $productId,
        float|int $totalPieces,
        float|int $totalBox = 0,
        ?string $remarks = null,
        string $movementType = 'in',
        string $refType = 'MANUAL_STOCK_ENTRY',
        ?string $movementDate = null
    ) {
        return DB::transaction(function () use ($warehouseId, $productId, $totalPieces, $totalBox, $remarks, $movementType, $refType, $movementDate) {
            // 1. Validation
            $warehouse = Warehouse::findOrFail($warehouseId);
            $product = Product::findOrFail($productId);

            if ($totalPieces < 0) {
                throw new \InvalidArgumentException('Quantity must be non-negative.');
            }

            // 2. Get or Create Warehouse Stock Record
            $stock = WarehouseStock::firstOrNew([
                'warehouse_id' => $warehouseId,
                'product_id' => $productId,
            ]);

            if (! $stock->exists) {
                $stock->quantity = 0;
                $stock->total_pieces = 0;
            }

            // 3. Update Stock
            $ppb = $product->pieces_per_box > 0 ? (float) $product->pieces_per_box : 1.0;
            $previousPieces = (float) ($stock->total_pieces ?? 0);
            $newPieces = $previousPieces + (float) $totalPieces;

            $stock->total_pieces = $newPieces;
            $stock->quantity = $totalBox > 0 ? ((float) ($stock->quantity ?? 0) + (float) $totalBox) : ($newPieces / $ppb);
            if ($remarks) {
                $stock->remarks = $remarks;
            }
            $stock->save();

            // 4. Record movement scoped to this warehouse
            if ((float) $totalPieces != 0.0) {
                $ts = $movementDate ? \Carbon\Carbon::parse($movementDate)->format('Y-m-d H:i:s') : now();
                DB::table('stock_movements')->insert([
                    'product_id' => $productId,
                    'warehouse_id' => $warehouseId,
                    'type' => $movementType,
                    'qty' => (float) $totalPieces,
                    'ref_type' => $refType,
                    'ref_id' => $stock->id,
                    'note' => $remarks ?: "Stock entry in {$warehouse->warehouse_name}",
                    'created_at' => $ts,
                    'updated_at' => now(),
                ]);
            }

            return $stock;
        });
    }
}
