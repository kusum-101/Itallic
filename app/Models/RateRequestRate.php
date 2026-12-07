<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

// A vendor's rate for one line of a rate request (per unit, before GST)
class RateRequestRate extends Model
{
    protected $guarded = [];

    public function vendor()
    {
        return $this->belongsTo(RateRequestVendor::class, 'rate_request_vendor_id');
    }

    public function line()
    {
        return $this->belongsTo(RateRequestLine::class, 'rate_request_line_id');
    }
}
