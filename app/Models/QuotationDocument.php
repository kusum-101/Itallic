<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

// A Before Completion Document of a quotation (kept on the private disk)
class QuotationDocument extends Model
{
    protected $guarded = [];

    public function quotation()
    {
        return $this->belongsTo(Quotation::class);
    }
}
