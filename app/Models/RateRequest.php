<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Rate Card: a quotation's lines sent to vendors for their rates (RateCardController).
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
     * Needs lines.rates.vendor loaded. Returns [line id => collection of RateRequestRate].
     */
    public function levels()
    {
        $levels = [];

        foreach ($this->lines as $line) {
            $levels[$line->id] = $line->rates
                ->sortBy(fn ($rate) => [(float) $rate->rate, $rate->vendor->submitted_at?->timestamp ?? PHP_INT_MAX, $rate->id])
                ->values();
        }

        return $levels;
    }

    // Offer total: each line at its lowest rate x qty (lines no vendor quoted are left out)
    public function offerTotal(?array $levels = null)
    {
        $levels = $levels ?? $this->levels();
        $total = 0;

        foreach ($this->lines as $line) {
            $best = $levels[$line->id]->first();

            if ($best) {
                $total += round($best->rate * $line->qty, 2);
            }
        }

        return $total;
    }
}
