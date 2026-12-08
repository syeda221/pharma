<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Zone extends Model
{
    use HasFactory;

    protected $guarded = [];

    public function customers()
    {
        return $this->hasMany(Customer::class, 'zone');
    }

    public function warehouse()
    {
        return $this->hasOne(Warehouse::class, 'zone_id')->orderBy('id');
    }

    public function warehouses()
    {
        return $this->hasMany(Warehouse::class, 'zone_id')->orderBy('id');
    }
}
