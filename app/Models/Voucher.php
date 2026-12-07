<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Voucher extends Model
{
    protected $guarded = [];

    // Amounts as decimal:2, so 12000 from the form and 12000.00 from the database count as the same
    // (saving a sale unchanged must not send it to the buyer company again, InterCompanyEntry::syncFromSale)
    protected $casts = [
        'date'         => 'date',
        'verified_at'  => 'datetime',
        'quote_amount' => 'decimal:2',
        'amount'       => 'decimal:2',
        'due_amount'   => 'decimal:2',
    ];

    protected static function booted()
    {
        // However a sale is deleted, a buyer company that already saved it keeps its voucher and is told
        static::deleting(function (Voucher $voucher) {
            if ($voucher->type == 'sales') {
                InterCompanyEntry::saleDeleted($voucher);
            }
        });
    }

    // The company this voucher belongs to
    public function company()
    {
        return $this->belongsTo(Company::class);
    }

    // The ledger on the Debit side
    public function drLedger()
    {
        return $this->belongsTo(Ledger::class, 'dr_ledger_id');
    }

    // The ledger on the Credit side
    public function crLedger()
    {
        return $this->belongsTo(Ledger::class, 'cr_ledger_id');
    }

    // Every Dr / Cr row, in the order of the form (a voucher can have many: expense, GST, bank ...)
    public function entries()
    {
        return $this->hasMany(VoucherEntry::class)->orderBy('position')->orderBy('id');
    }

    /**
     * Save the Dr / Cr rows: [['ledger_id' => 5, 'side' => 'Dr', 'amount' => 100.00], ...].
     * Without rows: one Dr row (dr_ledger_id) and one Cr row (cr_ledger_id), both of the amount.
     */
    public function saveEntries(?array $rows = null)
    {
        $rows ??= [
            ['ledger_id' => $this->dr_ledger_id, 'side' => 'Dr', 'amount' => $this->amount],
            ['ledger_id' => $this->cr_ledger_id, 'side' => 'Cr', 'amount' => $this->amount],
        ];

        $this->entries()->delete();

        foreach (array_values($rows) as $position => $row) {
            $this->entries()->create([
                'ledger_id' => $row['ledger_id'],
                'side'      => $row['side'],
                'amount'    => $row['amount'],
                'position'  => $position,
            ]);
        }
    }

    /**
     * Everything debited and credited to each ledger of a company, from the Dr / Cr rows:
     * ['dr' => [ledger_id => total], 'cr' => [ledger_id => total]]. $query can narrow the vouchers (e.g. a date).
     */
    public static function ledgerTotals($companyId, ?\Closure $query = null)
    {
        $totals = VoucherEntry::join('vouchers', 'vouchers.id', '=', 'voucher_entries.voucher_id')
            ->where('vouchers.company_id', $companyId)
            ->when($query, fn ($builder) => $query($builder))
            ->groupBy('voucher_entries.ledger_id', 'voucher_entries.side')
            ->selectRaw('voucher_entries.ledger_id, voucher_entries.side, SUM(voucher_entries.amount) as total')
            ->get();

        $result = ['dr' => [], 'cr' => []];

        foreach ($totals as $row) {
            $result[strtolower($row->side)][$row->ledger_id] = (float) $row->total;
        }

        return $result;
    }

    // Sales: the Sales Order this sale was made from (if any)
    public function salesOrder()
    {
        return $this->belongsTo(SalesOrder::class);
    }

    // Payment with a Purchase row: the Material Inward its material came in on (if any)
    public function materialInward()
    {
        return $this->belongsTo(StockVoucher::class, 'material_inward_id');
    }

    // Payment made with "Make Payment" on the Purchase Register: the Purchase it pays (if any)
    public function purchase()
    {
        return $this->belongsTo(Voucher::class, 'purchase_id');
    }

    // Purchase: the Payment made for it with "Make Payment" (if any)
    public function payment()
    {
        return $this->hasOne(Voucher::class, 'purchase_id');
    }

    // Sales: the state the sale is made to (decides CGST + SGST or IGST)
    public function placeOfSupply()
    {
        return $this->belongsTo(State::class, 'place_of_supply_id');
    }

    // The document proofs uploaded with this voucher
    public function documents()
    {
        return $this->hasMany(VoucherDocument::class);
    }

    // The user who created this voucher
    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    // The user who verified this voucher
    public function verifier()
    {
        return $this->belongsTo(User::class, 'verified_by');
    }

    // A Sales voucher sent to another company on this software
    public function sentTo()
    {
        // Its current buyer (entries of buyers it was moved away from are Withdrawn)
        return $this->hasOne(InterCompanyEntry::class, 'sale_voucher_id')->ofMany(['id' => 'max'], function ($query) {
            $query->where('status', '!=', 'Withdrawn');
        });
    }

    // A Purchase voucher booked from another company's sale
    public function receivedFrom()
    {
        return $this->hasOne(InterCompanyEntry::class, 'purchase_voucher_id');
    }

    public function isVerified()
    {
        return $this->status == 'Verified';
    }

    /**
     * Next serial of a voucher type in a financial year. Call inside a DB transaction:
     * lockForUpdate makes a second user saving at the same moment wait, so both can't get the same number.
     */
    public static function nextSerial($companyId, $type, $financialYear)
    {
        return self::where('company_id', $companyId)
            ->where('type', $type)
            ->where('financial_year', $financialYear)
            ->lockForUpdate()
            ->max('serial') + 1;
    }

    /**
     * Financial year of a date. It runs April to March:
     * 09-Oct-2026 -> "26-27", 15-Feb-2027 -> "26-27"
     */
    public static function financialYear($date)
    {
        $startYear = $date->month >= 4 ? $date->year : $date->year - 1;

        return substr($startYear, -2) . '-' . substr($startYear + 1, -2);
    }
}
