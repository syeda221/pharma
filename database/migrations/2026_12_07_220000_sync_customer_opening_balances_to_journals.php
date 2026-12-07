<?php

use App\Models\Customer;
use App\Models\CustomerLedger;
use App\Models\JournalEntry;
use App\Services\BalanceService;
use App\Services\JournalEntryService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $balanceService = app(BalanceService::class);
        $journalService = app(JournalEntryService::class);
        $arId = $balanceService->getAccountsReceivableId();

        $customers = Customer::orderBy('id')->get();

        foreach ($customers as $c) {
            $hasObJournal = JournalEntry::where('party_type', Customer::class)
                ->where('party_id', $c->id)
                ->where(function ($q) {
                    $q->where('description', 'Opening Balance')
                        ->orWhere('description', 'LIKE', 'Opening Balance%');
                })
                ->exists();

            if ($hasObJournal) {
                continue;
            }

            $openCol = round((float) ($c->opening_balance ?? 0), 2);
            $rawPrev = round((float) ($c->getRawOriginal('previous_balance') ?? 0), 2);
            $jeBal = round((float) JournalEntry::where('party_type', Customer::class)
                ->where('party_id', $c->id)
                ->selectRaw('COALESCE(SUM(debit) - SUM(credit), 0) as b')
                ->value('b'), 2);

            $firstCL = CustomerLedger::where('customer_id', $c->id)->orderBy('id', 'asc')->first();
            $lastCL = CustomerLedger::where('customer_id', $c->id)->orderBy('id', 'desc')->first();
            $firstPrev = $firstCL ? round((float) ($firstCL->previous_balance ?? 0), 2) : 0.0;
            $clClose = $lastCL ? round((float) ($lastCL->closing_balance ?? 0), 2) : null;

            $syncOpening = 0.0;

            if ($openCol > 0) {
                $syncOpening = $openCol;
            } elseif ($firstCL && $firstPrev > 0) {
                // Case 1: Clean CustomerLedger chain where (rawPrev - jeBal) equals firstPrev
                $isCleanOb = abs(($rawPrev - $jeBal) - $firstPrev) <= 0.01
                    && abs(($clClose ?? $rawPrev) - $rawPrev) <= 0.01;

                // Case 2: Raw previous_balance was later overwritten by jeBal accessor, but CustomerLedger preserves opening
                $isAccessorWiped = abs($rawPrev - $jeBal) <= 0.01
                    && $clClose !== null
                    && $clClose >= ($jeBal + $firstPrev - 0.01);

                // Case 3: Pre-system opening recorded in first CustomerLedger row and rawPrev >= jeBal
                $hasPreSystemCL = ($rawPrev >= ($jeBal - 0.01));

                if ($isCleanOb || $isAccessorWiped || $hasPreSystemCL) {
                    $syncOpening = $firstPrev;
                }
            } elseif (! $firstCL && abs($jeBal) <= 0.01 && $rawPrev > 0) {
                // Imported customer with opening balance only in previous_balance and zero transactions yet
                $syncOpening = $rawPrev;
            }

            if ($syncOpening <= 0) {
                continue;
            }

            // Record Opening Balance Journal Entry dated pre-2000 so all date ranges show it in Opening (B/F)
            $journalService->recordEntry(
                $c,
                $arId,
                $syncOpening,
                0,
                'Opening Balance',
                '1999-12-31',
                $c
            );

            $updateCols = [
                'opening_balance' => $syncOpening,
                'updated_at' => now(),
            ];
            // Restore raw previous_balance if it had been overwritten down to jeBal
            if (abs($rawPrev - $jeBal) <= 0.01) {
                $updateCols['previous_balance'] = round($jeBal + $syncOpening, 2);
            }

            DB::table('customers')->where('id', $c->id)->update($updateCols);
        }
    }

    public function down(): void
    {
        // Reversible only for migration-synced entries if explicitly needed
    }
};
