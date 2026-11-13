<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

// A document of a Purchase Order (kept on the private disk)
class PurchaseOrderDocument extends Model
{
    protected $guarded = [];

    public function purchaseOrder()
    {
        return $this->belongsTo(PurchaseOrder::class);
    }
}
