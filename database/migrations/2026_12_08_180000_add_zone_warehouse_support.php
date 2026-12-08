<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('warehouses', 'zone_id')) {
            Schema::table('warehouses', function (Blueprint $table) {
                $table->unsignedBigInteger('zone_id')->nullable()->after('branch_id')->index();
                $table->foreign('zone_id')->references('id')->on('zones')->nullOnDelete();
            });
        }

        if (! Schema::hasColumn('stock_movements', 'warehouse_id')) {
            Schema::table('stock_movements', function (Blueprint $table) {
                $table->unsignedBigInteger('warehouse_id')->nullable()->after('product_id')->index();
            });

            $defaultWarehouseId = (int) (DB::table('warehouses')->orderBy('id')->value('id') ?? 1);

            // Backfill Purchase movements
            DB::statement("
                UPDATE stock_movements sm
                INNER JOIN purchases p ON p.id = sm.ref_id
                SET sm.warehouse_id = p.warehouse_id
                WHERE sm.warehouse_id IS NULL
                  AND sm.ref_type IN ('PURCHASE', 'PURCHASE_EDIT', 'PURCHASE_DELETE', 'PO')
                  AND p.warehouse_id IS NOT NULL
            ");

            // Backfill Purchase Return movements
            DB::statement("
                UPDATE stock_movements sm
                INNER JOIN purchase_returns pr ON pr.id = sm.ref_id
                SET sm.warehouse_id = pr.warehouse_id
                WHERE sm.warehouse_id IS NULL
                  AND sm.ref_type = 'PURCHASE_RETURN'
                  AND pr.warehouse_id IS NOT NULL
            ");

            // Backfill Sale movements
            DB::statement("
                UPDATE stock_movements sm
                SET sm.warehouse_id = COALESCE(
                    (
                        SELECT MAX(si.warehouse_id)
                        FROM sale_items si
                        WHERE si.sale_id = sm.ref_id
                          AND si.product_id = sm.product_id
                    ),
                    {$defaultWarehouseId}
                )
                WHERE sm.warehouse_id IS NULL
                  AND sm.ref_type IN ('sale', 'sale_in', 'sale_return', 'SO')
            ");

            // Backfill Sale Return movements
            DB::statement("
                UPDATE stock_movements sm
                INNER JOIN sale_returns sr ON sr.id = sm.ref_id
                SET sm.warehouse_id = sr.warehouse_id
                WHERE sm.warehouse_id IS NULL
                  AND sm.ref_type IN ('SALE_RETURN', 'sale_return')
                  AND sr.warehouse_id IS NOT NULL
            ");

            // Parse 'Warehouse #X' from Closing / Adjustment notes
            $noteRows = DB::table('stock_movements')
                ->whereNull('warehouse_id')
                ->where('note', 'like', 'Warehouse #%')
                ->get(['id', 'note']);

            foreach ($noteRows as $row) {
                if (preg_match('/Warehouse #(\d+)/', (string) $row->note, $matches)) {
                    DB::table('stock_movements')
                        ->where('id', $row->id)
                        ->update(['warehouse_id' => (int) $matches[1]]);
                }
            }

            // Default remaining legacy movements to Main Warehouse
            DB::table('stock_movements')
                ->whereNull('warehouse_id')
                ->update(['warehouse_id' => $defaultWarehouseId]);
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('stock_movements', 'warehouse_id')) {
            Schema::table('stock_movements', function (Blueprint $table) {
                $table->dropIndex(['warehouse_id']);
                $table->dropColumn('warehouse_id');
            });
        }

        if (Schema::hasColumn('warehouses', 'zone_id')) {
            Schema::table('warehouses', function (Blueprint $table) {
                $table->dropForeign(['zone_id']);
                $table->dropIndex(['zone_id']);
                $table->dropColumn('zone_id');
            });
        }
    }
};
