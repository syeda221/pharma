<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SaleItem extends Model
{
    protected $fillable = [
        'sale_id', 'warehouse_id', 'product_id', 
        'brand_id', 'category_id', 'sub_category_id', 'unit_id',
        'qty', 'bonus_qty', 'price', 'total',
        'discount_percent', 'discount_amount',
        'color', 'total_pieces', 'loose_pieces',
        'price_per_piece', 'price_per_m2',
    ];

    public function sale()
    {
        return $this->belongsTo(Sale::class);
    }

    protected static function booted()
    {
        static::created(function ($item) {
            $sale = $item->sale;
            if ($sale && $sale->customer_relation ) {
                $stock = \App\Models\DistributorStock::firstOrCreate([
                    'distributor_id' => $sale->customer_id,
                    'product_id' => $item->product_id
                ]);
                $stock->current_quantity += $item->total_pieces;
                $stock->save();
            }
        });

        static::deleted(function ($item) {
            $sale = $item->sale;
            if ($sale && $sale->customer_relation ) {
                $stock = \App\Models\DistributorStock::where([
                    'distributor_id' => $sale->customer_id,
                    'product_id' => $item->product_id
                ])->first();
                if ($stock) {
                    $stock->current_quantity -= $item->total_pieces;
                    $stock->save();
                }
            }
        });
    }

    public function product()
    {
        return $this->belongsTo(Product::class);
    }
    
    public function warehouse()
    {
        return $this->belongsTo(Warehouse::class);
    }

    /**
     * Decode the serialized variant payload stored in `sale_items.color`.
     */
    public static function decodeVariantData(?string $color): array
    {
        if (empty($color)) {
            return [];
        }

        $b64 = base64_decode($color, true);
        if ($b64 !== false) {
            $decoded = json_decode($b64, true);
            if (is_array($decoded)) {
                return $decoded;
            }
        }

        $json = json_decode($color, true);
        return is_array($json) ? $json : [];
    }

    /**
     * Resolve genuine free bonus quantity for a sale item.
     * Prevents stale `color` JSON values from turning billed pieces into bonus
     * when `bonus_qty` is 0 and no extra dispatched pieces exist in `total_pieces`.
     */
    public static function resolveBonusQty(object $item): float
    {
        $bQty = (float) ($item->bonus_qty ?? 0);
        if ($bQty > 0) {
            return $bQty;
        }

        $totalPieces = (float) ($item->total_pieces ?? 0);
        $billedQty   = (float) ($item->qty ?? 0);
        $extraPieces = max(0.0, $totalPieces - $billedQty);
        if ($extraPieces <= 0) {
            return 0.0;
        }

        $vData = self::decodeVariantData($item->color ?? null);
        if (!empty($vData['bonus']) && is_numeric($vData['bonus']) && (float) $vData['bonus'] > 0) {
            return min((float) $vData['bonus'], $extraPieces);
        }

        return 0.0;
    }
}
