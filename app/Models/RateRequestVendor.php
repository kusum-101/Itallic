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

    // The Purchase Order made from this vendor's Final Rates (one at most)
    public function purchaseOrder()
    {
        return $this->hasOne(PurchaseOrder::class);
    }

    // The vendor's page
    public function link()
    {
        return route('vendor-rates', $this->token);
    }

    /**
     * What fills a new Purchase Order from this vendor's quote: the lines whose Final Rate is this vendor's,
     * at that rate. Needs rateRequest.lines.rates.vendor loaded.
     * Returns ['input' => form fields (old input of purchase-orders.create) or null, 'skipped' => line names,
     * 'amount' => total of the lines]. A line typed in without an Item master item can't go on a PO: skipped.
     */
    public function purchaseOrderInput(?array $finals = null, $items = null)
    {
        $rateRequest = $this->rateRequest;
        $finals = $finals ?? $rateRequest->finals();
        $items = $items ?? Item::where('company_id', $rateRequest->company_id)->with('unit.secondUnit')->get()->keyBy('id');

        $lines = [];
        $skipped = [];
        $amount = 0;

        foreach ($finals as $lineId => $final) {
            if (!$final['rate'] || $final['rate']->rate_request_vendor_id != $this->id) {
                continue;
            }

            $line = $rateRequest->lines->firstWhere('id', $lineId);
            $item = $line->item_id ? $items->get($line->item_id) : null;

            if (!$item) {
                $skipped[] = $line->name;
                continue;
            }

            $unit = $item->unit?->quantityUnit();
            $amount += round($final['rate']->rate * $line->qty, 2);

            $lines[] = [
                'type'          => 'inventory',
                'item_id'       => $item->id,
                'ledger_id'     => null,
                'hsn'           => $item->hsn_code,
                'unit_id'       => $unit?->id,
                'qty'           => (float) $line->qty,
                'rate'          => (float) $final['rate']->rate,
                'disc'          => 0,
                'tax'           => $item->gst_percent !== null ? (float) $item->gst_percent : null,
                'specification' => $final['rate']->remark,
                'scope'         => null,
                'name'          => $item->name,
                'unit_name'     => $unit?->symbol ?? $line->unit_name,
            ];
        }

        $input = $lines ? [
            'client_ledger_id'       => $this->ledger_id,
            'po_no'                  => 'RFQ ' . $rateRequest->label(),
            'rate_request_vendor_id' => $this->id,
            'lines'                  => $lines,
        ] : null;

        return compact('input', 'skipped', 'amount');
    }
}
