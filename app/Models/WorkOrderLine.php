<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

// One line of a Work Order: a Services line (a Purchase Accounts / Direct Expenses / Indirect Expenses ledger)
class WorkOrderLine extends Model
{
    protected $guarded = [];

    public function workOrder()
    {
        return $this->belongsTo(WorkOrder::class);
    }
}
