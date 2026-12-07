<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

// One line sent for rates (a copy of a quotation line: name, unit, qty)
class RateRequestLine extends Model
{
    protected $guarded = [];

    public $timestamps = false;

    public function rateRequest()
    {
        return $this->belongsTo(RateRequest::class);
    }

    public function item()
    {
        return $this->belongsTo(Item::class);
    }

    // Every vendor's rate for this line
    public function rates()
    {
        return $this->hasMany(RateRequestRate::class);
    }
}
