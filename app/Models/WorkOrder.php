<?php

namespace App\Models;

/**
 * A Work Order: an order for services (work) this company gives a vendor (a Sundry Creditors ledger; the
 * column is client_ledger_id like the other commercial documents). Its lines are Services only. Its lines,
 * terms and documents are in work_order_lines / work_order_terms / work_order_documents. The rest: CommercialDocument.
 */
class WorkOrder extends CommercialDocument
{
    protected static $prefix = 'WO';

    public static $numberColumn = 'work_order_no';
    public static $dateColumn = 'wo_date';
    public static $secondDateColumn = 'completion_date';

    protected static $lineModel = WorkOrderLine::class;
    protected static $termModel = WorkOrderTerm::class;
    protected static $documentModel = WorkOrderDocument::class;

    protected $casts = [
        'wo_date'         => 'date',
        'completion_date' => 'date',
    ];
}
