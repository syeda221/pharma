<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Warehouse extends Model
{
    use HasFactory;

    protected $guarded = [];

    public function user()
    {
        return $this->belongsTo(User::class, 'creater_id');
    }

    public function branch()
    {
        return $this->belongsTo(Branch::class, 'branch_id');
    }

    public function zone()
    {
        return $this->belongsTo(Zone::class, 'zone_id');
    }

    public function products()
    {
        return $this->belongsToMany(Product::class, 'product_warehouse')
            ->withPivot('stock');
    }

    public function getDisplayNameAttribute(): string
    {
        if ($this->relationLoaded('zone') && $this->zone) {
            return $this->warehouse_name . ' (' . $this->zone->zone . ')';
        }
        if ($this->zone_id && ($z = $this->zone)) {
            return $this->warehouse_name . ' (' . $z->zone . ')';
        }

        return (string) ($this->warehouse_name ?? 'Warehouse #' . $this->id);
    }

    public static function findForZone(?int $zoneId): ?self
    {
        if (! $zoneId) {
            return null;
        }

        return static::where('zone_id', $zoneId)->orderBy('id')->first();
    }


}
