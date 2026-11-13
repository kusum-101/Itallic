<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

// One term on a quotation (text, picked from the Terms & Conditions master or typed)
class QuotationTerm extends Model
{
    protected $guarded = [];

    public function quotation()
    {
        return $this->belongsTo(Quotation::class);
    }
}
