<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

// One line of a Sales Order: an Inventory item or an Account line (a Sales Accounts ledger)
class SalesOrderLine extends Model
{
    protected $guarded = [];

    public function salesOrder()
    {
        return $this->belongsTo(SalesOrder::class);
    }
}
