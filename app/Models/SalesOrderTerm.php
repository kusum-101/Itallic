<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

// One term on a Sales Order (text)
class SalesOrderTerm extends Model
{
    protected $guarded = [];

    public function salesOrder()
    {
        return $this->belongsTo(SalesOrder::class);
    }
}
