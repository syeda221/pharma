<?php

namespace App\Http\Controllers;

use App\Models\Warehouse;
use App\Models\WarehouseStock;
use App\Models\Zone;
use Illuminate\Http\Request;

class WarehouseController extends Controller
{
    // Return warehouses for a given product_id
    public function getWarehouses(Request $request)
    {
        $productId = $request->input('product_id');

        // Get all warehouses with their linked zone
        $allWarehouses = Warehouse::with('zone')->orderBy('id')->get();

        // Get stock entries for this product
        $warehouseStocks = WarehouseStock::with(['stockWarehouse', 'product'])
            ->where('product_id', $productId)
            ->get()
            ->keyBy('warehouse_id');

        $product = \App\Models\Product::find($productId);
        $defaultPpb = ($product && $product->pieces_per_box > 0) ? (float) $product->pieces_per_box : 1.0;
        $defaultSizeMode = $product ? ($product->size_mode ?? 'std') : 'std';

        $response = $allWarehouses->map(function ($warehouse) use ($warehouseStocks, $defaultPpb, $defaultSizeMode) {
            $ws = $warehouseStocks->get($warehouse->id);
            $stockVal = 0.0;
            $ppb = $defaultPpb;

            if ($ws) {
                $ppb = ($ws->product && $ws->product->pieces_per_box > 0) ? (float) $ws->product->pieces_per_box : $defaultPpb;

                if ($ws->total_pieces != 0) {
                    $stockVal = (float) $ws->total_pieces;
                } elseif ($ws->quantity != 0) {
                    $stockVal = (float) $ws->quantity * $ppb;
                }
            }

            return [
                'warehouse_id' => $warehouse->id,
                'warehouse_name' => $warehouse->warehouse_name,
                'zone_id' => $warehouse->zone_id,
                'zone_name' => $warehouse->zone?->zone,
                'display_name' => $warehouse->display_name,
                'stock' => $stockVal,
                'boxes' => $ppb > 0 ? ($stockVal / $ppb) : 0,
                'ppb' => $ppb,
                'size_mode' => $ws && $ws->product ? ($ws->product->size_mode ?? $defaultSizeMode) : $defaultSizeMode,
            ];
        });

        return response()->json($response);
    }

    public function index()
    {
        if (! auth()->user()->can('warehouse.view')) {
            abort(403, 'Unauthorized action.');
        }
        $warehouses = Warehouse::with(['user', 'zone'])->orderBy('id')->get();
        $zones = Zone::orderBy('zone')->get();

        return view('admin_panel.warehouses.index', compact('warehouses', 'zones'));
    }

    public function store(Request $request)
    {
        $isEdit = (bool) $request->id;
        if ($isEdit && ! auth()->user()->can('warehouse.edit')) {
            return back()->with('error', 'Unauthorized action.');
        }
        if (! $isEdit && ! auth()->user()->can('warehouse.create')) {
            return back()->with('error', 'Unauthorized action.');
        }

        $validated = $request->validate([
            'id' => 'nullable|exists:warehouses,id',
            'warehouse_name' => 'required|string|max:255',
            'zone_id' => 'nullable|exists:zones,id',
            'location' => 'nullable|string|max:255',
            'remarks' => 'nullable|string|max:1000',
        ]);

        $payload = [
            'warehouse_name' => $validated['warehouse_name'],
            'zone_id' => $validated['zone_id'] ?: null,
            'location' => $validated['location'] ?? null,
            'remarks' => $validated['remarks'] ?? null,
        ];

        if ($isEdit) {
            Warehouse::findOrFail($request->id)->update($payload);

            return back()->with('success', 'Warehouse Updated Successfully');
        }

        $payload['branch_id'] = auth()->user()->branch_id ?? 1;
        $payload['creater_id'] = auth()->id();
        Warehouse::create($payload);

        return back()->with('success', 'Warehouse Created Successfully');
    }

    public function delete($id)
    {
        if (! auth()->user()->can('warehouse.delete')) {
            if (request()->ajax() || request()->wantsJson()) {
                return response()->json(['error' => 'Unauthorized action.'], 403);
            }

            return back()->with('error', 'Unauthorized action.');
        }
        Warehouse::findOrFail($id)->delete();

        if (request()->ajax() || request()->wantsJson()) {
            return response()->json([
                'success' => 'Warehouse Deleted Successfully',
                'reload' => true,
            ]);
        }

        return back()->with('success', 'Warehouse Deleted Successfully');
    }

    public function zoneSyncPreview()
    {
        if (! auth()->user()->can('warehouse.view')) {
            return back()->with('error', 'Unauthorized action.');
        }

        $zones = \App\Models\Zone::orderBy('id')->get();
        $preview = $zones->map(function ($zone) {
            $existing = Warehouse::where('zone_id', $zone->id)->first();
            return [
                'zone_id' => $zone->id,
                'zone_name' => $zone->zone,
                'warehouse_id' => $existing?->id,
                'warehouse_name' => $existing ? $existing->warehouse_name : $zone->zone,
                'status' => $existing ? 'SKIP' : 'CREATE',
            ];
        });

        $toCreateCount = $preview->where('status', 'CREATE')->count();
        $skipCount = $preview->where('status', 'SKIP')->count();

        return view('admin_panel.warehouses.zone_sync_preview', compact('preview', 'toCreateCount', 'skipCount'));
    }

    public function zoneSyncRun()
    {
        if (! auth()->user()->can('warehouse.create')) {
            return back()->with('error', 'Unauthorized action.');
        }

        $created = 0;
        \Illuminate\Support\Facades\DB::transaction(function () use (&$created) {
            $zones = \App\Models\Zone::orderBy('id')->get();
            foreach ($zones as $zone) {
                if (Warehouse::where('zone_id', $zone->id)->exists()) {
                    continue;
                }
                Warehouse::create([
                    'branch_id' => auth()->user()->branch_id ?? 1,
                    'creater_id' => auth()->id(),
                    'warehouse_name' => $zone->zone,
                    'zone_id' => $zone->id,
                    'location' => $zone->zone,
                    'remarks' => 'Auto-created for zone: ' . $zone->zone,
                ]);
                $created++;
            }
        });

        return redirect()->route('warehouse.zone-sync.preview')
            ->with('success', "{$created} dedicated warehouse(s) successfully created!");
    }
}
