<?php

namespace App\Models;

/**
 * A Sales Order: made from a quotation (or on its own); later a sale is made from it.
 * Its lines, terms and documents are in sales_order_lines / sales_order_terms / sales_order_documents.
 * The rest: CommercialDocument.
 */
class SalesOrder extends CommercialDocument
{
    protected static $prefix = 'SO';

    public static $numberColumn = 'order_no';
    public static $dateColumn = 'order_date';
    public static $secondDateColumn = 'delivery_date';

    protected static $lineModel = SalesOrderLine::class;
    protected static $termModel = SalesOrderTerm::class;
    protected static $documentModel = SalesOrderDocument::class;

    protected $casts = [
        'order_date'    => 'date',
        'delivery_date' => 'date',
    ];

    // The quotation it was made from (if any)
    public function quotation()
    {
        return $this->belongsTo(Quotation::class);
    }

    // The sale (Sales voucher) made from this order (if any)
    public function sale()
    {
        return $this->hasOne(Voucher::class, 'sales_order_id');
    }
}
