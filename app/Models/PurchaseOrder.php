<?php

namespace App\Models;

/**
 * A Purchase Order this company sends to a supplier (a Sundry Creditors ledger; the column is
 * client_ledger_id like the other commercial documents). Its lines, terms and documents are in
 * purchase_order_lines / purchase_order_terms / purchase_order_documents. The rest: CommercialDocument.
 */
class PurchaseOrder extends CommercialDocument
{
    protected static $prefix = 'PO';

    public static $numberColumn = 'purchase_order_no';
    public static $dateColumn = 'po_date';
    public static $secondDateColumn = 'delivery_date';

    protected static $lineModel = PurchaseOrderLine::class;
    protected static $termModel = PurchaseOrderTerm::class;
    protected static $documentModel = PurchaseOrderDocument::class;

    protected $casts = [
        'po_date'       => 'date',
        'delivery_date' => 'date',
    ];

    // The supplier's quote on an RFQ this PO was made from (null = made by hand)
    public function rateRequestVendor()
    {
        return $this->belongsTo(RateRequestVendor::class);
    }
}
