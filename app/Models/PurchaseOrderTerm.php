<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

// One term on a Purchase Order (text, picked from the Terms & Conditions master or typed)
class PurchaseOrderTerm extends Model
{
    protected $guarded = [];

    public function purchaseOrder()
    {
        return $this->belongsTo(PurchaseOrder::class);
    }
}
