<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

// One Dr / Cr row of an account voucher: a ledger, its side and its amount
class VoucherEntry extends Model
{
    protected $guarded = [];

    protected $casts = [
        'amount' => 'decimal:2',
    ];

    public function voucher()
    {
        return $this->belongsTo(Voucher::class);
    }

    public function ledger()
    {
        return $this->belongsTo(Ledger::class);
    }
}
