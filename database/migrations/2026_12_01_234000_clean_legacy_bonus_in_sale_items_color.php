<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Clean legacy stale `bonus` / numeric `color` values inside `sale_items.color`
     * for items where `bonus_qty` is 0 and all dispatched pieces were billed.
     */
    public function up(): void
    {
        DB::table('sale_items')
            ->where(function ($q) {
                $q->whereNull('bonus_qty')->orWhere('bonus_qty', '<=', 0);
            })
            ->whereColumn('total_pieces', '<=', 'qty')
            ->whereNotNull('color')
            ->orderBy('id')
            ->chunkById(100, function ($items) {
                foreach ($items as $item) {
                    $b64 = base64_decode($item->color, true);
                    $decodedB64 = ($b64 !== false) ? json_decode($b64, true) : null;
                    $wasB64 = is_array($decodedB64);
                    $vData = $wasB64 ? $decodedB64 : json_decode($item->color, true);

                    if (!is_array($vData)) {
                        continue;
                    }

                    $changed = false;
                    if (array_key_exists('bonus', $vData)) {
                        unset($vData['bonus']);
                        $changed = true;
                    }
                    if (isset($vData['color']) && is_numeric($vData['color'])) {
                        $vData['color'] = '-';
                        $changed = true;
                    }

                    if ($changed) {
                        $encoded = $wasB64 ? base64_encode(json_encode($vData)) : json_encode($vData);
                        DB::table('sale_items')->where('id', $item->id)->update(['color' => $encoded]);
                    }
                }
            });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Stale color bonus cleanup is non-destructive to billed/bonus columns.
    }
};
