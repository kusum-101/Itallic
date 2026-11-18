<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

// A document of a Material Inward / Outward (kept on the private disk)
class StockVoucherDocument extends Model
{
    protected $guarded = [];

    // The voucher this document belongs to
    public function stockVoucher()
    {
        return $this->belongsTo(StockVoucher::class);
    }
}
