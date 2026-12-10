<?php

namespace App\Models;

/**
 * A quotation to a client (the first step of a sale). Its lines, terms and Before Completion
 * Documents are in quotation_lines / quotation_terms / quotation_documents.
 * A Sales Order can be made from it (one per quotation). The rest: CommercialDocument.
 */
class Quotation extends CommercialDocument
{
    protected static $prefix = 'Q';

    public static $numberColumn = 'quotation_no';
    public static $dateColumn = 'quotation_date';
    public static $secondDateColumn = 'completion_date';

    protected static $lineModel = QuotationLine::class;
    protected static $termModel = QuotationTerm::class;
    protected static $documentModel = QuotationDocument::class;

    protected $casts = [
        'quotation_date'  => 'date',
        'completion_date' => 'date',
        'rfq_declined_at' => 'datetime',
    ];

    // The Sales Order made from this quotation (if any)
    public function salesOrder()
    {
        return $this->hasOne(SalesOrder::class);
    }

    // Its lines sent to vendors for rates (RFQ)
    public function rateRequests()
    {
        return $this->hasMany(RateRequest::class);
    }
}
