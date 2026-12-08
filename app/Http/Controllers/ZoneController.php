<?php

namespace App\Http\Controllers;

use App\Models\Warehouse;
use App\Models\Zone;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ZoneController extends Controller
{
    public function index()
    {
        $zones = Zone::with('warehouse')->orderByDesc('id')->get();
        $warehouses = Warehouse::with('zone')->orderBy('warehouse_name')->get();

        return view('admin_panel.zone.index', compact('zones', 'warehouses'));
    }

    public function store(Request $request)
    {
        $request->validate([
            'zone' => 'required|string|max:255',
            'warehouse_id' => 'nullable|exists:warehouses,id',
            'auto_create_warehouse' => 'nullable',
        ]);

        $zone = DB::transaction(function () use ($request) {
            $zone = Zone::updateOrCreate(
                ['id' => $request->edit_id],
                ['zone' => trim($request->zone)]
            );

            if ($request->filled('warehouse_id')) {
                // Reassign chosen warehouse exclusively to this zone
                Warehouse::where('zone_id', $zone->id)
                    ->where('id', '!=', $request->warehouse_id)
                    ->update(['zone_id' => null]);

                Warehouse::where('id', $request->warehouse_id)
                    ->update(['zone_id' => $zone->id]);
            } elseif ($request->boolean('auto_create_warehouse') && ! Warehouse::where('zone_id', $zone->id)->exists()) {
                Warehouse::create([
                    'branch_id' => auth()->user()->branch_id ?? 1,
                    'zone_id' => $zone->id,
                    'warehouse_name' => trim($zone->zone) . ' Store',
                    'creater_id' => auth()->id() ?? 1,
                    'location' => trim($zone->zone),
                    'remarks' => 'Auto-created district store for ' . trim($zone->zone),
                ]);
            } elseif ($request->has('warehouse_id') && ! $request->filled('warehouse_id') && $request->filled('edit_id')) {
                Warehouse::where('zone_id', $zone->id)->update(['zone_id' => null]);
            }

            return $zone->load('warehouse');
        });

        return response()->json([
            'status' => 'success',
            'zone' => $zone,
        ]);
    }

    public function edit($id)
    {
        $zone = Zone::with('warehouse')->findOrFail($id);

        return response()->json($zone);
    }

    public function destroy($id)
    {
        Zone::findOrFail($id)->delete();
        return response()->json(['status' => 'deleted']);
    }
}
