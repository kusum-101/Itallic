<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class StockVoucher extends Model
{
    protected $guarded = [];

    protected $casts = [
        'date'        => 'date',
        'verified_at' => 'datetime',
    ];

    // The company this voucher belongs to
    public function company()
    {
        return $this->belongsTo(Company::class);
    }

    // The supplier / customer the material came from or went to (can be null)
    public function party()
    {
        return $this->belongsTo(Ledger::class, 'ledger_id');
    }

    // The Purchase Order this inward is against (can be null)
    public function purchaseOrder()
    {
        return $this->belongsTo(PurchaseOrder::class);
    }

    // The Sales Order this outward is against (can be null)
    public function salesOrder()
    {
        return $this->belongsTo(SalesOrder::class);
    }

    // Material Inward: the voucher (a Payment) its purchase is booked on (if any)
    public function paidBy()
    {
        return $this->hasOne(Voucher::class, 'material_inward_id');
    }

    // One row per item: item, godown, quantity, rate, value
    public function lines()
    {
        return $this->hasMany(StockVoucherLine::class);
    }

    /**
     * Godown Transfer: its rows as moves, one per item moved. Each move is saved as two rows, in this
     * order (StockVoucherController::transferRows): quantity_out from the From godown, then quantity_in
     * to the To godown. Each: item, item_id, from, from_godown_id, to, to_godown_id, quantity, remark.
     */
    public function transfers()
    {
        return $this->lines->sortBy('id')->values()->chunk(2)->map(function ($pair) {
            $out = $pair->first();
            $in = $pair->last();

            return (object) [
                'item'           => $out->item,
                'item_id'        => $out->item_id,
                'from'           => $out->godown,
                'from_godown_id' => $out->godown_id,
                'to'             => $in->godown,
                'to_godown_id'   => $in->godown_id,
                'quantity'       => (float) $out->quantity_out,
                'remark'         => $out->remark,
            ];
        })->values();
    }

    // Uploaded documents (challan, bill, ...)
    public function documents()
    {
        return $this->hasMany(StockVoucherDocument::class);
    }

    // The user who created this voucher
    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    // The user who verified this voucher
    public function verifier()
    {
        return $this->belongsTo(User::class, 'verified_by');
    }

    public function isVerified()
    {
        return $this->status == 'Verified';
    }
}
