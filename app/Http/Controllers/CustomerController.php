<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\CustomerLedger;
use App\Models\CustomerPayment;
use App\Models\JournalEntry;
use App\Models\SalesOfficer;
use App\Models\Zone;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class CustomerController extends Controller
{
    // 🔹 Load customers list by type (Main Customer returns all types)
    public function saleindex(Request $request)
    {
        $type   = $request->type   ?? 'Main Customer';
        $search = $request->search ?? '';

        $query = Customer::query();

        if ($type && $type !== 'Main Customer' && $type !== 'all') {
            $query->where('customer_type', $type);
        }

        if ($search) {
            $query->where(function ($q) use ($search) {
                $q->where('customer_name', 'like', "%{$search}%")
                  ->orWhere('customer_id',   'like', "%{$search}%")
                  ->orWhere('mobile',        'like', "%{$search}%");
            });
        }

        $customers = $query->orderBy('customer_name')->get();

        return response()->json($customers);
    }

    // 🔹 Single customer detail
    public function show($id)
    {
        $customer = Customer::findOrFail($id);

        $data = $customer->toArray();
        $data['previous_balance'] = $customer->previous_balance;
        $data['balance_range'] = $customer->balance_range ?? 0;
        $data['discount_percentage'] = $customer->discount_percentage;
        $data['discount_tiers'] = $customer->discount_tiers;
        $data['zone_id'] = $customer->zone;
        $zoneModel = $customer->zone ? Zone::find($customer->zone) : null;
        $data['zone_name'] = $zoneModel ? $zoneModel->zone : null;
        $zoneWarehouse = $customer->zone ? \App\Models\Warehouse::findForZone((int) $customer->zone) : null;
        $data['zone_warehouse_id'] = $zoneWarehouse ? $zoneWarehouse->id : null;

        // Map status to remarks if needed by frontend
        $data['remarks'] = $customer->status ?? '';

        return response()->json($data);
    }

    // //////////

    public function index()
    {
        $customers = Customer::latest()->get(); // no status filter

        // echo "<pre>";
        // print_r($customers);
        // echo "</pre>";
        // dd();
        return view('admin_panel.customers.index', compact('customers'));
    }

    public function toggleStatus($id)
    {
        $customer = Customer::findOrFail($id);
        $customer->status = $customer->status === 'active' ? 'inactive' : 'active';
        $customer->save();

        return redirect()->back()->with('success', 'Customer status updated.');
    }

    // Add this in CustomerController
    public function getCustomerLedger($id)
    {
        $ledger = CustomerLedger::where('customer_id', $id)->latest()->first();

        return response()->json([
            'closing_balance' => $ledger->closing_balance,
        ]);
    }

    public function markInactive($id)
    {
        $customer = Customer::findOrFail($id);
        $customer->status = 'inactive';
        $customer->save();

        return redirect()->route('customers.index')->with('success', 'Customer marked as inactive.');
    }

    public function inactiveCustomers()
    {
        $customers = Customer::where('status', 'inactive')->latest()->get();

        return view('admin_panel.customers.inactive', compact('customers'));
    }

    public function create()
    {
        $latestId = 'CUST-'.str_pad(Customer::max('id') + 1, 4, '0', STR_PAD_LEFT);
        $salesOfficers = SalesOfficer::orderBy('name')->get();
        $zones = Zone::orderBy('zone')->get();

        return view('admin_panel.customers.create', compact('latestId', 'salesOfficers', 'zones'));
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'customer_id'      => 'nullable|unique:customers',
            'customer_name'    => 'nullable',
            'customer_name_ur' => 'nullable',
            'cnic'             => 'nullable',
            'filer_type'       => 'nullable',
            'zone'             => 'nullable',
            'contact_person'   => 'nullable',
            'mobile'           => 'nullable',
            'email_address'    => 'nullable|email',
            'contact_person_2' => 'nullable',
            'mobile_2'         => 'nullable',
            'email_address_2'  => 'nullable|email',
            'opening_balance'  => 'nullable|numeric',
            'balance_range'    => 'nullable|numeric',
            'address'          => 'nullable',
            'customer_type'    => 'nullable',
            'custom_discount_percentage' => 'nullable|numeric|min:0|max:100',
            'custom_discount_medical' => 'nullable|numeric|min:0|max:100',
            'custom_discount_doctor' => 'nullable|numeric|min:0|max:100',
            'custom_discount_distribution' => 'nullable|numeric|min:0|max:100',
            'sales_officer_id' => 'nullable|exists:sales_officers,id',
            'payment_reminder_date' => 'nullable|date',
            'reminder_day'     => 'nullable|string',
        ]);

        if (empty($data['customer_id'])) {
            $data['customer_id'] = 'CUST-'.str_pad(\App\Models\Customer::max('id') + 1, 4, '0', STR_PAD_LEFT);
        }

        // Customer create
        $customer = Customer::create($data);

        // Ledger & Journal entry agar opening balance dia gaya ho
        $opening = (float) ($data['opening_balance'] ?? 0);
        $this->syncOpeningBalance($customer, $opening);

        if ($request->ajax()) {
            return response()->json([
                'success' => true,
                'message' => 'Customer created successfully.',
                'customer' => $customer
            ]);
        }

        return redirect()->route('customers.index')->with('success', 'Customer created successfully.');
    }

    public function edit($id)
    {
        $customer = Customer::findOrFail($id);
        $salesOfficers = SalesOfficer::orderBy('name')->get();
        $zones = Zone::orderBy('zone')->get();

        return view('admin_panel.customers.edit', compact('customer', 'salesOfficers', 'zones'));
    }

    public function update(Request $request, $id)
    {
        $customer = Customer::findOrFail($id);
        $data = $request->except('_token');

        $customer->update($data);

        // Sync opening balance in JournalEntry & CustomerLedger
        $opening = (float) ($request->opening_balance ?? 0);
        $this->syncOpeningBalance($customer, $opening);

        return redirect()->route('customers.index')->with('success', 'Customer updated successfully.');
    }

    /**
     * Synchronize opening balance in CustomerLedger and JournalEntry.
     */
    private function syncOpeningBalance(Customer $customer, float $newOpening)
    {
        try {
            $balanceService = app(\App\Services\BalanceService::class);
            $journalService = app(\App\Services\JournalEntryService::class);
            $arId = $balanceService->getAccountsReceivableId();
            $entryDate = '1999-12-31';

            // 1. Find existing Opening Balance Journal Entry
            $obJournal = JournalEntry::where(function ($q) use ($customer) {
                $q->where('source_type', Customer::class)->where('source_id', $customer->id);
            })
            ->where(function ($q) {
                $q->where('description', 'Opening Balance')
                  ->orWhere('description', 'LIKE', 'Opening Balance%');
            })
            ->first();

            if (!$obJournal) {
                $obJournal = JournalEntry::where('party_type', Customer::class)
                    ->where('party_id', $customer->id)
                    ->where(function ($q) {
                        $q->where('description', 'Opening Balance')
                          ->orWhere('description', 'LIKE', 'Opening Balance%');
                    })
                    ->first();
            }

            if ($newOpening > 0) {
                if ($obJournal) {
                    $diff = $newOpening - (float) $obJournal->debit;
                    if ($diff != 0) {
                        $account = \App\Models\Account::find($obJournal->account_id ?: $arId);
                        if ($account) {
                            $account->current_balance = ($account->current_balance ?? 0) + $diff;
                            $account->save();
                        }
                        $obJournal->debit = $newOpening;
                        $obJournal->credit = 0;
                        $obJournal->account_id = $obJournal->account_id ?: $arId;
                        $obJournal->party_type = Customer::class;
                        $obJournal->party_id = $customer->id;
                        $obJournal->source_type = Customer::class;
                        $obJournal->source_id = $customer->id;
                        $obJournal->save();
                    }
                } else {
                    $journalService->recordEntry(
                        $customer,
                        $arId,
                        $newOpening, // Debit (Asset)
                        0,           // Credit
                        "Opening Balance",
                        $entryDate,
                        $customer
                    );
                }
            } else {
                if ($obJournal) {
                    $account = \App\Models\Account::find($obJournal->account_id);
                    if ($account) {
                        $account->current_balance = ($account->current_balance ?? 0) - (float) $obJournal->debit + (float) $obJournal->credit;
                        $account->save();
                    }
                    $obJournal->delete();
                }
            }

            // 2. Sync CustomerLedger
            $obLedger = CustomerLedger::where('customer_id', $customer->id)
                ->where(function ($q) {
                    $q->where('previous_balance', 0)->where('opening_balance', '>', 0)
                      ->orWhere('description', 'Opening Balance');
                })
                ->first();

            if ($newOpening > 0) {
                if ($obLedger) {
                    $obLedger->update([
                        'opening_balance' => $newOpening,
                        'closing_balance' => $newOpening,
                    ]);
                } else {
                    CustomerLedger::create([
                        'customer_id' => $customer->id,
                        'admin_or_user_id' => Auth::id() ?? 1,
                        'previous_balance' => 0,
                        'opening_balance' => $newOpening,
                        'closing_balance' => $newOpening,
                        'description' => 'Opening Balance',
                        'created_at' => $customer->created_at ?? now(),
                    ]);
                }
            } else {
                if ($obLedger) {
                    $obLedger->delete();
                }
            }
        } catch (\Exception $e) {
            \Log::error("Customer syncOpeningBalance Error: " . $e->getMessage());
        }
    }

    public function destroy($id)
    {
        $customer = Customer::findOrFail($id);
        $customer->delete();

        return redirect()->route('customers.index')->with('success', 'Customer deleted successfully.');
    }

    // customer ledger start

    // Customer Ledger View
    public function customer_ledger(Request $request)
    {
        if (Auth::check()) {
            
            $customers = Customer::all();
            $ledgerData = collect([]);
            $openingBalance = 0;
            $closingBalance = 0;
            
            if ($request->filled('customer_id')) {
                // Use Balance Service for accurate Statement
                $balanceService = app(\App\Services\BalanceService::class);
                
                $startDate = $request->from_date ?? '2000-01-01';
                $endDate = $request->to_date ?? date('Y-m-d');
                
                $data = $balanceService->getCustomerLedger($request->customer_id, $startDate, $endDate);
                
                $openingBalance = $data['opening_balance'];
                $closingBalance = $data['closing_balance'];
                
                // transform for view
                $ledgerData = collect($data['transactions'])->map(function($t) use ($data) {
                    return (object) [
                        'created_at' => \Carbon\Carbon::parse($t['date']),
                        'customer' => $data['customer'],
                        'description' => $t['description'],
                        'debit' => $t['debit'],
                        'credit' => $t['credit'],
                        'closing_balance' => $t['balance'],
                        // We act as if previous balance is calculated, but views usually use these explicitly now
                        'previous_balance' => $t['balance'] - ($t['debit'] - $t['credit']) 
                    ];
                });
                
            }

            return view('admin_panel.customers.customer_ledger', [
                'CustomerLedgers' => $ledgerData,
                'customers' => $customers,
                'opening_balance' => $openingBalance,
                'closing_balance' => $closingBalance,
            ]);
            
        } else {
            return redirect()->back();
        }
    }
    // customer payment start

    // View all customer payments
    public function customer_payments()
    {
        $payments = CustomerPayment::with('customer')->orderByDesc('id')->get();
        $customers = Customer::all();

        return view('admin_panel.customers.customer_payments', compact('payments', 'customers'));
    }

    // Store a customer payment
    public function store_customer_payment(Request $request)
    {
        $request->validate([
            'customer_id' => 'required|exists:customers,id',
            'amount' => 'required|numeric|min:0',
            'adjustment_type' => 'required|in:plus,minus',
            'payment_method' => 'nullable|string',
            'payment_date' => 'required|date',
            'note' => 'nullable|string',
        ]);

        $userId = Auth::id();

        // Save the payment
        CustomerPayment::create([
            'customer_id' => $request->customer_id,
            'admin_or_user_id' => $userId,
            'amount' => $request->amount,
            'payment_method' => $request->payment_method,
            'payment_date' => $request->payment_date,
            'note' => $request->note,
        ]);

        // Get latest ledger record to calculate new balance
        $latestLedger = CustomerLedger::where('customer_id', $request->customer_id)->latest()->first();

        // Default to opening balance if no ledger exists, or 0
        // If no ledger exists, we assume previous balance is opening balance of customer?
        // But checking 'customers' table again is safer.
        $previousBalance = 0;
        if ($latestLedger) {
            $previousBalance = $latestLedger->closing_balance;
        } else {
            $cust = Customer::find($request->customer_id);
            $previousBalance = $cust->opening_balance ?? 0;
        }

        // Calculate new balance
        $newBalance = $request->adjustment_type === 'plus'
            ? $previousBalance + $request->amount
            : $previousBalance - $request->amount;

        // Create NEW ledger record (Preserve History)
        CustomerLedger::create([
            'customer_id' => $request->customer_id,
            'admin_or_user_id' => $userId,
            'previous_balance' => $previousBalance,
            'opening_balance' => 0, // This is not an "opening" entry, so 0 or null
            'closing_balance' => $newBalance,
            'description' => 'Payment: '.($request->note ?? $request->payment_method),
        ]);

        // Update customer reminder: If they made a payment, set next reminder to +7 days
        $cust = Customer::find($request->customer_id);
        if ($cust) {
            $updateData = [
                'reminder_snoozed_at' => null // clear snooze
            ];

            if ($newBalance > 0) {
                // Only auto-reschedule if they DON'T use a fixed weekly day
                if (!$cust->reminder_day) {
                    $updateData['payment_reminder_date'] = date('Y-m-d', strtotime('+7 days'));
                }
            } else {
                // Clear dynamic date if balance settled
                $updateData['payment_reminder_date'] = null;
            }

            $cust->update($updateData);
        }

        return back()->with('success', 'Payment adjusted and ledger updated.');
    }

    public function snoozeReminder($id)
    {
        $customer = Customer::findOrFail($id);
        $customer->update([
            'reminder_snoozed_at' => date('Y-m-d'),
            // Re-appear next day means we keep the scheduled date as today or past, 
            // but the snooze logic will prevent it from showing today.
        ]);

        return response()->json(['success' => true]);
    }

    public function getReminders()
    {
        $today = date('Y-m-d');
        $todayDay = date('l'); // Monday, Tuesday, etc.
        
        $customers = Customer::where(function($q) use ($today, $todayDay) {
                $q->where(function($sq) use ($today) {
                    $sq->whereNotNull('payment_reminder_date')
                       ->where('payment_reminder_date', '<=', $today);
                })
                ->orWhere('reminder_day', $todayDay);
            })
            ->where(function($q) use ($today) {
                $q->whereNull('reminder_snoozed_at')
                  ->orWhere('reminder_snoozed_at', '<', $today);
            })
            ->get();

        $customerIds = $customers->pluck('id')->toArray();
        $balances = \App\Models\JournalEntry::where('party_type', Customer::class)
            ->whereIn('party_id', $customerIds)
            ->selectRaw('party_id, COALESCE(SUM(debit) - SUM(credit), 0) as balance')
            ->groupBy('party_id')
            ->pluck('balance', 'party_id');

        $reminders = $customers->map(function($c) use ($balances) {
            $balance = (float) ($balances[$c->id] ?? 0);
            if ($balance > 0) {
                return [
                    'id' => $c->id,
                    'name' => $c->customer_name,
                    'balance' => $balance,
                    'date' => $c->reminder_day ?? $c->payment_reminder_date
                ];
            }
            return null;
        })->filter()->values();

        return response()->json(['reminders' => $reminders]);
    }

    public function destroy_payment($id)
    {
        $payment = CustomerPayment::findOrFail($id);

        $customerId = $payment->customer_id;
        $amount = $payment->amount;

        // Latest ledger record for that customer
        $ledger = CustomerLedger::where('customer_id', $customerId)
            ->orderBy('id', 'desc')
            ->first();
        if ($ledger) {
            $ledger->closing_balance += $amount;
            $ledger->save();
        }

        // Delete the payment entry
        $payment->delete();

        return redirect()->back()->with('success', 'Payment deleted and customer ledger updated successfully.');
    }

    public function getByType(Request $request)
    {
        $type = $request->get('type');

        $customers = Customer::where('customer_type', $type)->get(['id', 'customer_name']);

        return response()->json(['customers' => $customers]);
    }
}
