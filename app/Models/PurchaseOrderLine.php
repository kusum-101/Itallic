<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

// One line of a Purchase Order: an Inventory item (Goods). Services are ordered on a Work Order
class PurchaseOrderLine extends Model
{
    protected $guarded = [];

    public function purchaseOrder()
    {
        return $this->belongsTo(PurchaseOrder::class);
    }

    // The Material Inward rows that brought this line's material in
    public function receivedLines()
    {
        return $this->hasMany(StockVoucherLine::class);
    }
}
