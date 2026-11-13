<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

// A document of a Sales Order (kept on the private disk)
class SalesOrderDocument extends Model
{
    protected $guarded = [];

    public function salesOrder()
    {
        return $this->belongsTo(SalesOrder::class);
    }
}
