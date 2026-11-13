<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

// One line of a quotation: an Inventory item or an Account line (a Sales Accounts ledger)
class QuotationLine extends Model
{
    protected $guarded = [];

    public function quotation()
    {
        return $this->belongsTo(Quotation::class);
    }
}
