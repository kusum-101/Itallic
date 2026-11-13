<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LedgerAddress extends Model
{
    protected $guarded = [];

    // The client (ledger) this address belongs to
    public function ledger()
    {
        return $this->belongsTo(Ledger::class);
    }

    public function state()
    {
        return $this->belongsTo(State::class);
    }

    public function district()
    {
        return $this->belongsTo(District::class);
    }

    /**
     * The address in one line, e.g. "E-218B, Sector 63, Noida, Gautam Buddha Nagar, Uttar Pradesh 201301".
     * The city is left out when it is the same as the district. Needs state and district loaded.
     */
    public function fullText()
    {
        $parts = [trim($this->address)];

        if (strcasecmp(trim($this->city), trim($this->district->name ?? '')) != 0) {
            $parts[] = $this->city;
        }

        $parts[] = $this->district->name ?? null;
        $parts[] = $this->state->name ?? null;

        return implode(', ', array_filter($parts)) . ' ' . $this->pin_code;
    }

    // What the sales form needs of this address (VoucherController::partyDetails)
    public function summary()
    {
        return [
            'id'       => $this->id,
            'text'     => $this->fullText(),
            'state_id' => $this->state_id,
        ];
    }
}
