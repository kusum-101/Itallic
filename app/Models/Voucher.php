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

    // Sales: the Sales Order this sale was made from (if any)
    public function salesOrder()
    {
        return $this->belongsTo(SalesOrder::class);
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
