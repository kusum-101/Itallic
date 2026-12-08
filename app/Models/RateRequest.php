<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * RFQ: a quotation's lines (or items typed in, without a quotation: quotation_id null, title)
 * sent to vendors for their rates (RateCardController).
 * Each vendor fills its rate per line through its own link until deadline_at. Per line the rates from
 * lowest to highest are L1, L2, L3 ..., and the Offer Price is the lowest (L1), whichever vendor gave it.
 */
class RateRequest extends Model
{
    protected $guarded = [];

    protected $casts = [
        'deadline_at' => 'datetime',
    ];

    public function quotation()
    {
        return $this->belongsTo(Quotation::class);
    }

    public function company()
    {
        return $this->belongsTo(Company::class);
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function lines()
    {
        return $this->hasMany(RateRequestLine::class)->orderBy('sort');
    }

    public function vendors()
    {
        return $this->hasMany(RateRequestVendor::class)->orderBy('id');
    }

    // Its name: the quotation's number, or for one without a quotation its title
    public function label()
    {
        return $this->quotation?->docNo() ?? ($this->title ?: 'RFQ #' . $this->id);
    }

    // Vendors can still fill / change their rates
    public function isOpen()
    {
        return $this->deadline_at->isFuture();
    }

    // "2 days 3 hours left", or null once closed
    public function timeLeft()
    {
        return $this->isOpen() ? now()->diffForHumans($this->deadline_at, ['syntax' => \Carbon\CarbonInterface::DIFF_ABSOLUTE, 'parts' => 2]) . ' left' : null;
    }

    /**
     * Per line, its rates from lowest to highest (L1 first). An equal rate: the vendor who saved first comes first.
     * A rate of 0 means the vendor doesn't have the item, so it is left out (never the lowest).
     * Needs lines.rates.vendor loaded. Returns [line id => collection of RateRequestRate].
     */
    public function levels()
    {
        $levels = [];

        foreach ($this->lines as $line) {
            $levels[$line->id] = $line->rates
                ->filter(fn ($rate) => (float) $rate->rate > 0)
                ->sortBy(fn ($rate) => [(float) $rate->rate, $rate->vendor->submitted_at?->timestamp ?? PHP_INT_MAX, $rate->id])
                ->values();
        }

        return $levels;
    }

    /**
     * Per line its Final Rate: the rate of the vendor fixed for it (final_vendor_id, picked from L1 / L2 ...),
     * else the lowest (L1). Returns [line id => ['rate' => RateRequestRate|null, 'fixed' => bool]];
     * 'fixed' is false when nothing was picked, or the picked vendor has no rate for it any more.
     */
    public function finals(?array $levels = null)
    {
        $levels = $levels ?? $this->levels();
        $finals = [];

        foreach ($this->lines as $line) {
            $picked = $line->final_vendor_id
                ? $levels[$line->id]->firstWhere('rate_request_vendor_id', $line->final_vendor_id)
                : null;

            $finals[$line->id] = ['rate' => $picked ?? $levels[$line->id]->first(), 'fixed' => (bool) $picked];
        }

        return $finals;
    }

    // Final total: each line at its Final Rate x qty (lines no vendor quoted are left out)
    public function finalTotal(?array $levels = null)
    {
        $total = 0;

        foreach ($this->finals($levels) as $lineId => $final) {
            if ($final['rate']) {
                $total += round($final['rate']->rate * $this->lines->firstWhere('id', $lineId)->qty, 2);
            }
        }

        return $total;
    }
}
