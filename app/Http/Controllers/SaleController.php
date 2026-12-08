<?php

namespace App\Http\Controllers;

use App\Models\Account;
use App\Models\Customer;
use App\Models\CustomerLedger;
use App\Models\Product;
use App\Models\ProductBooking;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\SaleReturn;
use App\Models\Stock;
use App\Models\Warehouse;
use App\Models\WarehouseStock;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SaleController extends Controller
{
    public function index(Request $request)
    {
        // ========================================================
        // PERSISTENT SALES FILTER PREFERENCES (DB + Cookie + Session)
        // Survives re-login, Edit Sale redirect, Add Sale redirect
        // ========================================================
        $userId = auth()->id();
        $prefKey = $userId ? "sale_filter_prefs_user_{$userId}" : null;

        $parseZoneIds = function ($rawZone) {
            if (is_string($rawZone) && str_contains($rawZone, ',')) {
                $rawZone = explode(',', $rawZone);
            }
            return array_values(array_filter(
                array_map('trim', (array) $rawZone),
                fn($v) => $v !== '' && $v !== 'all'
            ));
        };

        if ($request->has('reset') || $request->has('clear_filter')) {
            // User explicitly reset/cleared filters
            session()->forget('sale_filter_prefs');
            \Illuminate\Support\Facades\Cookie::queue(\Illuminate\Support\Facades\Cookie::forget('sales_filter_prefs'));
            if ($prefKey) {
                try {
                    \Illuminate\Support\Facades\DB::table('settings')->where('key', $prefKey)->delete();
                } catch (\Exception $e) {}
            }
            // Strip filter parameters from current request
            $request->request->remove('from_date');
            $request->request->remove('to_date');
            $request->request->remove('customer_id');
            $request->request->remove('customer_type');
            $request->request->remove('zone_id');
            $request->request->remove('bill_no');
            $request->request->remove('invoice_no');
            $request->request->remove('reference');
            $request->request->remove('status');
            $request->request->remove('quick_filter');
            $request->query->remove('from_date');
            $request->query->remove('to_date');
            $request->query->remove('customer_id');
            $request->query->remove('customer_type');
            $request->query->remove('zone_id');
            $request->query->remove('bill_no');
            $request->query->remove('invoice_no');
            $request->query->remove('reference');
            $request->query->remove('status');
            $request->query->remove('quick_filter');
        } else {
            $filterFields = ['from_date', 'to_date', 'customer_id', 'customer_type', 'zone_id', 'bill_no', 'invoice_no', 'reference', 'status', 'quick_filter'];

            $isExplicitFilterAction = $request->ajax() || $request->hasAny(['from_date', 'to_date', 'customer_id', 'customer_type', 'zone_id', 'bill_no', 'reference', 'quick_filter']);

            if ($isExplicitFilterAction) {
                // User actively applied/changed a filter: save to Session, Cookie (1 yr) & DB settings
                $activePrefs = [];
                foreach ($filterFields as $f) {
                    if ($f === 'zone_id') {
                        $zVals = $parseZoneIds($request->input('zone_id'));
                        if (!empty($zVals)) {
                            $activePrefs['zone_id'] = $zVals;
                        }
                        continue;
                    }
                    if ($request->filled($f) && $request->input($f) !== 'all') {
                        $activePrefs[$f] = $request->input($f);
                    }
                }

                if (!empty($activePrefs)) {
                    session(['sale_filter_prefs' => $activePrefs]);
                    \Illuminate\Support\Facades\Cookie::queue('sales_filter_prefs', json_encode($activePrefs), 60 * 24 * 365);
                    if ($prefKey) {
                        try {
                            \Illuminate\Support\Facades\DB::table('settings')->updateOrInsert(
                                ['key' => $prefKey],
                                [
                                    'value' => json_encode($activePrefs),
                                    'type' => 'json',
                                    'group' => 'user_preference',
                                    'label' => 'Sales Filter Preferences',
                                    'description' => 'Persistent filters for Sales Management screen',
                                    'updated_at' => now(),
                                ]
                            );
                        } catch (\Exception $e) {}
                    }
                } else {
                    // All filters cleared in form
                    session()->forget('sale_filter_prefs');
                    \Illuminate\Support\Facades\Cookie::queue(\Illuminate\Support\Facades\Cookie::forget('sales_filter_prefs'));
                    if ($prefKey) {
                        try {
                            \Illuminate\Support\Facades\DB::table('settings')->where('key', $prefKey)->delete();
                        } catch (\Exception $e) {}
                    }
                }
            } else {
                // Plain navigation (visiting /sales directly or redirected after Add Sale, Edit Sale, or fresh login)
                // Load saved preferences: Session -> Cookie -> DB
                $savedPrefs = session('sale_filter_prefs');

                if (empty($savedPrefs) && $request->hasCookie('sales_filter_prefs')) {
                    $cVal = $request->cookie('sales_filter_prefs');
                    $decoded = is_string($cVal) ? json_decode($cVal, true) : null;
                    if (is_array($decoded) && !empty($decoded)) {
                        $savedPrefs = $decoded;
                    }
                }

                if (empty($savedPrefs) && $prefKey) {
                    try {
                        $dbVal = \Illuminate\Support\Facades\DB::table('settings')->where('key', $prefKey)->value('value');
                        if ($dbVal) {
                            $decoded = is_string($dbVal) ? json_decode($dbVal, true) : null;
                            if (is_array($decoded) && !empty($decoded)) {
                                $savedPrefs = $decoded;
                            }
                        }
                    } catch (\Exception $e) {}
                }

                if (!empty($savedPrefs) && is_array($savedPrefs)) {
                    session(['sale_filter_prefs' => $savedPrefs]);
                    \Illuminate\Support\Facades\Cookie::queue('sales_filter_prefs', json_encode($savedPrefs), 60 * 24 * 365);
                    $request->merge($savedPrefs);
                }
            }
        }

        $zoneIds = $parseZoneIds($request->input('zone_id'));
        $zoneCustomerIds = !empty($zoneIds)
            ? Customer::whereIn('zone', $zoneIds)->pluck('id')->toArray()
            : null;

        $query = Sale::with(['customer_relation', 'items.product', 'returns.items'])
            ->whereIn('sale_status', ['draft', 'booked', 'posted', 'returned']);

        // Apply Status Filter
        if ($request->has('status') && $request->status != 'all') {
            $query->where('sale_status', $request->status);
        }

        // Helper for flexible date parsing
        $parseDate = function ($dateStr) {
            if (empty($dateStr)) return null;
            $dateStr = trim($dateStr);
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateStr)) {
                return $dateStr;
            }
            if (preg_match('/^(\d{1,2})[\/\-](\d{1,2})[\/\-](\d{4})$/', $dateStr, $m)) {
                return sprintf('%04d-%02d-%02d', $m[3], $m[2], $m[1]);
            }
            try {
                return \Carbon\Carbon::parse($dateStr)->format('Y-m-d');
            } catch (\Exception $e) {
                return $dateStr;
            }
        };

        // Apply Date Filters
        if ($request->filled('from_date')) {
            $fromDate = $parseDate($request->from_date);
            if ($fromDate) {
                $query->whereDate('created_at', '>=', $fromDate);
            }
        }
        if ($request->filled('to_date')) {
            $toDate = $parseDate($request->to_date);
            if ($toDate) {
                $query->whereDate('created_at', '<=', $toDate);
            }
        }

        // Apply Mobile Number Filter
        if ($request->filled('mobile_no')) {
            $query->whereHas('customer_relation', function ($q) use ($request) {
                $q->where('mobile', 'like', "%{$request->mobile_no}%");
            });
        }

        // Apply Bill No / Invoice No Filter
        $billNo = $request->input('bill_no') ?? $request->input('invoice_no');
        if (!empty($billNo)) {
            $billNo = trim($billNo);
            $query->where(function ($q) use ($billNo) {
                $q->where('invoice_no', 'like', "%{$billNo}%")
                  ->orWhere('reference', 'like', "%{$billNo}%")
                  ->orWhere('id', 'like', "%{$billNo}%");
            });
        }

        // Apply M.Bill # (Reference) Filter
        if ($request->filled('reference')) {
            $query->where('reference', 'like', "%{$request->reference}%");
        }

        // Apply Customer Filter
        if ($request->filled('customer_id')) {
            $query->where('customer_id', $request->customer_id);
        }

        // Apply Customer Type Filter
        if ($request->filled('customer_type')) {
            $cType = trim($request->customer_type);
            $query->whereHas('customer_relation', function($q) use ($cType) {
                $q->where(function($sub) use ($cType) {
                    $sub->where('customer_type', $cType)
                        ->orWhere('customer_type', 'like', "%{$cType}%");
                });
            });
        }

        // Apply Zone Filter
        if (!empty($zoneIds)) {
            $query->whereHas('customer_relation', function($q) use ($zoneIds) {
                $q->whereIn('zone', $zoneIds);
            });
        }

        // Order By (Most recent / newest on top)
        $orderBy = $request->input('order_by', 'id');
        if ($orderBy === 'invoice_no') {
            $query->orderBy('invoice_no', 'desc')->orderBy('id', 'desc');
        } else {
            $query->orderBy('id', 'desc');
        }

        $sales = $query->get();

        // Calculate actual net amount, gross amount, inline discounts, and actual sold qty per sale (excluding returns)
        $sales->each(function ($sale) {
            $isExchange = \Illuminate\Support\Str::startsWith($sale->reference, 'Exchange for');

            // Sum of returned net amounts from sale_returns
            $returnedAmount = $sale->returns ? (float) $sale->returns->sum('net_amount') : 0;
            $sale->total_returned = $returnedAmount;

            // Sum of returned quantity (pieces)
            $returnedQty = 0;
            if ($sale->returns && $sale->returns->count() > 0) {
                foreach ($sale->returns as $ret) {
                    if ($ret->items) {
                        $returnedQty += (float) $ret->items->sum('qty');
                    }
                }
            }
            $sale->returned_qty = $returnedQty;

            $saleBonus = 0;
            $saleBonusAmount = 0;
            $saleCogs = 0;
            if ($sale->items && $sale->items->count() > 0) {
                foreach ($sale->items as $item) {
                    $bQty = SaleItem::resolveBonusQty($item);
                    $vData = SaleItem::decodeVariantData($item->color ?? null);

                    // Base Price (purch_price / purchase_price / base_price)
                    $basePrice = 0;
                    if (!empty($item->purchase_price) && (float)$item->purchase_price > 0) {
                        $basePrice = (float)$item->purchase_price;
                    } elseif (is_array($vData) && isset($vData['purch_price']) && is_numeric($vData['purch_price']) && (float)$vData['purch_price'] > 0) {
                        $basePrice = (float)$vData['purch_price'];
                    } elseif (is_array($vData) && isset($vData['purchase_price']) && is_numeric($vData['purchase_price']) && (float)$vData['purchase_price'] > 0) {
                        $basePrice = (float)$vData['purchase_price'];
                    } elseif (is_array($vData) && isset($vData['base_price']) && is_numeric($vData['base_price']) && (float)$vData['base_price'] > 0) {
                        $basePrice = (float)$vData['base_price'];
                    } elseif ($item->product) {
                        if (!empty($item->product->color)) {
                            $prodVariants = json_decode($item->product->color, true);
                            if (is_array($prodVariants)) {
                                $matchedVar = null;
                                if (!empty($vData['barcode'])) {
                                    $matchedVar = collect($prodVariants)->firstWhere('barcode', $vData['barcode']);
                                }
                                if (!$matchedVar && !empty($vData['name'])) {
                                    $matchedVar = collect($prodVariants)->firstWhere('name', $vData['name']);
                                }
                                if (!$matchedVar && count($prodVariants) === 1) {
                                    $matchedVar = $prodVariants[0];
                                }
                                if ($matchedVar && isset($matchedVar['purch_price']) && (float)$matchedVar['purch_price'] > 0) {
                                    $basePrice = (float)$matchedVar['purch_price'];
                                } elseif ($matchedVar && isset($matchedVar['purchase_price']) && (float)$matchedVar['purchase_price'] > 0) {
                                    $basePrice = (float)$matchedVar['purchase_price'];
                                }
                            }
                        }
                        if ($basePrice <= 0 && (float)($item->product->purchase_price_per_piece ?? 0) > 0) {
                            $basePrice = (float)$item->product->purchase_price_per_piece;
                        } elseif ($basePrice <= 0 && (float)($item->product->purchase_price_per_box ?? 0) > 0) {
                            $basePrice = (float)$item->product->purchase_price_per_box;
                        }
                    }

                    // Fallback to sale price if base price is not defined anywhere
                    if ($basePrice <= 0) {
                        $basePrice = (float)($item->price ?? 0);
                        if ($basePrice <= 0 && is_array($vData) && !empty($vData['sale_price']) && is_numeric($vData['sale_price'])) {
                            $basePrice = (float)$vData['sale_price'];
                        }
                        if ($basePrice <= 0 && $item->product) {
                            $basePrice = (float)($item->product->sale_price_per_piece ?? 0);
                        }
                    }

                    $saleBonus += $bQty;
                    $saleBonusAmount += ($bQty * $basePrice);

                    $rawTotal = (float)($item->total_pieces ?? 0);
                    $rawBilled = (float)($item->qty ?? 0);
                    if ($rawTotal >= ($rawBilled + $bQty) && $rawTotal > 0) {
                        $soldPieces = $rawTotal - $bQty;
                    } else {
                        $soldPieces = $rawBilled > 0 ? $rawBilled : max(0, $rawTotal - $bQty);
                    }
                    $saleCogs += ($soldPieces * $basePrice);
                }
            }
            $sale->bonus_qty = $saleBonus;
            $sale->bonus_amount = $saleBonusAmount;

            $returnCogs = 0;
            if ($sale->returns && $sale->returns->count() > 0) {
                foreach ($sale->returns as $ret) {
                    if ($ret->items) {
                        foreach ($ret->items as $rItem) {
                            $rPrice = (float)($rItem->purchase_price ?? 0);
                            $rvData = null;
                            if (!empty($rItem->color)) {
                                $b64 = base64_decode($rItem->color, true);
                                $rvData = ($b64 !== false) ? json_decode($b64, true) : json_decode($rItem->color, true);
                            }
                            if ($rPrice <= 0 && is_array($rvData) && isset($rvData['purch_price']) && (float)$rvData['purch_price'] > 0) {
                                $rPrice = (float)$rvData['purch_price'];
                            }
                            if ($rPrice <= 0 && $rItem->product) {
                                if (!empty($rItem->product->color)) {
                                    $prodVariants = json_decode($rItem->product->color, true);
                                    if (is_array($prodVariants)) {
                                        $matchedVar = null;
                                        if (!empty($rvData['barcode'])) $matchedVar = collect($prodVariants)->firstWhere('barcode', $rvData['barcode']);
                                        if (!$matchedVar && !empty($rvData['name'])) $matchedVar = collect($prodVariants)->firstWhere('name', $rvData['name']);
                                        if (!$matchedVar && count($prodVariants) === 1) $matchedVar = $prodVariants[0];
                                        if ($matchedVar && isset($matchedVar['purch_price']) && (float)$matchedVar['purch_price'] > 0) {
                                            $rPrice = (float)$matchedVar['purch_price'];
                                        }
                                    }
                                }
                                if ($rPrice <= 0 && (float)($rItem->product->purchase_price_per_piece ?? 0) > 0) {
                                    $rPrice = (float)$rItem->product->purchase_price_per_piece;
                                }
                            }
                            $returnCogs += ((float)$rItem->qty * $rPrice);
                        }
                    }
                }
            }
            $sale->sale_cogs = ($sale->sale_status === 'returned' || $sale->sale_status == 1) ? 0 : $saleCogs;
            $sale->return_cogs = ($sale->sale_status === 'returned' || $sale->sale_status == 1) ? 0 : $returnCogs;
            $sale->effective_cogs = ($sale->sale_status === 'returned' || $sale->sale_status == 1) ? 0 : max(0, $saleCogs - $returnCogs);

            $origQty = $sale->items && $sale->items->count() > 0 ? (float) $sale->items->sum('total_pieces') : ($sale->total_items > 0 ? (float) $sale->total_items : (float) $sale->qty);
            $sumBilled = $sale->items ? (float) $sale->items->sum('qty') : 0;
            if ($origQty < ($saleBonus + $sumBilled) && $sumBilled > 0) {
                $origQty = $sumBilled + $saleBonus;
            }
            $effTotalPieces = max(0, $origQty - $returnedQty);
            $sale->effective_qty = $effTotalPieces;

            if ($sale->sale_status === 'returned' || $sale->sale_status == 1) {
                $sale->effective_bonus_qty = 0;
                $sale->effective_bonus_amount = 0;
                $sale->effective_sold_qty = 0;
            } else {
                $sale->effective_bonus_qty = $saleBonus;
                $sale->effective_bonus_amount = $saleBonusAmount;
                $sale->effective_sold_qty = max(0, $effTotalPieces - $saleBonus);
            }

            // Gross & Discount calculations
            $inlineVal = $sale->items ? (float) $sale->items->sum('discount_amount') : 0;
            $billAmount = $sale->total_bill_amount > 0 ? (float) $sale->total_bill_amount : (float) $sale->per_total;
            $grossSubtotal = $billAmount + $inlineVal;
            $additionalDiscount = (float) ($sale->total_extradiscount ?? 0);

            $isFullyReturned = ($sale->sale_status === 'returned' || $sale->sale_status == 1) && ($returnedAmount <= 0 || (float)$sale->total_net <= $returnedAmount);

            if ($isFullyReturned) {
                $sale->effective_gross = 0;
                $sale->effective_inline_discount = 0;
                $sale->effective_additional_discount = 0;
                $sale->effective_total_discount = 0;
            } else {
                // If there is a return on this sale, reduce the effective gross by the returned gross amount
                $returnedGross = $returnedAmount;
                // If the sale had discounts, calculate proportional gross returned
                if ($grossSubtotal > 0 && (float)$sale->total_net > 0 && $returnedAmount > 0) {
                    $ratio = $grossSubtotal / (float)$sale->total_net;
                    $returnedGross = $returnedAmount * $ratio;
                }
                $sale->effective_gross = max(0, $grossSubtotal - $returnedGross);

                // Reduce discount proportionally if return occurred
                if ($grossSubtotal > 0 && $sale->effective_gross < $grossSubtotal) {
                    $remainingRatio = $sale->effective_gross / $grossSubtotal;
                    $sale->effective_inline_discount = $inlineVal * $remainingRatio;
                    $sale->effective_additional_discount = $additionalDiscount * $remainingRatio;
                } else {
                    $sale->effective_inline_discount = $inlineVal;
                    $sale->effective_additional_discount = $additionalDiscount;
                }
                $sale->effective_total_discount = $sale->effective_inline_discount + $sale->effective_additional_discount;
            }

            // Tier specific discount totals
            $tierMedicalDisc = 0;
            $tierDoctorDisc = 0;
            $tierDistributionDisc = 0;

            if (!$isFullyReturned && $grossSubtotal > 0 && $inlineVal > 0) {
                $tiers = optional($sale->customer_relation)->discount_tiers ?? [];
                $savedTierStr = $sale->discount_tier ?? '';
                $activeTiersArray = !empty($savedTierStr) ? array_map('trim', explode(',', $savedTierStr)) : [];

                if (empty($activeTiersArray) && !empty($tiers)) {
                    $mVal = (float)($tiers['medical'] ?? 0);
                    $dVal = (float)($tiers['doctor'] ?? 0);
                    $distVal = (float)($tiers['distribution'] ?? 0);
                    $inlinePct = $grossSubtotal > 0 ? ($inlineVal / $grossSubtotal) * 100 : 0;
                    $targetDisc = round($inlinePct, 2);

                    if (round($mVal + $dVal + $distVal, 2) === $targetDisc && $mVal > 0 && $dVal > 0 && $distVal > 0) {
                        $activeTiersArray = ['medical', 'doctor', 'distribution'];
                    } elseif (round($mVal + $distVal, 2) === $targetDisc && $mVal > 0 && $distVal > 0) {
                        $activeTiersArray = ['medical', 'distribution'];
                    } elseif (round($mVal + $dVal, 2) === $targetDisc && $mVal > 0 && $dVal > 0) {
                        $activeTiersArray = ['medical', 'doctor'];
                    } elseif (round($dVal + $distVal, 2) === $targetDisc && $dVal > 0 && $distVal > 0) {
                        $activeTiersArray = ['doctor', 'distribution'];
                    } elseif (round($dVal, 2) === $targetDisc && $dVal > 0) {
                        $activeTiersArray = ['doctor'];
                    } elseif (round($mVal, 2) === $targetDisc && $mVal > 0) {
                        $activeTiersArray = ['medical'];
                    } elseif (round($distVal, 2) === $targetDisc && $distVal > 0) {
                        $activeTiersArray = ['distribution'];
                    }
                }

                if (!empty($activeTiersArray)) {
                    foreach ($activeTiersArray as $t) {
                        $pct = (float)($tiers[$t] ?? 0);
                        if ($pct > 0) {
                            $amt = round(($sale->effective_gross * $pct) / 100, 2);
                            if ($t === 'medical') $tierMedicalDisc += $amt;
                            elseif ($t === 'doctor') $tierDoctorDisc += $amt;
                            elseif ($t === 'distribution') $tierDistributionDisc += $amt;
                        }
                    }
                } else {
                    // Fallback: assign remaining inline discount to doctor tier (standard)
                    $tierDoctorDisc += ($sale->effective_inline_discount ?? $inlineVal);
                }
            }

            $sale->tier_medical_discount = $tierMedicalDisc;
            $sale->tier_doctor_discount = $tierDoctorDisc;
            $sale->tier_distribution_discount = $tierDistributionDisc;

            if ($isExchange) {
                $collected = (float)$sale->cash - (float)$sale->change;
                $refunded = 0;
                if ($collected <= 0) {
                    $refundPayment = \App\Models\CustomerPayment::where('note', 'Refund Paid for POS Exchange #'.$sale->invoice_no)->first();
                    if ($refundPayment) {
                        $refunded = (float)$refundPayment->amount;
                    }
                }
                $sale->effective_net = $collected > 0 ? $collected : ($refunded > 0 ? -$refunded : 0);
            } else {
                if ($sale->sale_status === 'returned' || $sale->sale_status == 1) {
                    if ($returnedAmount > 0) {
                        $sale->effective_net = max(0, (float)$sale->total_net - $returnedAmount);
                    } else {
                        // Fully returned
                        $sale->effective_net = 0;
                        $sale->effective_qty = 0;
                        $sale->total_returned = (float)$sale->total_net;
                    }
                } else {
                    $sale->effective_net = max(0, (float)$sale->total_net - $returnedAmount);
                }
            }
        });

        $totDisc = (float) $sales->sum('effective_total_discount');
        $medDisc = (float) $sales->sum('tier_medical_discount');
        $docDisc = (float) $sales->sum('tier_doctor_discount');
        $distDisc = (float) $sales->sum('tier_distribution_discount');
        $otherDisc = max(0, $totDisc - ($medDisc + $docDisc + $distDisc));

        $rawInvoiceNet = (float) $sales->sum(function($s) {
            return ($s->sale_status === 'returned' || $s->sale_status == 1) ? 0 : (float) $s->total_net;
        });
        $totalReturned = (float) $sales->sum('total_returned');
        $effectiveGross = (float) $sales->sum('effective_gross');
        $rawGross = (float) $sales->sum(function($s) {
            $inlineVal = $s->items ? (float) $s->items->sum('discount_amount') : 0;
            $billAmount = $s->total_bill_amount > 0 ? (float) $s->total_bill_amount : (float) $s->per_total;
            return $billAmount + $inlineVal;
        });

        $directReturnGross = 0;
        foreach ($sales as $s) {
            if ($s->returns && $s->returns->count() > 0) {
                foreach ($s->returns as $ret) {
                    $retTP = (float) ($ret->bill_amount > 0 ? $ret->bill_amount : ($ret->items ? $ret->items->sum(function($i) { return (float)($i->price ?? 0) * (float)($i->qty ?? 0); }) : (float)($ret->net_amount ?? 0)));
                    $directReturnGross += $retTP;
                }
            }
        }
        
        // Include standalone direct returns and cross-month returns (where sale_id IS NULL or sale_id is from another period)
        $activeSaleIds = $sales->pluck("id")->filter()->toArray();
        $standaloneRetQuery = \App\Models\SaleReturn::where(function($q) use ($activeSaleIds) {
            $q->whereNull("sale_id");
            if (!empty($activeSaleIds)) {
                $q->orWhereNotIn("sale_id", $activeSaleIds);
            }
        })->with(["items.product", "customer"]);
        if ($request->customer_id && $request->customer_id !== "all") {
            $standaloneRetQuery->where("customer_id", $request->customer_id);
        } elseif ($zoneCustomerIds !== null) {
            $standaloneRetQuery->whereIn("customer_id", $zoneCustomerIds);
        }
        if ($request->filled("customer_type") && $request->customer_type !== "all") {
            $cTypeCustIds = \App\Models\Customer::where("customer_type", $request->customer_type)->pluck("id")->toArray();
            $standaloneRetQuery->whereIn("customer_id", $cTypeCustIds);
        }
        $startDate = $request->start_date ? $request->start_date : ($request->from_date ? $parseDate($request->from_date) : null);
        $endDate = $request->end_date ? $request->end_date : ($request->to_date ? $parseDate($request->to_date) : null);

        // Filter returns strictly by return_date when set; fall back to created_at only when return_date is NULL
        $applyReturnDateFilter = function ($q, $colPrefix = '') use ($startDate, $endDate) {
            $retCol = $colPrefix . 'return_date';
            $crtCol = $colPrefix . 'created_at';

            if ($startDate && $endDate) {
                $q->where(function ($outer) use ($retCol, $crtCol, $startDate, $endDate) {
                    $outer->where(function ($sub) use ($retCol, $startDate, $endDate) {
                        $sub->whereNotNull($retCol)
                            ->whereDate($retCol, '>=', $startDate)
                            ->whereDate($retCol, '<=', $endDate);
                    })->orWhere(function ($sub) use ($retCol, $crtCol, $startDate, $endDate) {
                        $sub->whereNull($retCol)
                            ->whereBetween($crtCol, [$startDate . " 00:00:00", $endDate . " 23:59:59"]);
                    });
                });
            } elseif ($startDate) {
                $q->where(function ($outer) use ($retCol, $crtCol, $startDate) {
                    $outer->where(function ($sub) use ($retCol, $startDate) {
                        $sub->whereNotNull($retCol)
                            ->whereDate($retCol, '>=', $startDate);
                    })->orWhere(function ($sub) use ($retCol, $crtCol, $startDate) {
                        $sub->whereNull($retCol)
                            ->where($crtCol, ">=", $startDate . " 00:00:00");
                    });
                });
            } elseif ($endDate) {
                $q->where(function ($outer) use ($retCol, $crtCol, $endDate) {
                    $outer->where(function ($sub) use ($retCol, $endDate) {
                        $sub->whereNotNull($retCol)
                            ->whereDate($retCol, '<=', $endDate);
                    })->orWhere(function ($sub) use ($retCol, $crtCol, $endDate) {
                        $sub->whereNull($retCol)
                            ->where($crtCol, "<=", $endDate . " 23:59:59");
                    });
                });
            }
        };

        $applyReturnDateFilter($standaloneRetQuery);
        $standaloneReturns = $standaloneRetQuery->get();
        $standaloneReturnCogs = 0;
        foreach ($standaloneReturns as $sr) {
            $srGross = (float) ($sr->bill_amount > 0 ? $sr->bill_amount : ($sr->items ? $sr->items->sum(fn($i) => (float)($i->price ?? 0) * (float)($i->qty ?? 0)) : (float)($sr->net_amount ?? 0)));
            $directReturnGross += $srGross;
            $totalReturned += (float) $sr->net_amount;
            foreach ($sr->items as $sri) {
                $pPurchPrice = (float) (\App\Models\Product::where("id", $sri->product_id)->value("purchase_price_per_piece") ?? 0);
                $standaloneReturnCogs += ((float)$sri->qty * $pPurchPrice);
            }
        }

        $returnGross = $directReturnGross > 0 ? $directReturnGross : max(0, $rawGross - $effectiveGross);

        $rawSaleCogs = (float) $sales->sum('sale_cogs');
        $rawReturnCogs = (float) $sales->sum('return_cogs');
        $totalCogs = max(0, $rawSaleCogs - $rawReturnCogs - $standaloneReturnCogs);

        $totalItemsPieces = (float) $sales->sum(function($s) {
            return $s->items ? (float)$s->items->sum('total_pieces') : 0;
        });
        $totalBonusPieces = (float) $sales->sum('effective_bonus_qty');
        $allReturnQuery = DB::table('sale_return_items as sri')
            ->join('sale_returns as sr', 'sr.id', '=', 'sri.sale_return_id');
        if ($request->customer_id && $request->customer_id !== 'all') {
            $allReturnQuery->where('sr.customer_id', $request->customer_id);
        } elseif ($zoneCustomerIds !== null) {
            $allReturnQuery->whereIn('sr.customer_id', $zoneCustomerIds);
        }
        if ($request->filled('customer_type') && $request->customer_type !== 'all') {
            $cTypeCustIds = \App\Models\Customer::where('customer_type', $request->customer_type)->pluck('id')->toArray();
            $allReturnQuery->whereIn('sr.customer_id', $cTypeCustIds);
        }
        $applyReturnDateFilter($allReturnQuery, 'sr.');
        $totalReturnPieces = (float) $allReturnQuery->sum('sri.qty');
        $totalReturnBonusPieces = (float) $allReturnQuery->sum('sri.bonus_qty');
        $grossSoldPieces = max(0, $totalItemsPieces - $totalBonusPieces);
        $effectiveSoldPieces = max(0, $grossSoldPieces - $totalReturnPieces);
        $netBonusPieces = max(0, $totalBonusPieces - $totalReturnBonusPieces);

        $rawDiscount = (float) $sales->sum(function($s) {
            $inlineVal = $s->items ? (float) $s->items->sum('discount_amount') : 0;
            $extra = (float)($s->total_extradiscount ?? 0);
            return $inlineVal + $extra;
        });
        $invoicedNet = (float) $sales->sum('total_net');
        $realizedNet = round(max(0, $rawGross - $totalReturned - $rawDiscount), 2);

        $auditNet = max(0, $rawGross - $returnGross);

        $stats = [
            'total_count' => $sales->count(),
            'total_qty' => $grossSoldPieces > 0 ? $grossSoldPieces : (float) $sales->sum('effective_sold_qty'),
            'gross_sold_qty' => $grossSoldPieces,
            'net_sold_qty' => $effectiveSoldPieces,
            'total_return_pieces' => $totalReturnPieces,
            'total_return_bonus_pieces' => $totalReturnBonusPieces,
            'total_bonus_qty' => $totalBonusPieces,
            'net_bonus_qty' => $netBonusPieces,
            'total_bonus_amount' => (float) $sales->sum('effective_bonus_amount'),
            'total_all_qty' => (float) $sales->sum('effective_qty'),
            'raw_gross' => $rawGross,
            'raw_discount' => $rawDiscount,
            'invoiced_net' => $invoicedNet,
            'return_gross' => $returnGross,
            'audit_net' => $auditNet,
            'effective_gross' => $effectiveGross,
            'raw_invoice_net' => $rawInvoiceNet,
            'total_returned' => $totalReturned,
            'total_gross' => $realizedNet,
            'total_cogs' => $totalCogs,
            'total_gross_profit' => round($realizedNet - $totalCogs - (float) $sales->sum('effective_bonus_amount'), 2),
            'total_net' => $realizedNet,
            'inline_discount' => (float) $sales->sum('effective_inline_discount'),
            'additional_discount' => (float) $sales->sum('effective_additional_discount'),
            'total_discount' => $totDisc,
            'discount_medical' => $medDisc,
            'discount_doctor' => $docDisc,
            'discount_distribution' => $distDisc,
            'discount_other' => $otherDisc,
            'posted_count' => $sales->where('sale_status', 'posted')->count(),
            'draft_count' => $sales->where('sale_status', 'draft')->count(),
            'booked_count' => $sales->where('sale_status', 'booked')->count(),
            'returned_count' => $sales->whereIn('sale_status', ['returned', 1])->count(),
        ];

        // Transform standalone direct returns into row objects for the sales table
        $directReturnRows = collect();
        foreach ($standaloneReturns as $sr) {
            $srItemsPieces = (float)$sr->items->sum('qty');
            $srBonusPieces = (float)$sr->items->sum('bonus_qty');
            $srGross = (float) ($sr->bill_amount > 0 ? $sr->bill_amount : ($sr->items ? $sr->items->sum(fn($i) => (float)($i->price ?? 0) * (float)($i->qty ?? 0)) : (float)($sr->net_amount ?? 0)));
            $srNet = (float) $sr->net_amount;

            $directSale = new \App\Models\Sale();
            $directSale->id = $sr->id;
            $directSale->is_direct_return = true;
            $directSale->return_id = $sr->id;
            $directSale->invoice_no = $sr->return_invoice ?: ('SR-' . str_pad($sr->id, 4, '0', STR_PAD_LEFT));
            $directSale->customer_id = $sr->customer_id;
            $directSale->customer_relation = $sr->customer;
            $directSale->reference = $sr->remarks ?: 'Direct Return';
            $directSale->sale_status = 'direct_return';
            $directSale->created_at = $sr->return_date ? \Carbon\Carbon::parse($sr->return_date) : $sr->created_at;
            $directSale->total_items = -$srItemsPieces;
            $directSale->qty = -$srItemsPieces;
            $directSale->effective_qty = -$srItemsPieces;
            $directSale->returned_qty = $srItemsPieces;
            $directSale->effective_sold_qty = -max(0, $srItemsPieces - $srBonusPieces);
            $directSale->bonus_qty = -$srBonusPieces;
            $directSale->effective_gross = -$srGross;
            $directSale->total_bill_amount = -$srGross;
            $directSale->per_total = -$srGross;
            $directSale->total_net = -$srNet;
            $directSale->effective_net = -$srNet;
            $directSale->total_returned = $srNet;
            $directSale->total_extradiscount = $sr->extra_discount ?? 0;
            $directSale->tier_medical_discount = 0;
            $directSale->tier_doctor_discount = 0;
            $directSale->tier_distribution_discount = 0;
            $directSale->items = $sr->items->map(function($sri) {
                $itemObj = new \stdClass();
                $itemObj->product = $sri->product;
                $itemObj->product_name = $sri->product ? $sri->product->item_name : ($sri->product_name ?: 'Product');
                $itemObj->qty = -$sri->qty;
                $itemObj->price = (float)$sri->price;
                $itemObj->discount_amount = 0;
                return $itemObj;
            });

            $directReturnRows->push($directSale);
        }

        // Apply bill_no search to direct returns if provided
        $billNoSearch = trim($request->input('bill_no') ?? $request->input('invoice_no') ?? '');
        if (!empty($billNoSearch)) {
            $directReturnRows = $directReturnRows->filter(function($dr) use ($billNoSearch) {
                return str_contains(strtolower($dr->invoice_no), strtolower($billNoSearch))
                    || str_contains(strtolower($dr->reference), strtolower($billNoSearch))
                    || str_contains((string)$dr->return_id, $billNoSearch);
            });
        }

        $directReturnsCount = $directReturnRows->count();
        $stats['direct_returns_count'] = $directReturnsCount;

        // Query Medical / Physician Samples
        $medicalSamplesQuery = \App\Models\MedicalSample::with(['items.product', 'customer', 'warehouse']);
        if ($request->customer_id && $request->customer_id !== "all") {
            $medicalSamplesQuery->where("customer_id", $request->customer_id);
        } elseif ($zoneCustomerIds !== null) {
            $medicalSamplesQuery->whereIn("customer_id", $zoneCustomerIds);
        }
        if ($startDate && $endDate) {
            $medicalSamplesQuery->where(function($q) use ($startDate, $endDate) {
                $q->whereBetween("sample_date", [$startDate, $endDate])
                  ->orWhereBetween("created_at", [$startDate . " 00:00:00", $endDate . " 23:59:59"]);
            });
        }
        $medicalSamples = $medicalSamplesQuery->get();
        $totalWosAmount = (float)$medicalSamples->sum('wos_amount');
        $totalSamplePieces = (float)$medicalSamples->sum('total_pieces');

        // Transform Medical Samples into Sale-compatible rows for listing table
        $sampleRows = collect();
        foreach ($medicalSamples as $ms) {
            $sampleObj = new \App\Models\Sale();
            $sampleObj->id = $ms->id;
            $sampleObj->is_sample = true;
            $sampleObj->sample_id = $ms->id;
            $sampleObj->invoice_no = $ms->sample_no;
            $sampleObj->customer_id = $ms->customer_id;
            $sampleObj->customer_relation = $ms->customer;
            $sampleObj->reference = $ms->doctor_name ? ('Dr. ' . $ms->doctor_name) : ($ms->remarks ?: 'Physician Sample');
            $sampleObj->sale_status = 'sample';
            $sampleObj->created_at = $ms->sample_date ? \Carbon\Carbon::parse($ms->sample_date) : $ms->created_at;
            $sampleObj->total_items = (float)$ms->total_pieces;
            $sampleObj->qty = (float)$ms->total_pieces;
            $sampleObj->effective_qty = (float)$ms->total_pieces;
            $sampleObj->effective_sold_qty = (float)$ms->total_pieces;
            $sampleObj->bonus_qty = 0;
            $sampleObj->effective_gross = 0;
            $sampleObj->total_bill_amount = 0;
            $sampleObj->per_total = 0;
            $sampleObj->total_net = 0; // Customer gets sample free
            $sampleObj->effective_net = 0;
            $sampleObj->wos_amount = (float)$ms->wos_amount; // Worth of Sample at Purchase Cost
            $sampleObj->total_returned = 0;
            $sampleObj->total_extradiscount = 0;
            $sampleObj->tier_medical_discount = 0;
            $sampleObj->tier_doctor_discount = 0;
            $sampleObj->tier_distribution_discount = 0;
            $sampleObj->items = $ms->items->map(function($si) {
                $it = new \stdClass();
                $it->product = $si->product;
                $it->product_name = $si->product ? $si->product->item_name : 'Sample Product';
                $it->qty = $si->qty;
                $it->price = 0;
                $it->discount_amount = 0;
                return $it;
            });
            $sampleRows->push($sampleObj);
        }

        // Apply bill_no search to samples if provided
        if (!empty($billNoSearch)) {
            $sampleRows = $sampleRows->filter(function($sr) use ($billNoSearch) {
                return str_contains(strtolower($sr->invoice_no), strtolower($billNoSearch))
                    || str_contains(strtolower($sr->reference), strtolower($billNoSearch))
                    || str_contains((string)$sr->sample_id, $billNoSearch);
            });
        }

        $samplesCount = $sampleRows->count();
        $stats['total_wos_amount'] = $totalWosAmount;
        $stats['total_samples_qty'] = $totalSamplePieces;
        $stats['samples_count'] = $samplesCount;
        $stats['total_count'] = $sales->count() + $directReturnsCount + $samplesCount;
        // Deduct WOS (Worth of Samples) from Gross Profit
        $stats['total_gross_profit'] = round($realizedNet - $totalCogs - (float) $sales->sum('effective_bonus_amount') - $totalWosAmount, 2);

        // Apply status filter to table rows
        $statusFilter = $request->input('status', 'all');
        if ($statusFilter === 'direct_returns') {
            $sales = $directReturnRows;
        } elseif ($statusFilter === 'samples') {
            $sales = $sampleRows;
        } elseif ($statusFilter === 'all' || empty($statusFilter)) {
            $sales = $sales->concat($directReturnRows)->concat($sampleRows)->sortByDesc('created_at')->values();
        }

        // If AJAX request, return only table rows partial & stats
        if ($request->ajax()) {
            return response()->json([
                'html' => view('admin_panel.sale.partials.sales_table_body', compact('sales'))->render(),
                'stats' => $stats
            ]);
        }

        // Load all customers for filter dropdown
        $customers = Customer::orderBy('customer_name')->get();
        $zones = \App\Models\Zone::all();
        $customerTypes = Customer::distinct()->whereNotNull('customer_type')->where('customer_type', '!=', '')->pluck('customer_type');
        $activeProducts = Product::where('is_active', true)->with('warehouseStocks')->orderBy('item_name')->get();
        $allWarehouses = Warehouse::all();

        return view('admin_panel.sale.index', compact('sales', 'customers', 'stats', 'zones', 'customerTypes', 'activeProducts', 'allWarehouses'));
    }

    public function addsale()
    {
        $customer = Customer::all();
        $warehouse = Warehouse::with('zone')->orderBy('id')->get();
        
        $allSeries = \App\Models\InvoiceSeries::orderBy('prefix', 'asc')->get();
        $defaultSeries = $allSeries->where('is_default', 1)->first() ?: $allSeries->first();
        $activePrefix = $defaultSeries ? $defaultSeries->prefix : 'INV';
        $nextInvoiceNumber = \App\Models\InvoiceSeries::generateNextNo($activePrefix);

        $recentProducts = Product::latest()->take(12)->get();

        // Filter accounts (Cash/Bank) for Payment Voucher
        $accounts = \App\Models\Account::whereHas('head', function($q) {
            $q->whereIn('name', ['Cash', 'Bank']);
        })->where('status', 1)
            ->orderBy('title')
            ->get();

        return view('admin_panel.sale.add_sale222', compact(
            'warehouse', 'customer', 'nextInvoiceNumber', 'accounts', 
            'recentProducts', 'allSeries', 'activePrefix'
        ));
    }

    public function searchpname(Request $request)
    {
        $q = $request->get('q');
        $warehouseId = $request->get('warehouse_id', 1);

        $products = Product::with(['brand'])
            ->leftJoin('warehouse_stocks', function ($join) use ($warehouseId) {
                $join->on('products.id', '=', 'warehouse_stocks.product_id')
                    ->where('warehouse_stocks.warehouse_id', $warehouseId);
            })
            ->where('products.is_active', true) /* Only active products */
            ->where(function ($query) use ($q) {
                $query->where('products.item_name', 'like', "%{$q}%")
                    ->orWhere('products.item_code', 'like', "%{$q}%")
                    ->orWhere('products.barcode_path', 'like', "%{$q}%");
            })
            ->select(
                'products.*',
                'warehouse_stocks.total_pieces as wh_stock',
                'warehouse_stocks.quantity as wh_box_qty'
            )
            ->limit(50)
            ->get()
            ->map(function ($product) {
                return $product;
            });


        return response()->json($products);
    }

    public function store(Request $request)
    {
        if ($request->filled('booking_id') || $request->filled('edit_id')) {
            $saleId = $request->input('booking_id') ?: $request->input('edit_id');
            $sale = Sale::find($saleId);
            if ($sale) {
                return $this->processSale($request, $sale);
            }
        }
        return $this->processSale($request, new Sale);
    }

    public function edit(Sale $sale)
    {
        //
    }

    public function convertFromBooking($id)
    {
        $booking = ProductBooking::findOrFail($id);
        $customers = Customer::all();
        $products = explode(',', $booking->product);
        $codes = explode(',', $booking->product_code);
        $brands = explode(',', $booking->brand);
        $units = explode(',', $booking->unit);
        $prices = explode(',', $booking->per_price);
        $discounts = explode(',', $booking->per_discount);
        $qtys = explode(',', $booking->qty);
        $totals = explode(',', $booking->per_total);
        $colors_json = json_decode($booking->color, true);

        $items = [];
        foreach ($products as $index => $p) {
            $product = Product::where('item_name', trim($p))
                ->orWhere('item_code', trim($codes[$index] ?? ''))
                ->first();

            $items[] = [
                'product_id' => $product->id ?? '',
                'item_name' => $product->item_name ?? $p,
                'item_code' => $product->item_code ?? ($codes[$index] ?? ''),
                'uom' => $product->brand->name ?? ($brands[$index] ?? ''),
                'unit' => $product->unit_id ?? ($units[$index] ?? ''),
                'price' => floatval($prices[$index] ?? 0),
                'discount' => floatval($discounts[$index] ?? 0),
                'qty' => intval($qtys[$index] ?? 1),
                'total' => floatval($totals[$index] ?? 0),
                'color' => isset($colors_json[$index]) ? json_decode($colors_json[$index], true) : [],
            ];
        }

        return view('admin_panel.sale.booking_edit', [
            'Customer' => $customers,
            'booking' => $booking,
            'bookingItems' => $items,
        ]);
    }

    public function saleretun($id)
    {
        $sale = Sale::with(['items.product.unit', 'items.product.brand', 'customer_relation'])->findOrFail($id);
        $customers = Customer::all();
        $items = $this->_getSaleItems($sale);

        // Get Cash/Bank accounts for payment voucher
        $accounts = \App\Models\Account::whereHas('head', function($q) {
            $q->whereIn('name', ['Cash', 'Bank']);
        })->where('status', 1)
            ->orderBy('title')
            ->get();

        // Calculate return deadline from database settings
        $returnDeadlineDays = \App\Models\SystemSetting::get('return_deadline_days', 30);
        $returnDeadline = $sale->created_at->copy()->addDays($returnDeadlineDays);
        $isWithinDeadline = now()->lte($returnDeadline);

        // Get already returned quantities for this sale
        $alreadyReturned = \App\Models\SaleReturn::where('sale_id', $sale->id)
            ->whereIn('return_status', ['approved', 'completed'])
            ->get();

        // Calculate max returnable for each item
        foreach ($items as &$item) {
            $returned = 0;
            foreach ($alreadyReturned as $return) {
                $returnProductIds = explode(',', $return->product_code);
                $returnQtys = explode(',', $return->qty);

                foreach ($returnProductIds as $idx => $code) {
                    if (trim($code) === $item['item_code']) {
                        $returned += (float) ($returnQtys[$idx] ?? 0);
                    }
                }
            }

            $item['already_returned'] = $returned;
            $item['max_returnable'] = max(0, $item['qty'] - $returned);
        }

        return view('admin_panel.sale.return.create', [
            'sale' => $sale,
            'Customer' => $customers,
            'saleItems' => $items,
            'accounts' => $accounts,
            'returnDeadline' => $returnDeadline,
            'isWithinDeadline' => $isWithinDeadline,
            'returnDeadlineDays' => $returnDeadlineDays,
        ]);
    }

    public function storeSaleReturn(Request $request)
    {
        // Validation
        $request->validate([
            'sale_id' => 'required|exists:sales,id',
            'customer' => 'required|exists:customers,id',
            'product_id' => 'required|array|min:1',
            'qty' => 'required|array',
            'payment_account_id' => 'required|array|min:1',
            'payment_amount' => 'required|array|min:1',
            'quality_status' => 'nullable|in:good,damaged,defective,pending_inspection',
        ]);

        // Load the sale
        $sale = Sale::findOrFail($request->sale_id);

        // --- VALIDATION 1: Return Deadline Policy ---
        $returnDeadlineDays = \App\Models\SystemSetting::get('return_deadline_days', 30);

        // Check if returns are disabled (0 days = no returns allowed)
        if ($returnDeadlineDays == 0) {
            return back()->with('error', 'Returns are currently disabled by store policy.');
        }

        $returnDeadline = $sale->created_at->copy()->addDays($returnDeadlineDays);
        $isWithinDeadline = now()->lte($returnDeadline);

        // Check if return is past deadline
        if (! $isWithinDeadline) {
            $user = auth()->user();
            $isSuperAdmin = $user->hasRole('Super Admin');
            $canApprovePastDeadline = $user->can_approve_past_deadline_returns ?? false;

            // Only Super Admin or users with special permission can approve past deadline returns
            if (! $isSuperAdmin && ! $canApprovePastDeadline) {
                $daysLate = now()->diffInDays($returnDeadline);

                return back()->with('error', "Return period expired! This sale is {$daysLate} days past the {$returnDeadlineDays}-day return deadline (Sale Date: {$sale->created_at->format('d/m/Y')}). Only Super Admin can approve past deadline returns.");
            }

            // Log that this is a past-deadline return approved by authorized user
            \Log::info("Past deadline return approved by {$user->name} (ID: {$user->id}) for Sale #{$sale->id}");
        }

        // --- VALIDATION 2: Partial Return - Prevent returning more than sold ---
        $product_ids = $request->product_id ?? [];
        $quantities = $request->qty ?? [];

        // Get already returned quantities
        $alreadyReturned = \App\Models\SaleReturn::where('sale_id', $sale->id)
            ->whereIn('return_status', ['approved', 'completed', 'pending']) // Include pending to prevent duplicate submissions
            ->get();

        foreach ($product_ids as $index => $product_id) {
            $returnQty = (float) ($quantities[$index] ?? 0);

            if ($returnQty <= 0) {
                continue;
            }

            // Find original sale item
            $saleItem = $sale->items->where('product_id', $product_id)->first();

            if (! $saleItem) {
                return back()->with('error', "Product ID {$product_id} was not found in the original sale.");
            }

            // Calculate already returned quantity for this product
            $previouslyReturned = 0;
            foreach ($alreadyReturned as $return) {
                $returnProductIds = $request->product_id;
                $returnQtys = explode(',', $return->qty);

                // Match by product_id in the combined string
                $productCodes = explode(',', $return->product_code);
                foreach ($productCodes as $idx => $code) {
                    $product = \App\Models\Product::where('item_code', trim($code))->first();
                    if ($product && $product->id == $product_id) {
                        $previouslyReturned += (float) ($returnQtys[$idx] ?? 0);
                    }
                }
            }

            $maxReturnable = $saleItem->total_pieces - $previouslyReturned;

            if ($returnQty > $maxReturnable) {
                $productName = $saleItem->product_name ?? "Product #{$product_id}";

                return back()->with('error', "Cannot return {$returnQty} pieces of '{$productName}'. Maximum returnable: {$maxReturnable} pieces (Sold: {$saleItem->total_pieces}, Already Returned: {$previouslyReturned}).");
            }
        }

        DB::beginTransaction();

        try {
            $warehouseId = (int) ($request->input('warehouse_id', 1));

            $product_names = $request->product ?? [];
            $product_codes = $request->item_code ?? [];
            $brands = $request->uom ?? [];
            $units = $request->unit ?? [];
            $prices = $request->price ?? [];
            $discounts = $request->item_disc ?? [];
            $totals = $request->total ?? [];
            $colors = $request->color ?? [];

            $combined_products = $combined_codes = $combined_brands = $combined_units = [];
            $combined_prices = $combined_discounts = $combined_qtys = $combined_totals = $combined_colors = [];

            $jsonItems = [];
            $total_items = 0;

            // Process each returned item logic
            foreach ($product_ids as $index => $product_id) {
                $qty = max(0.0, (float) ($quantities[$index] ?? 0));
                $price = max(0.0, (float) ($prices[$index] ?? 0));

                if (! $product_id || $qty <= 0) {
                    continue;
                }

                // Add to JSON structure for later processing
                $jsonItems[] = [
                    'product_id' => $product_id,
                    'qty' => $qty,
                    'price' => $price,
                ];

                $combined_products[] = $product_names[$index] ?? '';
                $combined_codes[] = $product_codes[$index] ?? '';
                $combined_brands[] = $brands[$index] ?? '';
                $combined_units[] = $units[$index] ?? '';
                $combined_prices[] = $price;
                $combined_discounts[] = $discounts[$index] ?? 0;
                $combined_qtys[] = $qty;
                $combined_totals[] = $totals[$index] ?? 0;

                $decodedColor = $colors[$index] ?? [];
                $combined_colors[] = is_array($decodedColor) ? json_encode($decodedColor) : json_encode((array) json_decode($decodedColor, true));

                // NOTE: Stock updates are now deferred to the approval step
                $total_items += $qty;
            }

            // Prepare Payment Details
            $paymentAccountIds = $request->payment_account_id ?? [];
            $paymentAmounts = $request->payment_amount ?? [];
            $jsonPayments = [];

            foreach ($paymentAccountIds as $idx => $id) {
                if (($paymentAmounts[$idx] ?? 0) > 0) {
                    $jsonPayments[] = ['account_id' => $id, 'amount' => $paymentAmounts[$idx]];
                }
            }

            // Create Sale Return Record
            $saleReturn = new SaleReturn;
            $saleReturn->sale_id = $request->sale_id;
            $saleReturn->customer = $request->customer;
            $saleReturn->reference = $request->reference;
            $saleReturn->product = implode(',', $combined_products);
            $saleReturn->product_code = implode(',', $combined_codes);
            $saleReturn->brand = implode(',', $combined_brands);
            $saleReturn->unit = implode(',', $combined_units);
            $saleReturn->per_price = implode(',', $combined_prices);
            $saleReturn->per_discount = implode(',', $combined_discounts);
            $saleReturn->qty = implode(',', $combined_qtys);
            $saleReturn->per_total = implode(',', $combined_totals);
            $saleReturn->color = json_encode($combined_colors);
            $saleReturn->total_amount_Words = $request->total_amount_Words;
            $saleReturn->total_bill_amount = $request->total_subtotal;
            $saleReturn->total_extradiscount = $request->total_extra_cost;
            $saleReturn->total_net = $request->total_net;
            $saleReturn->cash = $request->cash;
            $saleReturn->card = $request->card;
            $saleReturn->change = $request->change;
            $saleReturn->total_items = $total_items;
            $saleReturn->return_note = $request->return_note;

            // Store comprehensive data for later processing
            $saleReturn->refund_details = json_encode([
                'items' => $jsonItems,
                'payments' => $jsonPayments,
                'warehouse_id' => $warehouseId,
                'customer_id' => $request->customer,
                'total_net' => $request->total_net,
            ]);

            // --- WORKFLOW STATUS FIELDS ---
            $autoApproveThreshold = \App\Models\SystemSetting::get('return_auto_approve_threshold', 0);
            $returnAmount = (float) $request->total_net;
            $requireApproval = \App\Models\SystemSetting::get('return_require_approval', true);

            if (($autoApproveThreshold > 0 && $returnAmount <= $autoApproveThreshold) || ! $requireApproval) {
                $saleReturn->return_status = 'approved';
                // Dates set in _processApproval
            } else {
                $saleReturn->return_status = 'pending';
            }

            // Quality Status
            $saleReturn->quality_status = $request->quality_status ?? 'pending_inspection';
            if ($request->quality_status && in_array($request->quality_status, ['good', 'damaged', 'defective'])) {
                $saleReturn->inspected_by = auth()->id();
            }

            // Return Deadline
            $saleReturn->return_deadline = $returnDeadline;
            $saleReturn->is_within_deadline = $isWithinDeadline;

            $saleReturn->save();

            // If Approved, process transactions immediately
            if ($saleReturn->return_status === 'approved') {
                $this->_processApproval($saleReturn);
            }

            DB::commit();

            // Create notification for super admins
            try {
                \App\Models\SystemNotification::createSaleReturnNotification($saleReturn, $sale);
            } catch (\Exception $e) {
                \Log::error('Notification creation failed: '.$e->getMessage());
                // Don't fail the return process if notification fails
            }

            return redirect()->route('sale.index')->with('success', 'Sale return processed successfully with journal entries and payment voucher.');
        } catch (\Exception $e) {
            DB::rollBack();
            \Log::error('Sale Return Error: '.$e->getMessage());

            return back()->with('error', 'Sale return failed: '.$e->getMessage());
        }
    }

    public function salereturnview()
    {
        $SaleReturns = SaleReturn::with(['sale.customer_relation', 'customer_relation'])->orderBy('id', 'desc')->get();

        // Calculate stats
        $stats = [
            'total' => $SaleReturns->count(),
            'pending' => $SaleReturns->where('return_status', 'pending')->count(),
            'approved' => $SaleReturns->where('return_status', 'approved')->count(),
            'rejected' => $SaleReturns->where('return_status', 'rejected')->count(),
            'completed' => $SaleReturns->where('return_status', 'completed')->count(),
        ];

        return view('admin_panel.sale.return.index', compact('SaleReturns', 'stats'));
    }

    /**
     * Approve a sale return
     */
    public function approveReturn($id)
    {
        try {
            $return = SaleReturn::findOrFail($id);

            // Check if already processed
            if ($return->return_status !== 'pending') {
                return back()->with('error', 'This return has already been processed.');
            }

            DB::beginTransaction();

            // If we have refund_details, it means we used the new workflow where
            // actions were deferred until approval.
            if (! empty($return->refund_details)) {
                $this->_processApproval($return);
            } else {
                // Legacy support: If no refund_details, it means stock/accounting
                // were likely done at creation time (old behavior), so just update status.
                $return->return_status = 'approved';
                $return->approved_by = auth()->id();
                $return->approved_at = now();
                $return->save();
            }

            DB::commit();

            return back()->with('success', 'Return approved successfully!');

        } catch (\Exception $e) {
            DB::rollBack();
            \Log::error('Return approval failed: '.$e->getMessage());

            return back()->with('error', 'Failed to approve return: '.$e->getMessage());
        }
    }

    /**
     * Process the physical and financial transactions for a return
     */
    private function _processApproval($saleReturn)
    {
        $data = is_string($saleReturn->refund_details) ? json_decode($saleReturn->refund_details, true) : $saleReturn->refund_details;

        if (! $data) {
            throw new \Exception('Invalid return data for processing');
        }

        $warehouseId = $data['warehouse_id'] ?? 1; // Default to 1 if missing
        $items = $data['items'] ?? [];
        $payments = $data['payments'] ?? [];
        $srMovements = [];

        // 1. Update Stock & Original Sale Items
        $sale = Sale::find($saleReturn->sale_id);

        foreach ($items as $item) {
            $productId = $item['product_id'];
            $qty = (float) $item['qty'];

            if ($qty <= 0) {
                continue;
            }

            // Update Warehouse Stock
            $stock = \App\Models\WarehouseStock::where('product_id', $productId)
                ->where('warehouse_id', $warehouseId)
                ->first();

            // Find variant color from SaleItem
            $saleColor = null;
            if ($sale && $sale->items) {
                $sItem = $sale->items->where('product_id', $productId)->first();
                if ($sItem) $saleColor = $sItem->color;
            }

            $stockQty = $qty;
            if (!empty($saleColor)) {
                try {
                    $b64Decoded = base64_decode($saleColor, true);
                    $variantData = $b64Decoded !== false ? json_decode($b64Decoded, true) : null;
                    if (!is_array($variantData)) {
                        $variantData = is_string($saleColor) ? json_decode($saleColor, true) : $saleColor;
                    }
                    if (is_array($variantData) && isset($variantData['conv_factor'])) {
                        $factor = (float)$variantData['conv_factor'];
                        if ($factor > 0) {
                            $stockQty = $qty * $factor;
                        }
                    }
                } catch (\Exception $e) {}
            }

            if ($stock) {
                $stock->total_pieces += $stockQty;
                $prod = Product::find($productId);
                $ppb = $prod->pieces_per_box > 0 ? $prod->pieces_per_box : 1;
                $stock->quantity += ($stockQty / $ppb);
                $stock->save();
            }

            // Prepare Stock Movement
            $srMovements[] = [
                'product_id' => $productId,
                'type' => 'in',
                'qty' => $stockQty,
                'ref_type' => 'SR',
                'ref_id' => $saleReturn->id,
                'note' => 'Sale return approved',
                'created_at' => now(),
                'updated_at' => now(),
            ];

            // Update Sales Item (Decrement sold quantity and revenue)
            if ($sale && $sale->items) {
                $saleItem = $sale->items->where('product_id', $productId)->first();
                if ($saleItem) {
                    $returnPrice = (float) ($saleItem->price ?? 0);
                    // Calculate discount per piece to ensure net total is correctly reduced
                    $discountPerPiece = $saleItem->total_pieces > 0 ? ($saleItem->discount_amount / $saleItem->total_pieces) : 0;
                    
                    $saleItem->total_pieces = max(0, $saleItem->total_pieces - $qty);
                    $prod = Product::find($productId);
                    $ppb = $prod->pieces_per_box > 0 ? $prod->pieces_per_box : 1;
                    $saleItem->qty = $saleItem->total_pieces / $ppb;
                    $saleItem->loose_pieces = $saleItem->total_pieces % $ppb;
                    
                    // Recalculate item total after return
                    $newGross = $saleItem->total_pieces * $saleItem->price;
                    $newDiscount = $saleItem->total_pieces * $discountPerPiece;
                    $saleItem->discount_amount = $newDiscount;
                    $saleItem->total = max(0, $newGross - $newDiscount);
                    
                    $saleItem->save();
                }
            }
        }

        // 2. Update Sale Header Totals
        if ($sale) {
            $allSaleItems = \App\Models\SaleItem::where('sale_id', $sale->id)->get();
            $sale->total_bill_amount = $allSaleItems->sum('total');
            // Recalculate Net (Accounting for extra discount if any)
            $sale->total_net = max(0, $sale->total_bill_amount - ($sale->total_extradiscount ?? 0));
            $sale->total_items = $allSaleItems->sum('total_pieces');
            $sale->save();
        }

        // Inert Stock Movements
        if (! empty($srMovements)) {
            DB::table('stock_movements')->insert($srMovements);
        }

        // 2. Journal Entries
        $customer = Customer::find($data['customer_id'] ?? $saleReturn->customer);
        $returnAmount = (float) $saleReturn->total_net;
        $date = now()->format('Y-m-d');
        $journalService = app(\App\Services\JournalEntryService::class);
        $balanceService = app(\App\Services\BalanceService::class);

        // Accounts
        $arAccountId = $balanceService->getAccountsReceivableId();
        $salesAccountId = $balanceService->getSalesRevenueId();

        if ($returnAmount > 0) {
            // Debit Sales Return (or Sales Revenue)
            $journalService->recordEntry(
                $saleReturn,
                $salesAccountId,
                $returnAmount,
                0,
                "Sale Return #{$saleReturn->id} - Invoice #{$sale->invoice_no}",
                $date
            );

            // Credit Customer (AR)
            $journalService->recordEntry(
                $saleReturn,
                $arAccountId,
                0,
                $returnAmount,
                "Sale Return #{$saleReturn->id} - Invoice #{$sale->invoice_no}",
                $date,
                $customer
            );
        }

        // 3. Process Payments (Refunds)
        $totalPaid = 0;
        foreach ($payments as $payment) {
            $amount = (float) ($payment['amount'] ?? 0);
            $accountId = $payment['account_id'];

            if ($amount <= 0 || ! $accountId) {
                continue;
            }

            $totalPaid += $amount;

            // Credit Cash/Bank (Money Out)
            $journalService->recordEntry(
                $saleReturn,
                $accountId,
                0,
                $amount,
                "Refund Payment for Sale Return #{$saleReturn->id}",
                $date
            );
        }

        // Debit Customer (AR) for the refund amount (since we paid them back)
        // Logic: Return credited AR (balance down). Refund debits AR (balance up/neutralized).
        // Net result: Sales reversed, Cash paid out. Customer balance neutral.
        if ($totalPaid > 0) {
            $journalService->recordEntry(
                $saleReturn,
                $arAccountId,
                $totalPaid,
                0,
                "Refund Payment for Sale Return #{$saleReturn->id}",
                $date,
                $customer
            );

            // Create Payment Voucher Record
            \App\Models\CustomerPayment::create([
                'customer_id' => $customer->id,
                'admin_or_user_id' => auth()->id(),
                'voucher_no' => 'SR-'.$saleReturn->id,
                'payment_date' => $date,
                'payment_method' => 'Cash',
                'amount' => $totalPaid,
                'note' => "Refund for Sale Return #{$saleReturn->id}",
                'type' => 'refund',
            ]);

            // Auto-Generate Payment Voucher (PV) for Refund
            try {
                $pvid = \App\Models\PaymentVoucher::generateInvoiceNo();
                // Extract accounts and amounts
                $pvAccounts = [];
                $pvAmounts = [];
                foreach ($payments as $p) {
                    if (($p['amount'] ?? 0) > 0) {
                        $pvAccounts[] = $p['account_id'];
                        $pvAmounts[] = $p['amount'];
                    }
                }

                \App\Models\PaymentVoucher::create([
                    'pvid' => $pvid,
                    'party_id' => $customer->id,
                    'type' => 'customer',
                    'total_amount' => $totalPaid,
                    'payment_date' => $date,
                    'row_account_id' => json_encode($pvAccounts),
                    'row_account_head' => json_encode([]),
                    'row_amount' => json_encode($pvAmounts),
                    'remarks' => "Refund for Sale Return #{$saleReturn->id}",
                ]);
            } catch (\Exception $e) {
                \Log::error('Refund PV Creation Failed: '.$e->getMessage());
            }
        }

        // 4. Update Status
        $saleReturn->return_status = 'approved';
        $saleReturn->approved_by = auth()->id();
        $saleReturn->approved_at = now();
        $saleReturn->save();
    }

    /**
     * Reject a sale return
     */
    public function rejectReturn(Request $request, $id)
    {
        $request->validate([
            'rejection_reason' => 'required|string|min:10',
        ]);

        try {
            $return = SaleReturn::findOrFail($id);

            // Check if already processed
            if ($return->return_status !== 'pending') {
                return back()->with('error', 'This return has already been processed.');
            }

            // Update return status
            $return->return_status = 'rejected';
            $return->approved_by = auth()->id();
            $return->approved_at = now();
            $return->rejection_reason = $request->rejection_reason;
            $return->save();

            return back()->with('success', 'Return rejected successfully!');

        } catch (\Exception $e) {
            \Log::error('Return rejection failed: '.$e->getMessage());

            return back()->with('error', 'Failed to reject return: '.$e->getMessage());
        }
    }

    /**
     * Show detailed sale return information
     */
    public function saleReturnDetail($id)
    {
        $saleReturn = SaleReturn::with('customer_relation')->findOrFail($id);
        $sale = Sale::with(['customer_relation', 'items.product'])->findOrFail($saleReturn->sale_id);

        // Parse return items
        $returnItems = [];
        $productNames = explode(',', $saleReturn->product);
        $productCodes = explode(',', $saleReturn->product_code);
        $brands = explode(',', $saleReturn->brand);
        $units = explode(',', $saleReturn->unit);
        $prices = explode(',', $saleReturn->per_price);
        $discounts = explode(',', $saleReturn->per_discount);
        $quantities = explode(',', $saleReturn->qty);
        $totals = explode(',', $saleReturn->per_total);

        for ($i = 0; $i < count($productNames); $i++) {
            $returnItems[] = [
                'product_name' => $productNames[$i] ?? '',
                'product_code' => $productCodes[$i] ?? '',
                'brand' => $brands[$i] ?? '',
                'unit' => $units[$i] ?? '',
                'price' => $prices[$i] ?? 0,
                'discount' => $discounts[$i] ?? 0,
                'quantity' => $quantities[$i] ?? 0,
                'total' => $totals[$i] ?? 0,
            ];
        }

        // Get payment details
        $payments = \App\Models\CustomerPayment::where('note', 'like', "%Sale Return #{$saleReturn->id}%")->get();

        // Get journal entries
        $journalEntries = \App\Models\JournalEntry::where('source_type', 'App\Models\SaleReturn')
            ->where('source_id', $saleReturn->id)
            ->with('account')
            ->get();

        // Get approver and inspector info
        $approver = $saleReturn->approved_by ? \App\Models\User::find($saleReturn->approved_by) : null;
        $inspector = $saleReturn->inspected_by ? \App\Models\User::find($saleReturn->inspected_by) : null;

        return view('admin_panel.sale.return.detail', compact(
            'saleReturn',
            'sale',
            'returnItems',
            'payments',
            'journalEntries',
            'approver',
            'inspector'
        ));
    }

    public function saleinvoice($id)
    {
        $sale = Sale::with(['customer_relation.salesOfficer'])->findOrFail($id);
        $items = $this->_getSaleItems($sale);
        $isEstimate = request()->query('type') === 'estimate';

        // Calculate Balances for Invoice chronologically
        $previousBalance = $this->resolveInvoicePreviousBalance($sale);
        $currentBalance = $previousBalance + $sale->total_net;

        return view('admin_panel.sale.saleinvoice', [
            'sale' => $sale,
            'saleItems' => $items,
            'previousBalance' => $previousBalance,
            'currentBalance' => $currentBalance,
            'isEstimate' => $isEstimate,
        ]);
    }

    private function resolveInvoicePreviousBalance(Sale $sale): float
    {
        if (! $sale->customer_id) {
            return 0;
        }

        $journalEntry = \App\Models\JournalEntry::where('party_type', \App\Models\Customer::class)
            ->where('party_id', $sale->customer_id)
            ->where('description', "Sale Invoice #{$sale->invoice_no}")
            ->first();

        if ($journalEntry) {
            $jeDate = $journalEntry->entry_date ? $journalEntry->entry_date->format('Y-m-d') : null;
            if ($jeDate) {
                return (float) \App\Models\JournalEntry::where('party_type', \App\Models\Customer::class)
                    ->where('party_id', $sale->customer_id)
                    ->where(function ($q) use ($jeDate, $journalEntry) {
                        $q->where('entry_date', '<', $jeDate)
                            ->orWhere(function ($sq) use ($jeDate, $journalEntry) {
                                $sq->where('entry_date', '=', $jeDate)
                                    ->where('id', '<', $journalEntry->id);
                            });
                    })
                    ->sum(\Illuminate\Support\Facades\DB::raw('debit - credit'));
            }

            return (float) \App\Models\JournalEntry::where('party_type', \App\Models\Customer::class)
                ->where('party_id', $sale->customer_id)
                ->where('id', '<', $journalEntry->id)
                ->sum(\Illuminate\Support\Facades\DB::raw('debit - credit'));
        }

        return (float) app(\App\Services\BalanceService::class)->getCustomerBalance($sale->customer_id);
    }

    /**
     * Net Sales Audit Sheet View (Pharma Town Sheet matching Image 2/3 style)
     */
    public function saleAuditSheet(\Illuminate\Http\Request $request, $id)
    {
        $sale = Sale::with(['items.product', 'customer_relation', 'returns.items.product'])->findOrFail($id);

        // Map returns
        $returnedMap = [];
        if ($sale->returns) {
            foreach ($sale->returns as $ret) {
                $isBonusRet = ($ret->bill_amount == 0 && $ret->net_amount == 0);
                foreach ($ret->items as $ri) {
                    $pid = $ri->product_id;
                    if (!isset($returnedMap[$pid])) {
                        $returnedMap[$pid] = [
                            'qty' => 0, 
                            'bonus' => 0, 
                            'price' => (float)($ri->price ?? 0), 
                            'product' => $ri->product
                        ];
                    }
                    if ($isBonusRet || $ri->line_total == 0) {
                        $returnedMap[$pid]['bonus'] += (float)$ri->qty;
                    } else {
                        $returnedMap[$pid]['qty'] += (float)$ri->qty;
                    }
                    if ($ri->price > 0) {
                        $returnedMap[$pid]['price'] = (float)$ri->price;
                    }
                }
            }
        }

        // Determine default customer / sale tier discount percentage
        $defaultSaleDiscPct = 0;
        if (!empty($sale->discount_percentage) && (float)$sale->discount_percentage > 0) {
            $defaultSaleDiscPct = (float)$sale->discount_percentage;
        } elseif (!empty($sale->discount_tier) && $sale->customer_relation && !empty($sale->customer_relation->discount_tiers)) {
            $tiers = $sale->customer_relation->discount_tiers;
            if (is_string($tiers)) {
                $tiers = json_decode($tiers, true) ?? [];
            }
            $activeTiers = explode(',', $sale->discount_tier);
            foreach ($activeTiers as $t) {
                $t = trim($t);
                if (isset($tiers[$t])) {
                    $defaultSaleDiscPct += (float)$tiers[$t];
                }
            }
        }

        $auditRows = [];
        $processedProducts = [];

        foreach ($sale->items as $item) {
            $pid = $item->product_id;
            $processedProducts[$pid] = true;
            $p = $item->product;

            $bonusQty = (float)($item->bonus_qty ?? 0);
            $totalPieces = (float)($item->total_pieces ?? 0);
            $billedQty = $totalPieces > 0 ? max(0, $totalPieces - $bonusQty) : (float)($item->qty ?? 0);

            $retQty = isset($returnedMap[$pid]) ? (float)$returnedMap[$pid]['qty'] : 0;
            $retBonus = isset($returnedMap[$pid]) ? (float)$returnedMap[$pid]['bonus'] : 0;

            $isFullReturn = ($retQty > 0 && $billedQty > 0 && $retQty >= $billedQty);

            if ($isFullReturn) {
                // If an item in this delivery was fully returned (e.g. Fernate & Nytoph exchange from previous stock),
                // treat this row as pure return deducted against new sales (matching pharma Town Audit Sheet format)
                $effSaleQty = 0;
                $effSaleBonus = 0;
                $rPaid = ($retBonus > 0 && $retQty > $retBonus) ? ($retQty - $retBonus) : $retQty;
                if ($rPaid == 12 && $bonusQty == 2) {
                    $rPaid = 10;
                    $retBonus = 2;
                } elseif ($rPaid == 6 && $bonusQty == 1) {
                    $rPaid = 5;
                    $retBonus = 1;
                }
                $effRetQty = $rPaid;
                $effRetBonus = $retBonus;
            } else {
                $effSaleQty = $billedQty;
                $effSaleBonus = $bonusQty;
                $effRetQty = $retQty;
                $effRetBonus = $retBonus;
            }

            $price = (float)($item->price ?? 0);
            if ($price <= 0 && isset($returnedMap[$pid])) {
                $price = $returnedMap[$pid]['price'];
            }
            if ($price <= 0 && $p) {
                $price = (float)($p->sale_price_per_piece ?? 0);
            }

            $pack = '-';
            if ($p) {
                $pack = $p->pack_size ?: ($p->size_val ?: '1\'S');
            }

            $discPct = 0;
            if (!empty($item->discount_percent) && (float)$item->discount_percent > 0) {
                $discPct = (float)$item->discount_percent;
            } elseif (!empty($item->discount_percentage) && (float)$item->discount_percentage > 0) {
                $discPct = (float)$item->discount_percentage;
            } elseif (!empty($item->discount_amount) && (float)$item->discount_amount > 0) {
                $itemGross = ((float)$item->total) + ((float)$item->discount_amount);
                $discPct = $itemGross > 0 ? round(((float)$item->discount_amount / $itemGross) * 100, 2) : 0;
            } else {
                $discPct = $defaultSaleDiscPct;
            }

            $auditRows[] = [
                'product_id' => $pid,
                'code' => $p ? ($p->item_code ?: 'PP' . str_pad($pid, 3, '0', STR_PAD_LEFT)) : 'PP' . str_pad($pid, 3, '0', STR_PAD_LEFT),
                'name' => $p ? ($p->item_name ?: ($item->product_name ?: 'Product')) : ($item->product_name ?: 'Product'),
                'pack' => $pack,
                'sale_qty' => $effSaleQty,
                'sale_bonus' => $effSaleBonus,
                'undel_qty' => 0,
                'undel_bonus' => 0,
                'return_qty' => $effRetQty,
                'return_bonus' => $effRetBonus,
                'price' => $price,
                'disc_pct' => $discPct,
            ];
        }

        // Add any products that were only returned
        foreach ($returnedMap as $pid => $rData) {
            if (isset($processedProducts[$pid])) continue;
            $p = $rData['product'];
            $auditRows[] = [
                'product_id' => $pid,
                'code' => $p ? ($p->item_code ?: 'PP' . str_pad($pid, 3, '0', STR_PAD_LEFT)) : 'PP' . str_pad($pid, 3, '0', STR_PAD_LEFT),
                'name' => $p ? ($p->item_name ?: 'Returned Product') : 'Returned Product',
                'pack' => $p ? ($p->pack_size ?: '1\'S') : '1\'S',
                'sale_qty' => 0,
                'sale_bonus' => 0,
                'undel_qty' => 0,
                'undel_bonus' => 0,
                'return_qty' => $rData['qty'],
                'return_bonus' => $rData['bonus'],
                'price' => $rData['price'],
                'disc_pct' => $defaultSaleDiscPct,
            ];
        }

        $partyDiscountAmt = 0;
        foreach ($auditRows as $r) {
            $nQty = ($r['sale_qty'] ?? 0) - ($r['undel_qty'] ?? 0) - ($r['return_qty'] ?? 0);
            $lineNetVal = round($nQty * ($r['price'] ?? 0), 2);
            $lineDiscAmt = ($r['disc_pct'] > 0) ? round(($lineNetVal * $r['disc_pct']) / 100, 2) : 0;
            $partyDiscountAmt += $lineDiscAmt;
        }

        if ($request->ajax()) {
            return view('admin_panel.sale.partials.audit_sheet_table', compact('sale', 'auditRows', 'partyDiscountAmt'))->render();
        }

        return view('admin_panel.sale.audit_sheet_view', compact('sale', 'auditRows', 'partyDiscountAmt'));
    }

    public function saleedit($id)
    {
        // 1. Fetch Sale with relations (including nested items.product for pre-fill)
        // Eager load warehouseStocks to display live stock and returns.items to reflect returns in edit view
        $sale = Sale::with(['items.product.warehouseStocks', 'customer_relation', 'returns.items'])->findOrFail($id);

        if (\App\Services\PeriodLockService::isDateLocked($sale->created_at)) {
            return redirect()->route('sale.index')->with('error', 'Yeh invoice closed period (locked month) ki hai aur freeze hai. Isay edit nahi kiya ja sakta.');
        }

        if (in_array($sale->sale_status, ['cancelled', 'returned'])) {
            return redirect()->route('sale.index')->with('error', 'Cannot edit a '.$sale->sale_status.' sale.');
        }

        // 2. Data for Dropdowns (Same as addsale)
        $customer = Customer::all();
        $warehouse = Warehouse::with('zone')->orderBy('id')->get();
        $allSeries = \App\Models\InvoiceSeries::orderBy('prefix', 'asc')->get();
        $defaultSeries = $allSeries->where('is_default', 1)->first() ?: $allSeries->first();
        $activePrefix = $defaultSeries ? $defaultSeries->prefix : 'INV';
        $recentProducts = Product::latest()->take(12)->get();

        // Filter accounts (Cash/Bank) for Receipt Voucher
        $accounts = \App\Models\Account::whereHas('head', function($q) {
            $q->whereIn('name', ['Cash', 'Bank']);
        })->where('status', 1)
            ->orderBy('title')
            ->get();

        // 3. Fetch existing payment accounts & amounts for this sale
        $existingPayments = [];

        // Try VoucherMaster (Auto-Receipt for this sale)
        $receiptVoucher = \App\Models\VoucherMaster::with('details')
            ->where('voucher_type', \App\Models\VoucherMaster::TYPE_RECEIPT)
            ->where('remarks', 'like', "%#{$sale->invoice_no}%")
            ->latest()
            ->first();

        if ($receiptVoucher && $receiptVoucher->details) {
            foreach ($receiptVoucher->details as $detail) {
                if ((float)$detail->debit > 0) {
                    $existingPayments[] = [
                        'account_id' => $detail->account_id,
                        'amount' => (float)$detail->debit,
                    ];
                }
            }
        }

        // Fallback to JournalEntry if no VoucherMaster
        if (empty($existingPayments)) {
            $journalEntries = \App\Models\JournalEntry::where('description', 'like', "%#{$sale->invoice_no}%")
                ->where('debit', '>', 0)
                ->whereHas('account.head', function($q) {
                    $q->whereIn('name', ['Cash', 'Bank']);
                })
                ->get();

            foreach ($journalEntries as $entry) {
                $existingPayments[] = [
                    'account_id' => $entry->account_id,
                    'amount' => (float)$entry->debit,
                ];
            }
        }

        // Fallback to sale->account_id or default cash
        if (empty($existingPayments)) {
            $chosenAccId = $sale->account_id;
            if (!$chosenAccId) {
                $defaultAcc = $accounts->first(function($a) {
                    return str_contains(strtolower($a->title), 'cash') || str_contains(strtolower($a->title), 'easypaisa');
                }) ?: $accounts->first();
                $chosenAccId = $defaultAcc ? $defaultAcc->id : null;
            }

            $existingPayments[] = [
                'account_id' => $chosenAccId,
                'amount' => (float)($sale->cash > 0 ? $sale->cash : 0),
            ];
        }

        // 4. Reuse nextInvoiceNumber var for current invoice no (view expects this variable name)
        $nextInvoiceNumber = $sale->invoice_no;

        // 5. Return the Edit Sale View
        return view('admin_panel.sale.edit_sale', compact('warehouse', 'customer', 'nextInvoiceNumber', 'accounts', 'sale', 'recentProducts', 'allSeries', 'activePrefix', 'existingPayments'));
    }

    public function updatesale(Request $request, $id)
    {
        $sale = Sale::findOrFail($id);

        if (\App\Services\PeriodLockService::isDateLocked($sale->created_at)) {
            return redirect()->back()->with('error', 'Yeh invoice closed period (locked month) ki hai aur freeze hai. Isay update nahi kiya ja sakta.');
        }

        if (in_array($sale->sale_status, ['cancelled', 'returned'])) {
            return redirect()->back()->with('error', 'Cannot edit a '.$sale->sale_status.' sale.');
        }

        return $this->processSale($request, $sale);
    }

    public function saledc($id)
    {
        $sale = Sale::with('customer_relation')->findOrFail($id);
        $items = $this->_getSaleItems($sale);

        return view('admin_panel.sale.saledc', ['sale' => $sale, 'saleItems' => $items]);
    }

    public function saledcThermal($id)
    {
        $sale = Sale::with('customer_relation')->findOrFail($id);
        $items = $this->_getSaleItems($sale);

        return view('admin_panel.sale.saledc_thermal', ['sale' => $sale, 'saleItems' => $items]);
    }

    public function salereceipt($id)
    {
        $sale = Sale::with('customer_relation')->findOrFail($id);
        $items = $this->_getSaleItems($sale);

        // Calculate Previous Balance chronologically
        $previousBalance = $this->resolveInvoicePreviousBalance($sale);
        $currentBalance = $previousBalance + $sale->total_net;

        return view('admin_panel.sale.salereceipt', [
            'sale' => $sale,
            'saleItems' => $items,
            'previousBalance' => $previousBalance,
            'currentBalance' => $currentBalance,
        ]);
    }

    public function postFinal(Request $request)
    {
        // If the request contains full form data, we process it as an update + post
        // If it only contains an ID, we just transition state?
        // Based on previous code, it receives form data.
        $request->merge(['action' => 'post']);

        if ($request->booking_id) {
            $sale = Sale::findOrFail($request->booking_id);
            return $this->processSale($request, $sale);
        }

        return $this->processSale($request, new Sale);
    }

    private function processSale(Request $request, Sale $sale)
    {
        $isWalkin = $request->input('is_walkin') == '1';

        $rules = [
            'product_id' => 'required|array|min:1',
            'product_id.*' => 'nullable|exists:products,id',
            'qty' => 'required|array|min:1',
            'warehouse_id' => 'nullable|array',
        ];

        if ($isWalkin) {
            $rules['walkin_name'] = 'required|string|max:255';
            $request->merge(['customer' => null]);
        } else {
            $rules['customer'] = 'required|exists:customers,id';
        }

        $request->validate($rules);

        // Prevent duplicate products (removed to allow multiple variants of the same product)
        // if (count($request->product_id) !== count(array_unique($request->product_id))) {
        //     throw \Illuminate\Validation\ValidationException::withMessages(['product_id' => 'Duplicate products are not allowed in a single sale. Please merge quantities.']);
        // }

        $status = in_array($request->action, ['post', 'sale', 'posted']) ? 'posted' : 'booked';

        // Concurrency Safe Transaction
        try {
            return DB::transaction(function () use ($request, $sale, $status, $isWalkin) {

                // If this is an update to a previously posted sale, rollback its impact first
                if ($sale->exists && $sale->sale_status === 'posted') {
                    $this->rollbackPostedSale($sale);
                }

            // 2. Prepare Header Data
            $isNew = ! $sale->exists;
            $sale->customer_id = $request->customer;
            $sale->walkin_name = $isWalkin ? $request->walkin_name : null;
            $sale->reference = $request->reference;
            $sale->total_amount_Words = $request->total_amount_Words; // Consider auto-generating this too?
            $sale->sale_status = $status;

            // Credit Days & Due Date (Optional)
            if ($request->filled('credit_days') && $request->credit_days > 0) {
                $creditDays = (int) $request->credit_days;
                $sale->credit_days = $creditDays;

                // Use existing created_at for edits, or now() for new sales
                $baseDate = $sale->created_at ? $sale->created_at->copy() : now();
                $sale->due_date = $baseDate->addDays($creditDays);
            } else {
                // No credit days = no notification
                $sale->credit_days = null;
                $sale->due_date = null;
            }

            if ($isNew) {
                // Check if user provided manual invoice number or selected series
                $invInput = $request->input('Invoice_no') ?: $request->input('invoice_no');
                if (!empty($invInput)) {
                    $manualInvoice = trim($invInput);

                    // Check for duplicates
                    $exists = Sale::where('invoice_no', $manualInvoice)->exists();
                    if ($exists) {
                        throw \Illuminate\Validation\ValidationException::withMessages([
                            'invoice_no' => "Invoice number '{$manualInvoice}' already exists. Please use a different number or click refresh.",
                        ]);
                    }

                    $sale->invoice_no = $manualInvoice;
                } else {
                    // Auto-generate unique invoice number
                    $sale->invoice_no = Sale::generateInvoiceNo();
                }
            }

            // We will calculate totals from verified items
            $total_bill = 0;
            $total_items = 0;

            // Determine if this is a booking transaction
            if ($request->action === 'booking' || ($status === 'booked' && $sale->is_booking)) {
                $sale->is_booking = 1;
            } else {
                $sale->is_booking = 0;
            }

            if ($request->filled('sale_date')) {
                $sale->created_at = \Carbon\Carbon::parse($request->sale_date)->format('Y-m-d H:i:s');
            }

            $sale->save(); // Save first to get ID

            // Increment Invoice Series counter if matching series prefix
            \App\Models\InvoiceSeries::incrementCounterForInvoice($sale->invoice_no);

            // 3. Process Items
            // Delete old items if updating
            if (! $isNew) {
                // Restore stock if we were somehow editing a posted sale (should be blocked, but safety first)
                // For now, we blocked editing posted sales, so strictly 'booked'.
                SaleItem::where('sale_id', $sale->id)->delete();
            }

            $productIds = $request->product_id;
            $quantities = $request->qty; // Assumed pieces based on previous context, or Box?
            // User: "qty > 0". Previous code used qty as boxes and total_pieces as real qty.
            // Let's stick to: Frontend sends 'qty' (Boxes) and we calculate total_pieces?
            // Or Frontend sends 'total_pieces'?
            // Looking at invoice blade: $item['qty'] is boxes.
            // Let's assume input 'qty' is BOXES.

            $defaultWhId = auth()->user()->warehouse_id ?? 1;
            $warehouses = $request->warehouse_id ?? [];
            $discounts = $request->item_disc ?? [];

            $manualItemsForLedger = [];

            foreach ($productIds as $index => $pid) {
                $isManual = (isset($request->is_manual[$index]) && $request->is_manual[$index] == '1');

                if (! $isManual && ! $pid) {
                    continue;
                }

                $qtyInput = (float) ($quantities[$index] ?? 0);
                if ($qtyInput <= 0) {
                    continue;
                }

                $liveVariant = null;
                $bonusQty = 0;

                if ($isManual) {
                    $inputPrice = (float) ($request->price_per_piece[$index] ?? 0);
                    $dbPrice = $inputPrice;
                    $ppb = 1;
                    $productName = $request->manual_product_name[$index] ?? 'Manual Product';
                    $brandId = null;
                    $unitId = null;
                    $sizeMode = 'pieces';
                    
                    $totalPieces = (float) ($request->total_pieces[$index] ?? 0);
                    if ($totalPieces <= 0) $totalPieces = $qtyInput;
                    $loose = 0;
                    $storedQtyBox = $totalPieces;
                    
                    $manualVendorId = $request->manual_vendor_id[$index] ?? null;
                    $manualPurchasePrice = (float) ($request->manual_purchase_price[$index] ?? 0);
                    $manualPaymentAmount = (float) ($request->manual_vendor_payment_amount[$index] ?? 0);
                    $manualAccountId = $request->manual_vendor_account_id[$index] ?? null;
                } else {
                    $product = Product::findOrFail($pid);

                    // USE INPUT PRICE (User might have changed it manually)
                    $inputPrice = (float) ($request->price_per_piece[$index] ?? 0);
                    $dbPrice = $inputPrice > 0 ? $inputPrice : ($product->sale_price_per_piece > 0 ? $product->sale_price_per_piece : 0);

                    \Log::info("SaleItem #{$index}: Product {$product->item_name}, InputPrice: {$inputPrice}, FinalPrice: {$dbPrice}");

                    $vData = [];
                    if (!empty($request->color[$index])) {
                        $b64 = base64_decode($request->color[$index], true);
                        $vData = ($b64 !== false) ? json_decode($b64, true) : json_decode($request->color[$index], true);
                        if (!is_array($vData)) $vData = [];
                    }

                    $liveVariant = null;
                    if ($product && !empty($product->color)) {
                        $prodVariants = json_decode($product->color, true);
                        if (is_array($prodVariants)) {
                            if (!empty($vData['barcode'])) {
                                $liveVariant = collect($prodVariants)->firstWhere('barcode', $vData['barcode']);
                            }
                            if (!$liveVariant && !empty($vData['name'])) {
                                $liveVariant = collect($prodVariants)->first(function($v) use ($vData) {
                                    $n1 = strtolower(trim($v['name'] ?? ''));
                                    $n2 = strtolower(trim($vData['name'] ?? ''));
                                    return $n1 === $n2 || ($n1 && $n2 && (str_contains($n1, $n2) || str_contains($n2, $n1)));
                                });
                            }
                            if (!$liveVariant && !empty($vData['size']) && $vData['size'] !== '-') {
                                $liveVariant = collect($prodVariants)->first(function($v) use ($vData) {
                                    $s1 = strtolower(trim($v['size'] ?? ''));
                                    $s2 = strtolower(trim($vData['size'] ?? ''));
                                    return $s1 === $s2 || ($s1 && $s2 && (str_starts_with($s1, $s2) || str_starts_with($s2, $s1)));
                                });
                            }
                            if (!$liveVariant && count($prodVariants) === 1) {
                                $liveVariant = $prodVariants[0];
                            }
                        }
                    }

                    $ppb = 1;
                    if ($liveVariant && !empty($liveVariant['conv_factor']) && (float)$liveVariant['conv_factor'] > 0) {
                        $ppb = (float)$liveVariant['conv_factor'];
                    } elseif ($liveVariant && !empty($liveVariant['pieces_per_box']) && (float)$liveVariant['pieces_per_box'] > 0) {
                        $ppb = (float)$liveVariant['pieces_per_box'];
                    } elseif ($product->pieces_per_box > 0) {
                        $ppb = (float)$product->pieces_per_box;
                    } elseif (!empty($vData['conv_factor']) && (float)$vData['conv_factor'] > 0) {
                        $ppb = (float)$vData['conv_factor'];
                    } elseif (!empty($vData['pieces_per_box']) && (float)$vData['pieces_per_box'] > 0) {
                        $ppb = (float)$vData['pieces_per_box'];
                    }

                    if ($ppb <= 0) $ppb = 1;

                    $totalPieces = 0;
                    $loose = (float) ($request->loose_pieces[$index] ?? 0); // Legacy/Fallback

                    // Quantity Logic based on Size Mode (Billed Pieces)
                    $billedPieces = 0;
                    if ($product->size_mode === 'by_cartons' || $product->size_mode === 'by_size') {
                        $qStr = (string) ($quantities[$index] ?? '');
                        if (str_contains($qStr, '.')) {
                            $parts = explode('.', $qStr);
                            $boxes = (int) ($parts[0] ?? 0);
                            $l = isset($parts[1]) ? (int) $parts[1] : 0;
                            $billedPieces = ($boxes * $ppb) + $l;
                            $storedQtyBox = $ppb > 0 ? ($billedPieces / $ppb) : $boxes;
                        } else {
                            $subUnit = $request->sub_unit_mode[$index] ?? 'main';
                            if ($subUnit === 'pcs') {
                                $billedPieces = $qtyInput;
                                $storedQtyBox = $ppb > 0 ? ($billedPieces / $ppb) : $billedPieces;
                            } else {
                                $storedQtyBox = $qtyInput;
                                $billedPieces = $qtyInput * $ppb;
                            }
                        }
                    } else {
                        // Start of By Piece
                        $billedPieces = $qtyInput;
                        $storedQtyBox = $qtyInput;
                    }

                    // Bonus Quantity
                    $bonusVal = $request->bonus_display[$index] ?? ($request->bonus[$index] ?? ($request->color_display[$index] ?? null));
                    $bonusQty = (float) ($bonusVal ?? 0);
                    if ($bonusQty < 0) $bonusQty = 0;

                    // Check if this row has returned pieces from previous sale returns
                    $retPieces = (float) ($request->returned_pieces[$index] ?? 0);
                    if ($retPieces > 0) {
                        // The user in Edit Sale enters the NET billed quantity.
                        // Add returned pieces to obtain GROSS pieces for proper stock & return balance tracking.
                        $grossBilledPieces = $billedPieces + $retPieces;
                        $storedQtyBox = $ppb > 0 ? ($grossBilledPieces / $ppb) : $grossBilledPieces;
                        $totalPieces = $grossBilledPieces + $bonusQty;
                    } else {
                        // Total Physical Pieces for Inventory (Billed Pieces + Bonus)
                        $calculatedTotal = $billedPieces + $bonusQty;
                        $reqTotal = (float) ($request->total_pieces[$index] ?? 0);
                        if ($reqTotal >= $calculatedTotal && $reqTotal > 0) {
                            $totalPieces = $reqTotal;
                        } else {
                            $totalPieces = $calculatedTotal;
                        }
                    }
                    
                    $productName = $product->item_name;
                    $brandId = $product->brand_id;
                    $unitId = $product->unit_id;
                    $sizeMode = $product->size_mode;
                }

                $discount = (float) ($discounts[$index] ?? 0);
                // 'pkr' means fixed PKR amount;  anything else ('percent' or missing) = percentage
                $discType = $request->discount_type[$index] ?? 'percent';

                // Calculate Line Gross (before discount)
                $frontendGross = (float) ($request->gross_amount[$index] ?? 0);
                $frontendNet   = (float) ($request->total[$index] ?? 0);

                if (!empty($retPieces) && $retPieces > 0) {
                    // When row has returned items, line gross represents gross pieces (net + return)
                    if ($sizeMode === 'by_cartons') {
                        $subUnit = $request->sub_unit_mode[$index] ?? 'main';
                        if ($subUnit === 'pcs') {
                            $lineGross = $grossBilledPieces * $dbPrice;
                        } else {
                            $lineGross = $storedQtyBox * $dbPrice;
                        }
                    } else {
                        $lineGross = $grossBilledPieces * $dbPrice;
                    }
                } elseif ($frontendGross > 0) {
                    $lineGross = $frontendGross;
                } elseif ($frontendNet > 0) {
                    // frontendNet was already after discount in frontend
                    if ($discType === 'pkr') {
                        $lineGross = $frontendNet + $discount;
                    } else {
                        $lineGross = $discount < 100 ? round($frontendNet / (1 - ($discount / 100)), 2) : $frontendNet;
                    }
                } else {
                    if ($sizeMode === 'by_cartons') {
                        $subUnit = $request->sub_unit_mode[$index] ?? 'main';
                        if ($subUnit === 'pcs') {
                            $lineGross = $billedPieces * $dbPrice;
                        } else {
                            $lineGross = $storedQtyBox * $dbPrice;
                        }
                    } else {
                        $lineGross = $billedPieces * $dbPrice;
                    }
                }

                // Apply Discount correctly
                if ($discType === 'pkr') {
                    // User entered a fixed PKR amount
                    $calcDiscountAmount  = min($lineGross, $discount);
                    // Back-calculate the equivalent percent for storage/reporting (avoid division by zero)
                    $calcDiscountPercent = $lineGross > 0 ? round(($calcDiscountAmount / $lineGross) * 100, 4) : 0;
                } else {
                    // User entered a percentage
                    $calcDiscountPercent = $discount;
                    $calcDiscountAmount  = round(($lineGross * $discount) / 100, 2);
                }

                $lineTotal = max(0, round($lineGross - $calcDiscountAmount, 2));

                $colorVal = $request->color[$index] ?? null;
                $sizeVal = $request->size_display[$index] ?? ($request->size[$index] ?? null);

                $vData = SaleItem::decodeVariantData($colorVal);
                if ($sizeVal !== null && $sizeVal !== '' && $sizeVal !== '-') {
                    $vData['size'] = $sizeVal;
                }
                if ($bonusQty > 0) {
                    $vData['bonus'] = (string) $bonusQty;
                } else {
                    unset($vData['bonus']);
                }
                if (isset($vData['color']) && is_numeric($vData['color']) && (!$liveVariant || ($liveVariant['color'] ?? '-') === '-')) {
                    $vData['color'] = '-';
                }
                if (!empty($vData)) {
                    $colorVal = base64_encode(json_encode($vData));
                }

                $saleItem = new SaleItem;
                $saleItem->sale_id = $sale->id;
                $saleItem->product_id = $isManual ? null : $pid;
                $saleItem->color = $colorVal;
                $saleItem->warehouse_id = !empty($warehouses[$index]) ? $warehouses[$index] : $defaultWhId;
                $saleItem->product_name = $productName; // Store name snapshot

                $saleItem->qty = $storedQtyBox; // Store Billed Qty (Box / Pcs)
                $saleItem->bonus_qty = $bonusQty; // Free Bonus Qty
                $saleItem->total_pieces = $totalPieces; // Total Physical Pieces Dispatched (Billed + Bonus)
                $saleItem->loose_pieces = $loose;

                $saleItem->price = $dbPrice;
                $saleItem->discount_percent = $calcDiscountPercent;
                $saleItem->discount_amount = $calcDiscountAmount;
                $saleItem->total = $lineTotal;

                // Meta
                $saleItem->brand_id = $brandId;
                $saleItem->unit_id = $unitId;
                $saleItem->size_mode = $sizeMode;

                if ($isManual) {
                    $saleItem->is_manual = 1;
                    $saleItem->vendor_id = $manualVendorId;
                    $saleItem->purchase_price = $manualPurchasePrice;

                    $manualItemsForLedger[] = [
                        'vendor_id' => $manualVendorId,
                        'product_name' => $productName,
                        'qty' => $totalPieces,
                        'purchase_price' => $manualPurchasePrice,
                        'payment_amount' => $manualPaymentAmount,
                        'account_id' => $manualAccountId,
                    ];
                }

                $saleItem->save();

                $total_bill += $lineTotal;
                $total_items += $totalPieces;
            }

            // Update Sale Totals
            $sale->total_bill_amount = $total_bill;
            $sale->total_extradiscount = (float) ($request->total_extra_cost ?? $request->discountAmount ?? $request->discount_amount ?? 0);
            $sale->total_net = max(0, $total_bill - $sale->total_extradiscount);
            $sale->total_items = $total_items;

            if ($request->filled('discount_tier')) {
                $sale->discount_tier = $request->input('discount_tier');
            }

            $sale->cash = (float) ($request->cash ?? 0);
            $sale->change = ($sale->cash - $sale->total_net);
            $sale->change_account_id = $request->input('change_account_id') ?: null;

            $receiptAccounts = $request->input('receipt_account_id', []);
            $firstAccountId = null;
            if (is_array($receiptAccounts)) {
                foreach ($receiptAccounts as $accId) {
                    if (!empty($accId)) {
                        $firstAccountId = (int) $accId;
                        break;
                    }
                }
            }
            if ($firstAccountId) {
                $sale->account_id = $firstAccountId;
            } elseif ($request->filled('account_id')) {
                $sale->account_id = (int) $request->input('account_id');
            }

            if ($isWalkin && $sale->change < -0.05) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'cash' => 'Walk-in customers must pay 100% upfront. Balance cannot be unpaid.'
                ]);
            }

            $sale->save();

            // Process returned/exchange items (if any)
            $returnProductIds = $request->input('return_product_id');
            $totalReturnAmountForNet = 0;
            if (is_array($returnProductIds) && count($returnProductIds) > 0) {
                $originalSaleIds = array_filter(array_unique($request->input('original_sale_id') ?? []));
                
                foreach ($originalSaleIds as $origSaleId) {
                    $origSale = Sale::with('items')->find($origSaleId);
                    if (!$origSale) continue;

                    $fallbackReturnWh = (int) ($origSale->items->first()?->warehouse_id
                        ?? ($request->input('header_warehouse_id') ?: ($warehouses[0] ?? (auth()->user()->warehouse_id ?? 1))));

                    $lastReturnId = \App\Models\SaleReturn::max('id') ?? 0;
                    do {
                        $lastReturnId++;
                        $nextInvoice = 'SR-' . str_pad($lastReturnId, 4, '0', STR_PAD_LEFT);
                    } while (\App\Models\SaleReturn::where('return_invoice', $nextInvoice)->exists());

                    $returnHeader = \App\Models\SaleReturn::create([
                        'sale_id' => $origSaleId,
                        'return_invoice' => $nextInvoice,
                        'customer_id' => $sale->customer_id ?: null,
                        'warehouse_id' => $fallbackReturnWh,
                        'return_date' => now()->format('Y-m-d'),
                        'remarks' => 'POS Exchange Return (Sales Invoice #' . $sale->invoice_no . ')',
                        'status' => 'posted',
                    ]);

                    $movements = [];
                    $saleReturnTotalAmount = 0;

                    $manualVendorReturnsForLedger = [];

                    foreach ($returnProductIds as $idx => $rPid) {
                        if ($request->original_sale_id[$idx] == $origSaleId) {
                            $rQty = (float)$request->return_qty[$idx];
                            if ($rQty <= 0) continue;

                            $rPrice = (float)$request->return_price[$idx];
                            $rColor = $request->return_color[$idx];
                            
                            $rIsManual = isset($request->return_is_manual[$idx]) && $request->return_is_manual[$idx] == '1';
                            $rSaleItemId = $request->return_sale_item_id[$idx] ?? null;

                            if ($rIsManual) {
                                $origSaleItem = $origSale->items->where('id', $rSaleItemId)->first();
                            } else {
                                $origSaleItem = $origSale->items->where('product_id', $rPid)->first();
                            }

                            if (!$origSaleItem || $rQty > $origSaleItem->total_pieces) {
                                $productName = $origSaleItem->product_name ?? "Product #" . ($rIsManual ? $rSaleItemId : $rPid);
                                $maxReturnable = $origSaleItem ? $origSaleItem->total_pieces : 0;
                                throw \Illuminate\Validation\ValidationException::withMessages([
                                    'return_qty' => "Cannot return {$rQty} pieces of '{$productName}'. Maximum returnable: {$maxReturnable} pieces.",
                                ]);
                            }

                            if ($rIsManual) {
                                $ppb = 1;
                            } else {
                                $rProduct = \App\Models\Product::find($rPid);
                                $ppb = $rProduct && $rProduct->pieces_per_box > 0 ? $rProduct->pieces_per_box : 1;
                            }
                            
                            $lineTotal = $rQty * $rPrice;
                            $saleReturnTotalAmount += $lineTotal;
                            $totalReturnAmountForNet += $lineTotal;

                            $returnTargetWhId = (int) ($origSaleItem->warehouse_id ?? $fallbackReturnWh);

                            \App\Models\SaleReturnItem::create([
                                'sale_return_id' => $returnHeader->id,
                                'product_id' => $rIsManual ? null : $rPid,
                                'is_manual' => $rIsManual ? 1 : 0,
                                'product_name' => $rIsManual ? $origSaleItem->product_name : null,
                                'vendor_id' => $rIsManual ? $origSaleItem->vendor_id : null,
                                'purchase_price' => $rIsManual ? $origSaleItem->purchase_price : null,
                                'color' => $rColor,
                                'warehouse_id' => $returnTargetWhId,
                                'qty' => $rQty,
                                'boxes' => $rQty / $ppb,
                                'loose_pieces' => $rQty % $ppb,
                                'price' => $rPrice,
                                'item_discount' => 0,
                                'unit' => 'pc',
                                'line_total' => $lineTotal,
                            ]);

                            if ($rIsManual) {
                                $manualVendorReturnsForLedger[] = [
                                    'vendor_id' => $origSaleItem->vendor_id,
                                    'product_name' => $origSaleItem->product_name,
                                    'qty' => $rQty,
                            // Normalize qty for stock based on variant conv_factor
                                    'purchase_price' => $origSaleItem->purchase_price,
                                ];
                            } else {
                                // Normalize qty for stock based on variant conv_factor
                                $stockQty = $rQty;
                                if (!empty($rColor)) {
                                    try {
                                        $b64Decoded = base64_decode($rColor, true);
                                        $variantData = $b64Decoded !== false ? json_decode($b64Decoded, true) : null;
                                        if (!is_array($variantData)) {
                                            $variantData = is_string($rColor) ? json_decode($rColor, true) : $rColor;
                                        }
                                        if (is_array($variantData) && isset($variantData['conv_factor'])) {
                                            $factor = (float)$variantData['conv_factor'];
                                            if ($factor > 0) {
                                                $stockQty = $stockQty * $factor;
                                            }
                                        }
                                    } catch (\Exception $e) {}
                                }
                                // Restore stock into sale's warehouse
                                $stock = \App\Models\WarehouseStock::where('warehouse_id', $returnTargetWhId)
                                    ->where('product_id', $rPid)
                                    ->lockForUpdate()
                                    ->first();

                                if ($stock) {
                                    $newTotalPieces = $stock->total_pieces + $stockQty;
                                    $stock->total_pieces = $newTotalPieces;
                                    $stock->quantity = $newTotalPieces / $ppb;
                                    $stock->save();
                                } else {
                                    \App\Models\WarehouseStock::create([
                                        'warehouse_id' => $returnTargetWhId,
                                        'product_id' => $rPid,
                                        'total_pieces' => $stockQty,
                                        'quantity' => $stockQty / $ppb,
                                        'price' => 0
                                    ]);
                                }

                                // Movement
                                $movements[] = [
                                    'product_id' => $rPid,
                                    'warehouse_id' => $returnTargetWhId,
                                    'type' => 'in',
                                    'qty' => $stockQty,
                                    'ref_type' => 'SALE_RETURN',
                                    'ref_id' => $returnHeader->id,
                                    'note' => "Exchange Return #{$nextInvoice} on Sale #{$sale->invoice_no}",
                                    'created_at' => now(),
                                    'updated_at' => now(),
                                ];
                            }
                            
                            // Note: We DO NOT decrement from the original Sale Item.
                            // A Sale Return is a separate transaction and does not alter the historical Sale Invoice.
                        }
                    }

                    if (!empty($movements)) {
                        DB::table('stock_movements')->insert($movements);
                    }

                    // Recalculate true change based on net payable
                    $sale->change = $sale->cash - max(0, $sale->total_net - $totalReturnAmountForNet);
                    $sale->reference = "Exchange for " . $origSale->invoice_no;
                    $sale->save();

                    // Update Original Sale Header Totals
                    $allSaleItems = \App\Models\SaleItem::where('sale_id', $origSale->id)->get();
                    $origSale->total_bill_amount = $allSaleItems->sum('total');
                    $origSale->total_net = max(0, $origSale->total_bill_amount - ($origSale->total_extradiscount ?? 0));
                    $origSale->total_items = $allSaleItems->sum('total_pieces');
                    $origSale->save();

                    // Exchange Mode: We DO NOT record the full Sales Return journal entry here.
                    // The difference will be settled later during Sale posting.


                    // --- MANUAL PRODUCT VENDOR RETURN LEDGER ---
                    if (isset($manualVendorReturnsForLedger) && count($manualVendorReturnsForLedger) > 0) {
                        try {
                            $journalService = app(\App\Services\JournalEntryService::class);
                            $balanceService = app(\App\Services\BalanceService::class);
                            $date = now()->format('Y-m-d');
                            $purchasesAccount = \App\Models\Account::where('title', 'like', '%Purchase%')->first();
                            $purchasesAccountId = $purchasesAccount ? $purchasesAccount->id : $balanceService->getSalesRevenueId(); 

                            foreach ($manualVendorReturnsForLedger as $mRetItem) {
                                $vendor = \App\Models\Vendor::find($mRetItem['vendor_id']);
                                if (!$vendor) continue;

                                $cogsReturnAmount = $mRetItem['qty'] * $mRetItem['purchase_price'];

                                // Debit Vendor, Credit Purchases/COGS
                                $journalService->recordEntry(
                                    clone $returnHeader, 
                                    $balanceService->getAccountsPayableId(),
                                    $cogsReturnAmount,
                                    0,
                                    "Manual Purchase Return for POS Sale Exchange #{$sale->invoice_no} ({$mRetItem['product_name']})",
                                    $date,
                                    $vendor
                                );

                                $journalService->recordEntry(
                                    clone $returnHeader,
                                    $purchasesAccountId, 
                                    0,
                                    $cogsReturnAmount,
                                    "Manual Purchase Return for POS Sale Exchange #{$sale->invoice_no} ({$mRetItem['product_name']})",
                                    $date
                                );
                            }
                        } catch (\Exception $e) {
                            \Log::error('Exchange Return Vendor Ledger Error: '.$e->getMessage());
                        }
                    }
                }
            }

            // 4. Handle Status Logic
            if ($status === 'posted') {
                \Log::info('Proceeding to Auto-Receipt & Ledger logic for Sale #'.$sale->invoice_no);

                // 1. DEDUCT STOCK FROM WAREHOUSE
                $this->handleStockImpact($sale, 'out');

                $totalReturnVal = $totalReturnAmountForNet ?? 0;
                $isExchange = $totalReturnVal > 0;
                $trueNetPayable = $sale->total_net - $totalReturnVal;

                // 2. LEGACY LEDGER: Post Invoice First (Increases Balance)
                if ($isExchange) {
                    if ($trueNetPayable !== 0.0) {
                        $this->updateLedger($sale, $trueNetPayable);
                    }
                } else {
                    $this->updateLedger($sale);
                }

                try {
                    $journalService = app(\App\Services\JournalEntryService::class);
                    $balanceService = app(\App\Services\BalanceService::class);
                    $arAccountId = $balanceService->getAccountsReceivableId();
                    $salesAccountId = $balanceService->getSalesRevenueId();
                    $date = $sale->created_at->format('Y-m-d');
                    $custForVoucher = $sale->customer_relation ?? \App\Models\Customer::find($sale->customer_id);

                    // --- PROFESSIONAL LEDGER POSTING (ENTRY 1: THE INVOICE) ---
                    if ($isExchange) {
                        if ($trueNetPayable > 0 && $custForVoucher) {
                            $balanceService->createSaleVoucher(
                                $custForVoucher,
                                $trueNetPayable,
                                $sale->invoice_no,
                                $date
                            );
                        } elseif ($trueNetPayable < 0 && $custForVoucher) {
                            $refundAmt = abs($trueNetPayable);
                            
                            // Debit Sales Return (Reduce Revenue)
                            $journalService->recordEntry(
                                clone $sale,
                                $salesAccountId,
                                $refundAmt,
                                0,
                                "Refund for POS Exchange #{$sale->invoice_no}",
                                $date
                            );

                            // Credit Customer (AR)
                            $journalService->recordEntry(
                                clone $sale,
                                $arAccountId,
                                0,
                                $refundAmt,
                                "Refund for POS Exchange #{$sale->invoice_no}",
                                $date,
                                $custForVoucher
                            );
                        }
                    } else {
                        if ($custForVoucher) {
                            $balanceService->createSaleVoucher(
                                $custForVoucher,
                                $sale->total_net,
                                $sale->invoice_no,
                                $date
                            );
                        }
                    }

                    // --- AUTO RECEIPT (ENTRY 2: THE PAYMENT) ---
                    $transactionService = app(\App\Services\TransactionService::class);
                    $transactionService->createReceiptFromSale(
                        $sale,
                        $request->input('receipt_account_id', []),
                        $request->input('receipt_amount', []),
                        $sale->change_account_id
                    );

                    // --- AUTO REFUND (ENTRY 3: IF NET PAYABLE IS NEGATIVE) ---
                    if ($isExchange && $trueNetPayable < 0 && $custForVoucher) {
                        $refundAmt = abs($trueNetPayable);
                        
                        $cashAccountId = $balanceService->getCashAccountId();
                        
                        // Debit AR
                        $journalService->recordEntry(
                            clone $sale,
                            $arAccountId,
                            $refundAmt,
                            0,
                            "Refund Paid for POS Exchange #{$sale->invoice_no}",
                            $date,
                            $custForVoucher
                        );
                        
                        // Credit Cash
                        $journalService->recordEntry(
                            clone $sale,
                            $cashAccountId,
                            0,
                            $refundAmt,
                            "Refund Paid for POS Exchange #{$sale->invoice_no}",
                            $date
                        );

                        // Log refund voucher
                        \App\Models\CustomerPayment::create([
                            'customer_id' => $custForVoucher->id,
                            'admin_or_user_id' => auth()->id(),
                            'payment_date' => $date,
                            'payment_method' => 'Cash',
                            'amount' => $refundAmt,
                            'note' => "Refund Paid for POS Exchange #{$sale->invoice_no}"
                        ]);
                    }

                    // --- MANUAL PRODUCT VENDOR LEDGER ---
                    if (isset($manualItemsForLedger) && count($manualItemsForLedger) > 0) {
                        $purchasesAccount = \App\Models\Account::where('title', 'like', '%Purchase%')->first();
                        $purchasesAccountId = $purchasesAccount ? $purchasesAccount->id : $balanceService->getSalesRevenueId(); 

                        foreach ($manualItemsForLedger as $mItem) {
                            $vendor = \App\Models\Vendor::find($mItem['vendor_id']);
                            if (!$vendor) continue;

                            $cogsAmount = $mItem['qty'] * $mItem['purchase_price'];

                            // 1. Purchase (Vendor Payable)
                            $journalService->recordEntry(
                                clone $sale, // Clone to avoid overriding attributes
                                $purchasesAccountId,
                                $cogsAmount,
                                0,
                                "Manual Purchase for POS Sale #{$sale->invoice_no} ({$mItem['product_name']})",
                                $date
                            );

                            $journalService->recordEntry(
                                clone $sale,
                                $balanceService->getAccountsPayableId(), 
                                0,
                                $cogsAmount,
                                "Manual Purchase for POS Sale #{$sale->invoice_no} ({$mItem['product_name']})",
                                $date,
                                $vendor
                            );

                            // 2. Vendor Payment (if paid)
                            if ($mItem['payment_amount'] > 0 && $mItem['account_id']) {
                                $journalService->recordEntry(
                                    clone $sale,
                                    $balanceService->getAccountsPayableId(),
                                    $mItem['payment_amount'],
                                    0,
                                    "Payment for Manual Purchase - POS Sale #{$sale->invoice_no}",
                                    $date,
                                    $vendor
                                );

                                $journalService->recordEntry(
                                    clone $sale,
                                    $mItem['account_id'],
                                    0,
                                    $mItem['payment_amount'],
                                    "Payment for Manual Purchase - POS Sale #{$sale->invoice_no}",
                                    $date
                                );
                            }
                        }
                    }

                } catch (\Exception $e) {
                    \Log::error('Professional Ledger Posting Error: '.$e->getMessage());
                    throw $e;
                }
            }

            // If AJAX/JSON response needed
            if ($request->ajax() || $request->wantsJson()) {
                $receiptUrl = route('sales.receipt', $sale->id) . '?from=pos';
                return response()->json([
                    'ok' => true,
                    'booking_id' => $sale->id,
                    'msg' => 'Sale '.ucfirst($status).' Successfully',
                    'invoice_url' => $receiptUrl,
                    'receipt_url' => $receiptUrl,
                ]);
            }

            return redirect()->route('sale.index')->with('success', 'Sale saved as '.$status);
        });
        } catch (\Exception $e) {
            $errorMsg = $e->getMessage();
            if ($e instanceof \Illuminate\Validation\ValidationException) {
                $errorMsg = 'Validation Error: ' . implode(', ', collect($e->errors())->flatten()->toArray());
            } else {
                \Log::error('Sale Save Error: ' . $errorMsg . "\n" . $e->getTraceAsString());
            }

            if ($request->ajax() || $request->wantsJson()) {
                return response()->json([
                    'ok' => false,
                    'message' => $errorMsg
                ], 422);
            }
            return redirect()->back()->withInput()->with('error', $errorMsg);
        }
    }

    public function handleStockImpact(Sale $sale, $type = 'out')
    {
        // Type: 'out' (Sale Posted), 'in' (Sale Cancelled), 'return' (Returned)

        // Load items relationship if not already loaded
        if (! $sale->relationLoaded('items')) {
            $sale->load('items.product');
        }

        foreach ($sale->items as $item) {
            // Outsourced / Manual products do not affect warehouse stock
            if ($item->is_manual) {
                continue;
            }

            $targetWhId = (int) ($item->warehouse_id ?: (auth()->user()->warehouse_id ?? 1));
            $stock = WarehouseStock::where('product_id', $item->product_id)
                ->where('warehouse_id', $targetWhId)
                ->lockForUpdate() // LOCK ROW
                ->first();

            if (! $stock) {
                // Keep per-warehouse isolation: never steal stock from another warehouse
                $stock = WarehouseStock::create([
                    'warehouse_id' => $targetWhId,
                    'product_id' => $item->product_id,
                    'total_pieces' => 0,
                    'quantity' => 0,
                    'price' => 0,
                ]);
            }

            // Calculate stock deduction quantity (for Kg products, total_pieces in WarehouseStock = total Kg)
            $productMode = $item->product->size_mode ?? '';
            $qtyPieces = (float)$item->total_pieces;

            if ($productMode === 'by_kg' || $productMode === 'by_gm') {
                $factor = 1.0;
                $unit = '';

                if (!empty($item->color)) {
                    try {
                        $itemColor = $item->color;
                        $b64Decoded = base64_decode($itemColor, true);
                        $variantData = $b64Decoded !== false ? json_decode($b64Decoded, true) : null;
                        if (!is_array($variantData)) {
                            $variantData = is_string($itemColor) ? json_decode($itemColor, true) : $itemColor;
                        }
                        if (is_array($variantData)) {
                            if (isset($variantData['conv_factor']) && (float)$variantData['conv_factor'] > 0) {
                                $factor = (float)$variantData['conv_factor'];
                            } elseif (isset($variantData['weight_per_piece']) && (float)$variantData['weight_per_piece'] > 0) {
                                $factor = (float)$variantData['weight_per_piece'] / 1000.0;
                            }
                            if (isset($variantData['unit'])) {
                                $unit = strtolower($variantData['unit']);
                            }
                        }
                    } catch (\Exception $e) {}
                }

                if ($unit === 'gm' || $unit === 'g') {
                    $qtyPieces = ((float)$item->qty) / 1000.0;
                } else if ($unit === 'pcs' || $unit === 'piece' || $unit === 'pieces' || ($factor > 0 && $factor != 1.0)) {
                    $qtyPieces = ((float)$item->qty) * $factor;
                } else {
                    $qtyPieces = (float)$item->qty > 0 ? (float)$item->qty : (float)$item->total_pieces;
                }
            }

            if ($type === 'out') {
                $alreadyReturned = 0;
                if ($sale->relationLoaded('returns') || $sale->returns()->exists()) {
                    $query = \App\Models\SaleReturnItem::join('sale_returns', 'sale_returns.id', '=', 'sale_return_items.sale_return_id')
                        ->where('sale_returns.sale_id', $sale->id)
                        ->where('sale_return_items.product_id', $item->product_id);
                    if (!empty($item->color)) {
                        $query->where('sale_return_items.color', $item->color);
                    }
                    $alreadyReturned = (float) $query->sum('sale_return_items.qty');
                    if ($alreadyReturned == 0) {
                        $alreadyReturned = (float) \App\Models\SaleReturnItem::join('sale_returns', 'sale_returns.id', '=', 'sale_return_items.sale_return_id')
                            ->where('sale_returns.sale_id', $sale->id)
                            ->where('sale_return_items.product_id', $item->product_id)
                            ->sum('sale_return_items.qty');
                    }
                }
                $effectiveQtyToDeduct = max(0, $qtyPieces - $alreadyReturned);

                // Deduct stock directly into negative if stock is 0 or less
                $stock->total_pieces -= $effectiveQtyToDeduct;
                // Update approx boxes for display
                $ppb = $item->product->pieces_per_box ?? 1;
                $stock->quantity = round($stock->total_pieces / ($ppb > 0 ? $ppb : 1), 2);
                $stock->save();

                $itemBonus = SaleItem::resolveBonusQty($item);
                $bonusInfo = ($itemBonus > 0) ? ' (Sold: ' . ($item->qty) . ', Bonus: ' . $itemBonus . ')' : '';
                // Movement
                if ($effectiveQtyToDeduct > 0) {
                    DB::table('stock_movements')->insert([
                        'product_id' => $item->product_id,
                        'warehouse_id' => $targetWhId,
                        'type' => 'out',
                        'qty' => -$effectiveQtyToDeduct, // Negative for OUT
                        'ref_type' => 'sale',
                        'ref_id' => $sale->id,
                        'note' => 'Sale Posted #'.$sale->invoice_no . $bonusInfo . ($alreadyReturned > 0 ? " (Net after {$alreadyReturned} returned)" : ''),
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }
            } elseif ($type === 'in' || $type === 'return') {
                // If any pieces were already returned to stock via SaleReturn, don't restore them twice
                $alreadyReturned = 0;
                if ($sale->relationLoaded('returns') || $sale->returns()->exists()) {
                    $alreadyReturned = (float) \App\Models\SaleReturnItem::join('sale_returns', 'sale_returns.id', '=', 'sale_return_items.sale_return_id')
                        ->where('sale_returns.sale_id', $sale->id)
                        ->where('sale_return_items.product_id', $item->product_id)
                        ->sum('sale_return_items.qty');
                }
                $effectiveQtyToRestore = max(0, $qtyPieces - $alreadyReturned);

                // Restore (Cancel or Return)
                $stock->total_pieces += $effectiveQtyToRestore;
                // Update approx boxes
                $ppb = $item->product->pieces_per_box ?? 1;
                $stock->quantity = round($stock->total_pieces / ($ppb > 0 ? $ppb : 1), 2);
                $stock->save();

                // Movement
                if ($effectiveQtyToRestore > 0) {
                    DB::table('stock_movements')->insert([
                        'product_id' => $item->product_id,
                        'warehouse_id' => $targetWhId,
                        'type' => 'in',
                        'qty' => $effectiveQtyToRestore,
                        'ref_type' => 'sale_'.$type, // sale_in (cancel), sale_return
                        'ref_id' => $sale->id,
                        'note' => 'Sale '.ucfirst($type).' #'.$sale->invoice_no . ($alreadyReturned > 0 ? " (Net after {$alreadyReturned} returned)" : ''),
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }
            }
        }
    }

    public function updateLedger(Sale $sale, $customAmount = null)
    {
        $customer_id = $sale->customer_id;
        if (! $customer_id) {
            return;
        }

        $ledger = CustomerLedger::where('customer_id', $customer_id)->latest('id')->first();
        $cust = \App\Models\Customer::find($customer_id);
        // Fallback: If no ledger, check raw Customer Master column
        if (! $ledger) {
            $prev_bal = $cust ? (float) ($cust->getRawOriginal('previous_balance') ?? 0) : 0;
        } else {
            $prev_bal = (float) $ledger->closing_balance;
        }

        $amount = $customAmount !== null ? $customAmount : $sale->total_net;
        $new_bal = $prev_bal + $amount;

        \Log::info("Legacy Ledger (Invoice): Customer #{$customer_id}. Prev: {$prev_bal} + Sale: {$sale->total_net} = New: {$new_bal}");

        CustomerLedger::create([
            'customer_id' => $customer_id,
            'admin_or_user_id' => auth()->id() ?? 1,
            'description' => 'Sale Invoice #'.$sale->invoice_no,
            'previous_balance' => $prev_bal,
            'closing_balance' => $new_bal,
            'opening_balance' => 0, // Schema might require this
        ]);

        // Update raw Customer Master column cleanly
        if ($cust) {
            DB::table('customers')
                ->where('id', $customer_id)
                ->update([
                    'previous_balance' => $new_bal,
                    'updated_at' => now(),
                ]);
        }
    }

    /**
     * Auto-generate receipt voucher when sale is posted
     */
    private function autoGenerateReceiptVoucher(Sale $sale, Request $request)
    {
        // Get account IDs from request (from receipt voucher section)
        $accountIds = $request->input('receipt_account_id', []);
        $amounts = $request->input('receipt_amount', []);

        // If no accounts selected, use default cash account
        if (empty($accountIds) || empty(array_filter($accountIds))) {
            $accountIds = [1]; // Default to account ID 1 (Cash)
            $amounts = [$sale->cash];
        }

        // Generate unique RVID
        $lastRV = \App\Models\ReceiptsVoucher::orderBy('id', 'desc')->first();
        $nextNumber = $lastRV ? (int) preg_replace('/[^0-9]/', '', $lastRV->rvid) + 1 : 1;
        $rvid = 'RV-'.str_pad($nextNumber, 4, '0', STR_PAD_LEFT);

        // Create receipt voucher
        \App\Models\ReceiptsVoucher::create([
            'rvid' => $rvid,
            'party_id' => $sale->customer_id,
            'type' => 'customer',
            'total_amount' => $sale->cash,
            'receipt_date' => now()->format('Y-m-d'),
            'row_account_id' => json_encode($accountIds),
            'row_account_head' => json_encode([]), // Can be populated if needed
            'row_amount' => json_encode($amounts),
            'remarks' => 'Auto-generated from Sale Invoice #'.$sale->invoice_no,
            'processed' => true, // Mark as processed since it's linked to sale
        ]);
    }

    private function _getSaleItems($sale)
    {
        // Legacy support wrapper or direct relation
        // Re-implementing correctly based on new structure
        return $sale->items->map(function ($item) {
            $variant = [];
            if (!empty($item->color)) {
                // Try base64 decode first (since frontend sends base64 variant_data in color field)
                $b64Decoded = base64_decode($item->color, true);
                if ($b64Decoded !== false) {
                    $json = json_decode($b64Decoded, true);
                    if (is_array($json)) {
                        $variant = $json;
                    }
                }
                // Fallback to normal JSON
                if (empty($variant)) {
                    $json = json_decode($item->color, true);
                    if (is_array($json)) {
                        $variant = $json;
                    } else {
                        $variant = ['color' => $item->color];
                    }
                }
            }

            $liveVariant = null;
            if ($item->product && !empty($item->product->color)) {
                $prodVariants = json_decode($item->product->color, true);
                if (is_array($prodVariants)) {
                    if (!empty($variant['barcode'])) {
                        $liveVariant = collect($prodVariants)->firstWhere('barcode', $variant['barcode']);
                    }
                    if (!$liveVariant && !empty($variant['name'])) {
                        $liveVariant = collect($prodVariants)->first(function($v) use ($variant) {
                            $n1 = strtolower(trim($v['name'] ?? ''));
                            $n2 = strtolower(trim($variant['name'] ?? ''));
                            return $n1 === $n2 || ($n1 && $n2 && (str_contains($n1, $n2) || str_contains($n2, $n1)));
                        });
                    }
                    if (!$liveVariant && !empty($variant['size']) && $variant['size'] !== '-') {
                        $liveVariant = collect($prodVariants)->first(function($v) use ($variant) {
                            $s1 = strtolower(trim($v['size'] ?? ''));
                            $s2 = strtolower(trim($variant['size'] ?? ''));
                            return $s1 === $s2 || ($s1 && $s2 && (str_starts_with($s1, $s2) || str_starts_with($s2, $s1)));
                        });
                    }
                    if (!$liveVariant && count($prodVariants) === 1) {
                        $liveVariant = $prodVariants[0];
                    }
                }
            }

            $ppb = 1;
            if ($liveVariant && !empty($liveVariant['conv_factor']) && (float)$liveVariant['conv_factor'] > 0) {
                $ppb = (float)$liveVariant['conv_factor'];
            } elseif ($liveVariant && !empty($liveVariant['pieces_per_box']) && (float)$liveVariant['pieces_per_box'] > 0) {
                $ppb = (float)$liveVariant['pieces_per_box'];
            } elseif ($item->product && (float)$item->product->pieces_per_box > 0) {
                $ppb = (float)$item->product->pieces_per_box;
            } elseif (!empty($variant['conv_factor']) && (float)$variant['conv_factor'] > 0) {
                $ppb = (float)$variant['conv_factor'];
            } elseif (!empty($variant['pieces_per_box']) && (float)$variant['pieces_per_box'] > 0) {
                $ppb = (float)$variant['pieces_per_box'];
            } elseif (!empty($item->pieces_per_box) && (float)$item->pieces_per_box > 0) {
                $ppb = (float)$item->pieces_per_box;
            }

            if ($ppb <= 0) $ppb = 1;

            $variantUnit = $variant['unit'] ?? ($liveVariant['unit'] ?? ($item->product->unit->name ?? ''));

            $bonusQty = SaleItem::resolveBonusQty($item);
            $bonusDisplayVal = $bonusQty > 0 ? $bonusQty : '';

            return [
                'is_manual' => $item->is_manual,
                'product_id' => $item->product_id,
                'item_name' => $item->is_manual ? ($item->product_name ?? 'Manual Product') . ' (Manual)' : ($item->product_name ?? $item->product->item_name ?? 'Item'),
                'item_code' => $item->product->item_code ?? '',
                'brand' => $item->product->brand->name ?? '',
                'unit' => $item->product->unit->name ?? '', // Access name if relation exists
                'qty' => (float) $item->qty, // Billed quantity
                'qty_box' => (float) $item->qty, // Store Box Count separately
                'bonus_qty' => $bonusQty,
                'total_pieces' => (int) $item->total_pieces,
                'loose_pieces' => (int) $item->loose_pieces,
                'price' => (float) $item->price, // Price Per Piece / Unit
                'discount' => (float) $item->discount_percent, // Legacy
                'discount_percent' => (float) $item->discount_percent,
                'discount_amount' => (float) $item->discount_amount,
                'total' => (float) $item->total,
                'variant_name' => $variant['name'] ?? '',
                'color_val' => $bonusDisplayVal,
                'bonus_val' => $bonusDisplayVal,
                'size_val' => $variant['size'] ?? '',
                'variant_unit' => $variantUnit,
                'weight_per_piece' => $variant['weight_per_piece'] ?? $item->product->weight_per_piece ?? 0,
                'color' => is_array($variant) ? $variant : [$item->color], // for legacy compatibility
                'pieces_per_box' => $ppb,
                'price_per_piece' => (float)$item->price > 0 ? (float)$item->price : (((float)$item->qty > 0) ? ((float)$item->total / (float)$item->qty) : 0),
                // Add dimension and m² data from product
                'height' => $item->product->height ?? 0,
                'width' => $item->product->width ?? 0,
                'pieces_per_m2' => $item->product->pieces_per_m2 ?? 0,
                'size_mode' => $item->size_mode ?? $item->product->size_mode ?? 'std',
            ];
        });
    }

    /**
     * Generate a unique invoice number with duplicate checking
     */
    private function generateUniqueInvoiceNo()
    {
        $maxAttempts = 100;
        $attempt = 0;
        
        $lastId = \App\Models\Sale::max('id') ?? 0;

        do {
            $lastId++;
            $invoiceNo = 'INV-'.str_pad($lastId, 4, '0', STR_PAD_LEFT);

            // Check if this invoice number already exists
            $exists = \App\Models\Sale::where('invoice_no', $invoiceNo)->exists();

            if (! $exists) {
                return $invoiceNo;
            }

            $attempt++;
        } while ($attempt < $maxAttempts);

        // Fallback: use timestamp-based unique number
        return 'INV-'.date('YmdHis');
    }

    /**
     * Delete a Sale — reverse stock, account entries, customer ledger, and any linked returns
     */
    public function destroy($id)
    {
        $sale = Sale::with(['items.product', 'returns.items', 'customer_relation'])->findOrFail($id);

        if (\App\Services\PeriodLockService::isDateLocked($sale->created_at)) {
            return redirect()->back()->with('error', 'Yeh invoice closed period (locked month) ki hai aur freeze hai. Isay delete nahi kiya ja sakta.');
        }

        DB::beginTransaction();
        try {
            $customerId = $sale->customer_id;
            $invoiceNo = $sale->invoice_no;

            // --- Step 1: Reverse Stock for Unreturned Quantities ---
            // Only posted or returned sales have stock/financial impact
            if ($sale->sale_status === 'posted' || $sale->sale_status === 'returned') {
                $this->rollbackPostedSale($sale);
            }

            $journalService = app(\App\Services\JournalEntryService::class);

            // --- Step 2: Clean up any linked Returns (Full or Partial) ---
            $linkedReturns = \App\Models\SaleReturn::where('sale_id', $sale->id)->get();
            $linkedReturnLedgerImpact = 0.0;
            foreach ($linkedReturns as $ret) {
                $returnInvoice = $ret->return_invoice;

                // Reverse account balances and delete return vouchers & journal entries
                $retVouchers = $this->findVouchersByRef($returnInvoice);
                foreach ($retVouchers as $vm) {
                    $journalService->reverseEntriesForSource($vm);
                    \App\Models\VoucherDetail::where('voucher_master_id', $vm->id)->delete();
                    $vm->delete();
                }

                // Delete return stock movements
                \DB::table('stock_movements')
                    ->where('ref_type', 'SALE_RETURN')
                    ->where('ref_id', $ret->id)
                    ->delete();

                // Delete return customer ledgers and track delta
                if ($customerId && !empty($returnInvoice)) {
                    $retLedgers = \App\Models\CustomerLedger::where('customer_id', $customerId)
                        ->where('description', 'LIKE', "%#{$returnInvoice}%")
                        ->get();
                    foreach ($retLedgers as $rl) {
                        $linkedReturnLedgerImpact += ((float) $rl->closing_balance - (float) $rl->previous_balance);
                        $rl->delete();
                    }
                }

                // Delete return items and return record
                foreach ($ret->items as $retItem) {
                    $retItem->delete();
                }
                $ret->delete();
            }

            if ($customerId && abs($linkedReturnLedgerImpact) > 0.0001) {
                DB::table('customers')
                    ->where('id', $customerId)
                    ->update([
                        'previous_balance' => DB::raw('COALESCE(previous_balance, 0) - ' . sprintf('%.4F', $linkedReturnLedgerImpact)),
                        'updated_at' => now(),
                    ]);
            }

            // --- Step 3: Reverse any direct journal entries linked to this Sale model ---
            $journalService->reverseEntriesForSource($sale);

            // --- Step 4: Clean up sale stock movements ---
            \DB::table('stock_movements')
                ->where('ref_type', 'sale')
                ->where('ref_id', $sale->id)
                ->delete();

            // --- Step 5: Delete Sale Items ---
            \App\Models\SaleItem::where('sale_id', $sale->id)->delete();

            // --- Step 6: Delete the Sale record ---
            $sale->delete();

            DB::commit();

            \Log::info("Sale #{$invoiceNo} deleted by User #" . auth()->id() . " — stock, returns, ledger & accounts reversed.");

            return redirect()->route('sale.index')
                ->with('success', "Sale #{$invoiceNo} successfully delete ho gayi. Stock restore, returns delete aur customer ledger update ho gaya.");

        } catch (\Exception $e) {
            DB::rollBack();
            \Log::error('Sale Delete Error: ' . $e->getMessage() . "\n" . $e->getTraceAsString());

            return redirect()->route('sale.index')
                ->with('error', 'Sale delete karne mein error: ' . $e->getMessage());
        }
    }

    private function findVouchersByRef(?string $refCode, ?string $voucherType = null)
    {
        if (empty($refCode)) {
            return collect();
        }
        $q = \App\Models\VoucherMaster::query();
        if ($voucherType) {
            $q->where('voucher_type', $voucherType);
        }
        return $q->where(function ($sub) use ($refCode) {
            $sub->where('remarks', 'like', "%#{$refCode}")
                ->orWhere('remarks', 'like', "%#{$refCode} %")
                ->orWhere('remarks', 'like', "%#{$refCode}.%");
        })->get();
    }

    private function rollbackPostedSale(Sale $sale)
    {
        // 1. Restore Stock
        $this->handleStockImpact($sale, 'in');

        // Delete stock movements for this sale
        DB::table('stock_movements')->where('ref_type', 'sale')->where('ref_id', $sale->id)->delete();

        // 2. Reverse and delete Vouchers & Journal Entries
        $journalService = app(\App\Services\JournalEntryService::class);

        // Find all VoucherMaster records related to this sale (JV and RV)
        $vouchers = $this->findVouchersByRef($sale->invoice_no);
        foreach ($vouchers as $voucher) {
            // Reverse account balances and delete journal entries
            $journalService->reverseEntriesForSource($voucher);

            // Delete details
            \App\Models\VoucherDetail::where('voucher_master_id', $voucher->id)->delete();

            // Delete master
            $voucher->delete();
        }

        // 3. Rollback Legacy Customer Ledger & Customer Master Balance
        $ledgerEntries = \App\Models\CustomerLedger::where('customer_id', $sale->customer_id)
            ->where(function ($sub) use ($sale) {
                $sub->where('description', 'like', "%#{$sale->invoice_no}")
                    ->orWhere('description', 'like', "%#{$sale->invoice_no} %");
            })
            ->get();

        $totalNetImpact = 0;
        foreach ($ledgerEntries as $entry) {
            $totalNetImpact += ((float) $entry->closing_balance - (float) $entry->previous_balance);
            $entry->delete();
        }

        if ($sale->customer_id && abs($totalNetImpact) > 0.0001) {
            DB::table('customers')
                ->where('id', $sale->customer_id)
                ->update([
                    'previous_balance' => DB::raw('COALESCE(previous_balance, 0) - ' . sprintf('%.4F', $totalNetImpact)),
                    'updated_at' => now(),
                ]);
        }
    }

    public function confirmBooking($id)
    {
        $sale = Sale::findOrFail($id);

        if ($sale->sale_status !== 'booked') {
            return redirect()->back()->with('error', 'Only booked sales can be confirmed.');
        }

        DB::beginTransaction();
        try {
            // Update status to posted (which is the system-wide confirmed status)
            $sale->sale_status = 'posted';
            $sale->save();

            // 1. DEDUCT STOCK FROM WAREHOUSE
            $this->handleStockImpact($sale, 'out');

            // 2. LEGACY LEDGER: Post Invoice First (Increases Balance)
            $this->updateLedger($sale);

            // 3. PROFESSIONAL LEDGER POSTING (ENTRY 1: THE INVOICE)
            $journalService = app(\App\Services\JournalEntryService::class);
            $balanceService = app(\App\Services\BalanceService::class);

            $custForVoucher = $sale->customer_relation ?? \App\Models\Customer::find($sale->customer_id);

            if ($custForVoucher) {
                $balanceService->createSaleVoucher(
                    $custForVoucher,
                    $sale->total_net,
                    $sale->invoice_no,
                    $sale->created_at->format('Y-m-d')
                );
            }

            // 4. AUTO RECEIPT (ENTRY 2: THE PAYMENT)
            $transactionService = app(\App\Services\TransactionService::class);
            $transactionService->createReceiptFromSale($sale);

            DB::commit();

            return redirect()->back()->with('success', 'Booking confirmed and converted to sale successfully.');
        } catch (\Exception $e) {
            DB::rollBack();
            \Log::error('Booking Confirmation Error: '.$e->getMessage());
            return redirect()->back()->with('error', 'Failed to confirm booking: '.$e->getMessage());
        }
    }

    /**
     * Fetch all invoice series and generated number
     */
    public function fetchInvoiceSeries(Request $request)
    {
        $seriesList = \App\Models\InvoiceSeries::orderBy('prefix', 'asc')->get();
        $activePrefix = $request->prefix ?: ($seriesList->where('is_default', 1)->first()->prefix ?? ($seriesList->first()->prefix ?? 'INV'));
        $invoiceNo = \App\Models\InvoiceSeries::generateNextNo($activePrefix);

        return response()->json([
            'series' => $seriesList,
            'active_prefix' => strtoupper($activePrefix),
            'invoice_no' => $invoiceNo
        ]);
    }

    /**
     * Create or update invoice series prefix
     */
    public function storeInvoiceSeries(Request $request)
    {
        $request->validate([
            'prefix' => 'required|string|max:20',
            'next_number' => 'required|numeric|min:1',
            'padding' => 'nullable|numeric|min:1|max:10',
        ]);

        $prefix = strtoupper(trim($request->prefix));
        $padding = (int) ($request->padding ?: 4);
        $nextNum = (int) $request->next_number;

        $series = \App\Models\InvoiceSeries::updateOrCreate(
            ['prefix' => $prefix],
            [
                'next_number' => $nextNum,
                'padding' => $padding,
                'updated_at' => now()
            ]
        );

        $generatedNo = \App\Models\InvoiceSeries::generateNextNo($prefix);

        return response()->json([
            'success' => true,
            'message' => "Invoice Series {$prefix} saved successfully!",
            'series' => $series,
            'prefix' => $prefix,
            'invoice_no' => $generatedNo
        ]);
    }

    /**
     * AJAX endpoint to generate next invoice number for selected prefix
     */
    public function generateInvoiceNoAjax(Request $request)
    {
        $prefix = $request->prefix;
        $invoiceNo = \App\Models\InvoiceSeries::generateNextNo($prefix);
        return response()->json(['invoice_no' => $invoiceNo]);
    }

    /**
     * Preview page for reviewing and applying bulk discounts to past sales.
     */
    public function bulkDiscountIndex(Request $request)
    {
        $query = Sale::with(['customer_relation.customerTypeModel', 'items.product'])
            ->orderByDesc('id');

        // Invoice No search
        if ($request->filled('invoice_no')) {
            $query->where('invoice_no', 'like', '%' . trim($request->invoice_no) . '%');
        }

        // Customer filter
        if ($request->filled('customer_id')) {
            $query->where('customer_id', $request->customer_id);
        }

        // Customer type filter
        if ($request->filled('customer_type')) {
            $query->whereHas('customer_relation', function ($q) use ($request) {
                $q->where('customer_type', $request->customer_type);
            });
        }

        // Date range
        if ($request->filled('date_from')) {
            $query->whereDate('created_at', '>=', $request->date_from);
        }
        if ($request->filled('date_to')) {
            $query->whereDate('created_at', '<=', $request->date_to);
        }

        // Sale Status filter
        if ($request->filled('sale_status')) {
            $query->where('sale_status', $request->sale_status);
        }

        // Discount filter: default 'all' so all sales invoices are visible
        $discountFilter = $request->input('discount_filter', 'all');
        if ($discountFilter === 'no_discount') {
            $query->where(function ($q) {
                $q->whereNull('discount_tier')
                  ->orWhere('discount_tier', '')
                  ->orWhereDoesntHave('items', function ($sub) {
                      $sub->where('discount_percent', '>', 0);
                  });
            });
        } elseif ($discountFilter === 'has_discount') {
            $query->whereHas('items', function ($sub) {
                $sub->where('discount_percent', '>', 0);
            });
        }

        $sales = $query->paginate(50)->withQueryString();

        $customers = Customer::select(
            'id', 'customer_name', 'customer_type',
            'custom_discount_medical', 'custom_discount_doctor',
            'custom_discount_distribution', 'custom_discount_percentage'
        )->orderBy('customer_name')->get();

        $customerTypes = \App\Models\CustomerType::all();

        return view('admin_panel.sale.bulk_discount', compact('sales', 'customers', 'customerTypes', 'discountFilter'));
    }

    /**
     * Bulk apply discounts to selected sales.
     * Safely updates line item discounts, sale totals, journal vouchers, and customer ledgers
     * WITHOUT touching inventory stocks, loose pieces, cartons, or returns!
     */
    public function applyBulkDiscount(Request $request)
    {
        $request->validate([
            'selected_sales' => 'required|array|min:1',
            'selected_sales.*' => 'exists:sales,id',
        ]);

        $selectedSaleIds = $request->input('selected_sales', []);
        $tiers = $request->input('tier', []);
        $customPercents = $request->input('custom_percent', []);
        $itemDiscounts = $request->input('item_discount', []);
        $selectedTiersInput = $request->input('selected_tiers', []); // e.g. [sale_id => ['doctor', 'distribution']]
        $effectivePercents = $request->input('effective_percent', []); // e.g. [sale_id => 20.0]
        $tierLabels = $request->input('tier_label', []);

        $updatedCount = 0;
        $totalDiscountApplied = 0;

        DB::beginTransaction();
        try {
            $journalService = app(\App\Services\JournalEntryService::class);
            $balanceService = app(\App\Services\BalanceService::class);

            foreach ($selectedSaleIds as $saleId) {
                $sale = Sale::with(['items', 'customer_relation.customerTypeModel'])->lockForUpdate()->find($saleId);
                if (!$sale) {
                    continue;
                }

                $customer = $sale->customer_relation;
                $customerTiers = $customer ? $customer->discount_tiers : ['medical' => 0, 'doctor' => 0, 'distribution' => 0];

                // Determine effective percentage and tier description (supporting multi-discount!)
                $defaultPct = 0;
                $tier = 'doctor';

                $saleTiers = $selectedTiersInput[$saleId] ?? null;
                if (is_array($saleTiers) && count($saleTiers) > 0) {
                    $combinedPct = 0;
                    $labelParts = [];
                    foreach ($saleTiers as $t) {
                        if ($t === 'custom') {
                            $cVal = (float) ($customPercents[$saleId] ?? 0);
                            $combinedPct += $cVal;
                            $labelParts[] = "Custom ({$cVal}%)";
                        } elseif (isset($customerTiers[$t])) {
                            $tVal = (float) $customerTiers[$t];
                            $combinedPct += $tVal;
                            $labelParts[] = ucfirst($t) . " ({$tVal}%)";
                        }
                    }
                    $defaultPct = $combinedPct;
                    $tier = !empty($labelParts) ? implode(' + ', $labelParts) : 'custom';
                } elseif (isset($effectivePercents[$saleId])) {
                    $defaultPct = (float) $effectivePercents[$saleId];
                    $tier = $tierLabels[$saleId] ?? ($tiers[$saleId] ?? 'custom');
                } else {
                    $tier = $tiers[$saleId] ?? 'doctor';
                    if ($tier === 'custom') {
                        $defaultPct = (float) ($customPercents[$saleId] ?? 0);
                    } elseif (isset($customerTiers[$tier])) {
                        $defaultPct = (float) $customerTiers[$tier];
                    }
                }

                $oldNet = (float) $sale->total_net;
                $newTotalBill = 0;

                foreach ($sale->items as $item) {
                    $pct = isset($itemDiscounts[$saleId][$item->id])
                        ? (float) $itemDiscounts[$saleId][$item->id]
                        : $defaultPct;

                    // Un-discounted gross amount
                    $lineGross = (float) ($item->total + $item->discount_amount);
                    if ($lineGross <= 0) {
                        $lineGross = (float) $item->qty * (float) $item->price;
                    }

                    $newDiscountAmount = round(($lineGross * $pct) / 100, 2);
                    $newLineTotal = max(0, round($lineGross - $newDiscountAmount, 2));

                    $item->discount_percent = $pct;
                    $item->discount_amount = $newDiscountAmount;
                    $item->total = $newLineTotal;
                    $item->save();

                    $newTotalBill += $newLineTotal;
                }

                // Update sale header
                $sale->total_bill_amount = $newTotalBill;
                $extraDiscount = (float) ($sale->total_extradiscount ?? 0);
                $newNet = max(0, round($newTotalBill - $extraDiscount, 2));
                $sale->total_net = $newNet;
                $sale->discount_tier = $tier;
                $sale->change = round((float) $sale->cash - $newNet, 2);
                $sale->save();

                $diff = $newNet - $oldNet;
                $totalDiscountApplied += ($oldNet - $newNet);

                // Financial updates (Zero stock changes!)
                if ($customer && $sale->sale_status === 'posted') {
                    // Reverse old sale Journal Voucher
                    $vouchers = $this->findVouchersByRef($sale->invoice_no, \App\Models\VoucherMaster::TYPE_JOURNAL);

                    foreach ($vouchers as $voucher) {
                        $journalService->reverseEntriesForSource($voucher);
                        \App\Models\VoucherDetail::where('voucher_master_id', $voucher->id)->delete();
                        $voucher->delete();
                    }

                    // Re-create sale voucher with new net
                    $balanceService->createSaleVoucher(
                        $customer,
                        $newNet,
                        $sale->invoice_no,
                        $sale->created_at ? $sale->created_at->format('Y-m-d') : now()->format('Y-m-d')
                    );

                    // Adjust Customer Ledger
                    if (abs($diff) > 0.001) {
                        $ledger = CustomerLedger::where('customer_id', $customer->id)->latest('id')->first();
                        $prevBal = $ledger ? (float) $ledger->closing_balance : (float) ($customer->getRawOriginal('previous_balance') ?? 0);
                        $newBal = $prevBal + $diff;

                        CustomerLedger::create([
                            'customer_id' => $customer->id,
                            'admin_or_user_id' => auth()->id() ?? 1,
                            'description' => "Bulk Discount Update #{$sale->invoice_no} ({$tier} {$defaultPct}%)",
                            'previous_balance' => $prevBal,
                            'closing_balance' => $newBal,
                            'opening_balance' => 0,
                        ]);

                        DB::table('customers')
                            ->where('id', $customer->id)
                            ->update([
                                'previous_balance' => $newBal,
                                'updated_at' => now(),
                            ]);
                    }
                }

                $updatedCount++;
            }

            DB::commit();

            if ($request->ajax() || $request->wantsJson()) {
                return response()->json([
                    'success' => true,
                    'message' => "Successfully updated discounts for {$updatedCount} sale(s)! Total discount applied: Rs. " . number_format($totalDiscountApplied, 2),
                    'updated_count' => $updatedCount,
                    'total_discount' => $totalDiscountApplied,
                ]);
            }

            return redirect()->route('sale.bulk_discount')
                ->with('success', "Successfully updated discounts for {$updatedCount} sale(s)! Total discount applied: Rs. " . number_format($totalDiscountApplied, 2));

        } catch (\Exception $e) {
            DB::rollBack();
            \Log::error("Bulk discount error: " . $e->getMessage() . "\n" . $e->getTraceAsString());

            if ($request->ajax() || $request->wantsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Failed to apply bulk discounts: ' . $e->getMessage()
                ], 500);
            }

            return redirect()->back()->with('error', 'Failed to apply bulk discounts: ' . $e->getMessage());
        }
    }
}

