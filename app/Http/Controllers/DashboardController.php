<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Models\Group;
use App\Models\Ledger;
use App\Models\User;
use App\Models\Voucher;
use App\Support\FinancialYear;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Carbon\WeekDay;

class DashboardController extends Controller
{
    // Dashboard page: this year's totals, money to receive / pay, quick links and the setup guide
    public function index()
    {
        $user = User::find(session('user_id'));

        if (!$user) {
            return redirect()->route('login');
        }

        // If no company is selected yet, send the user to pick one
        if (!session('company_id')) {
            return redirect()->route('select-company');
        }

        $companyId = session('company_id');
        $company = Company::find($companyId);

        // The financial year picked in the header (1 April to 31 March)
        $financialYear = FinancialYear::code();
        $yearStart = FinancialYear::start();
        $yearEnd = FinancialYear::end();
        

        // Balances are worked out on this day: today, or the year's last day for a past year
        $today = Carbon::today()->min($yearEnd);

        // Business operations: totals of this financial year
        $totalSale = $this->typeTotal($companyId, 'sales', $financialYear);
        $totalPurchase = $this->typeTotal($companyId, 'purchase', $financialYear);
        $stockValue = $this->stockValue($companyId, Carbon::today()->min($yearEnd));

        // Money to receive (Sundry Debtors) and to pay (Sundry Creditors) on that day, and at the end of the month before
        $lastMonthEnd = $today->copy()->startOfMonth()->subDay();

        $receivable = $this->balance($companyId, ['Sundry Debtors'], $today);
        $receivableBefore = $this->balance($companyId, ['Sundry Debtors'], $lastMonthEnd);

        // A creditor's balance is on the Credit side, so it is turned round to show what we owe
        $payable = -$this->balance($companyId, ['Sundry Creditors'], $today);
        $payableBefore = -$this->balance($companyId, ['Sundry Creditors'], $lastMonthEnd);

        $receivableChange = $this->change($receivable, $receivableBefore);
        $payableChange = $this->change($payable, $payableBefore);

        // The 5 newest account vouchers of the year
        $recentVouchers = Voucher::where('company_id', $companyId)
            ->where('financial_year', $financialYear)
            ->with('drLedger', 'crLedger')
            ->latest('date')->latest('id')
            ->take(5)
            ->get();

        return view('user-management.dashboard', compact(
            'user', 'company', 'financialYear', 'yearStart', 'yearEnd', 'today',
            'totalSale', 'totalPurchase', 'stockValue',
            'receivable', 'payable', 'receivableChange', 'payableChange',
            'recentVouchers'
        ));
    }

    // Total amount of one voucher type (sales, purchase, ...) in a financial year
    private function typeTotal($companyId, $type, $financialYear)
    {
        return (float) Voucher::where('company_id', $companyId)
            ->where('type', $type)
            ->where('financial_year', $financialYear)
            ->sum('amount');
    }

    /**
     * Value of the stock in all godowns on a day: for each item, the quantity left x its average cost.
     *   quantity left = opening + Material Inward - Material Outward (vouchers up to $upTo)
     *   average cost  = (opening value + inward value) / (opening quantity + inward quantity)
     * Godown Transfers are left out: they only move stock between godowns (and carry no rate).
     * An item with nothing left (or less than 0) adds nothing.
     */
    private function stockValue($companyId, $upTo)
    {
        $itemIds = DB::table('items')->where('company_id', $companyId)->pluck('id');

        $openings = DB::table('item_openings')->whereIn('item_id', $itemIds)
            ->groupBy('item_id')
            ->selectRaw('item_id, SUM(quantity) as quantity, SUM(value) as value')
            ->get()
            ->keyBy('item_id');

        $moved = DB::table('stock_voucher_lines')
            ->join('stock_vouchers', 'stock_vouchers.id', '=', 'stock_voucher_lines.stock_voucher_id')
            ->where('stock_vouchers.company_id', $companyId)
            ->where('stock_vouchers.type', '!=', 'godown-transfer')
            ->whereDate('stock_vouchers.date', '<=', $upTo)
            ->groupBy('stock_voucher_lines.item_id')
            ->selectRaw('stock_voucher_lines.item_id,
                SUM(stock_voucher_lines.quantity_in) as quantity_in,
                SUM(CASE WHEN stock_voucher_lines.quantity_in > 0 THEN stock_voucher_lines.value ELSE 0 END) as value_in,
                SUM(stock_voucher_lines.quantity_out) as quantity_out')
            ->get()
            ->keyBy('item_id');

        $total = 0;

        foreach ($itemIds as $itemId) {
            $opening = $openings[$itemId] ?? null;
            $move = $moved[$itemId] ?? null;

            $boughtQuantity = ($opening->quantity ?? 0) + ($move->quantity_in ?? 0);
            $boughtValue = ($opening->value ?? 0) + ($move->value_in ?? 0);
            $left = $boughtQuantity - ($move->quantity_out ?? 0);

            if ($left > 0 && $boughtQuantity > 0) {
                $total += $left * ($boughtValue / $boughtQuantity);
            }
        }

        return round($total, 2);
    }

    /**
     * Balance of all ledgers under some groups, as Debit minus Credit:
     * opening balance + amounts debited - amounts credited.
     * With $upTo, only vouchers up to that date are counted.
     */
    private function balance($companyId, $groupNames, $upTo = null)
    {
        $ledgerIds = $this->ledgerIds($companyId, $groupNames);

        $opening = Ledger::whereIn('id', $ledgerIds)->where('opening_type', 'Dr')->sum('opening_balance')
            - Ledger::whereIn('id', $ledgerIds)->where('opening_type', 'Cr')->sum('opening_balance');

        // Every Dr / Cr row of these ledgers (a voucher can have many rows)
        $totals = Voucher::ledgerTotals($companyId, $upTo ? fn ($query) => $query->where('vouchers.date', '<=', $upTo) : null);

        $debited = array_sum(array_intersect_key($totals['dr'], array_flip($ledgerIds)));
        $credited = array_sum(array_intersect_key($totals['cr'], array_flip($ledgerIds)));

        return round($opening + $debited - $credited, 2);
    }

    // Ids of the ledgers under some default groups (and their sub-groups)
    private function ledgerIds($companyId, $groupNames)
    {
        return Ledger::where('company_id', $companyId)
            ->whereIn('group_id', Group::idsUnder($companyId, $groupNames))
            ->pluck('id')
            ->all();
    }

    // Change from the old amount to the new one, in percent (null when there is nothing to compare with)
    private function change($now, $before)
    {
        if ($before == 0) {
            return $now == 0 ? 0 : null;
        }

        return round(($now - $before) / abs($before) * 100, 1);
    }

}
