<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

// A document of a Work Order (kept on the private disk)
class WorkOrderDocument extends Model
{
    protected $guarded = [];

    public function workOrder()
    {
        return $this->belongsTo(WorkOrder::class);
    }
}
