<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

// One term on a Work Order (text, picked from the Terms \& Conditions master or typed)
class WorkOrderTerm extends Model
{
    protected $guarded = [];

    public function workOrder()
    {
        return $this->belongsTo(WorkOrder::class);
    }
}
