<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A vendor a rate request was sent to: a Sundry Creditors ledger, or only a name (not in the system yet).
 * It fills its rates at route('vendor-rates', token), no login needed; the link is copied from the
 * comparison page and sent on WhatsApp etc.
 */
class RateRequestVendor extends Model
{
    protected $guarded = [];

    protected $casts = [
        'submitted_at' => 'datetime',
    ];

    public function rateRequest()
    {
        return $this->belongsTo(RateRequest::class);
    }

    public function ledger()
    {
        return $this->belongsTo(Ledger::class);
    }

    public function rates()
    {
        return $this->hasMany(RateRequestRate::class);
    }

    // The vendor's page
    public function link()
    {
        return route('vendor-rates', $this->token);
    }
}
