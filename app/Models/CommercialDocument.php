<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * What a Quotation and a Sales Order have in common: a client with addresses, lines (Inventory items or
 * Account lines), terms, documents, GST totals, and a number like Q/26-27/0001 or SO/26-27/0001.
 * Each one says its own prefix, columns and child models below.
 */
abstract class CommercialDocument extends Model
{
    protected $guarded = [];

    // Start of the number, e.g. Q
    protected static $prefix;

    // The number and the two dates, e.g. quotation_no, quotation_date, completion_date
    public static $numberColumn;
    public static $dateColumn;
    public static $secondDateColumn;

    // The child models, e.g. QuotationLine
    protected static $lineModel;
    protected static $termModel;
    protected static $documentModel;

    public function company()
    {
        return $this->belongsTo(Company::class);
    }

    // The client (a Sundry Debtors ledger)
    public function client()
    {
        return $this->belongsTo(Ledger::class, 'client_ledger_id');
    }

    // Location: the state it is made to (CGST + SGST or IGST)
    public function placeOfSupply()
    {
        return $this->belongsTo(State::class, 'place_of_supply_id');
    }

    public function lines()
    {
        return $this->hasMany(static::$lineModel)->orderBy('sort');
    }

    public function terms()
    {
        return $this->hasMany(static::$termModel)->orderBy('sort');
    }

    public function documents()
    {
        return $this->hasMany(static::$documentModel);
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    // Its number and dates, whatever the columns are called
    public function docNo()
    {
        return $this->{static::$numberColumn};
    }

    public function docDate()
    {
        return $this->{static::$dateColumn};
    }

    public function secondDate()
    {
        return $this->{static::$secondDateColumn};
    }

    /**
     * The next serial of a company in a financial year. Run it inside a transaction:
     * lockForUpdate keeps two saved at the same moment from getting the same number.
     */
    public static function nextSerial($companyId, $financialYear)
    {
        return static::where('company_id', $companyId)
            ->where('financial_year', $financialYear)
            ->lockForUpdate()
            ->max('serial') + 1;
    }

    // Q/26-27/0001, SO/26-27/0001
    public static function number($financialYear, $serial)
    {
        return static::$prefix . '/' . $financialYear . '/' . str_pad($serial, 4, '0', STR_PAD_LEFT);
    }

    // 8260 -> "Eight Thousand Two Hundred and Sixty Rupees Only" (Indian system: lakh, crore)
    public static function amountInWords($amount)
    {
        $ones = ['', 'One', 'Two', 'Three', 'Four', 'Five', 'Six', 'Seven', 'Eight', 'Nine', 'Ten', 'Eleven', 'Twelve',
            'Thirteen', 'Fourteen', 'Fifteen', 'Sixteen', 'Seventeen', 'Eighteen', 'Nineteen'];
        $tens = ['', '', 'Twenty', 'Thirty', 'Forty', 'Fifty', 'Sixty', 'Seventy', 'Eighty', 'Ninety'];

        $belowHundred = fn ($n) => $n < 20 ? $ones[$n] : $tens[intdiv($n, 10)] . ($n % 10 ? ' ' . $ones[$n % 10] : '');
        $belowThousand = fn ($n, $and) => trim(
            ($n >= 100 ? $ones[intdiv($n, 100)] . ' Hundred ' : '')
            . ($n % 100 ? (($n >= 100 || $and) ? 'and ' : '') . $belowHundred($n % 100) : '')
        );

        $n = (int) floor(abs($amount));

        if (!$n) {
            return 'Zero Rupees Only';
        }

        $crore = intdiv($n, 10000000); $n %= 10000000;
        $lakh = intdiv($n, 100000); $n %= 100000;
        $thousand = intdiv($n, 1000); $n %= 1000;

        $parts = [];
        if ($crore) $parts[] = $belowThousand($crore, false) . ' Crore';
        if ($lakh) $parts[] = $belowHundred($lakh) . ' Lakh';
        if ($thousand) $parts[] = $belowHundred($thousand) . ' Thousand';
        if ($n) $parts[] = $belowThousand($n, ($crore || $lakh || $thousand) && $n < 100);

        return implode(' ', $parts) . ' Rupees Only';
    }
}
