<?php

namespace App\Http\Controllers\Voucher;

use App\Models\CommercialDocument;
use App\Models\Quotation;

/**
 * Quotations (quotations.index, .create, .store, .show, .edit, .update, .destroy).
 * A quotation is the first step (there is no Service Request): a Sales Order is made from it
 * (SalesOrderController, one per quotation), and later a sale from the Sales Order.
 * The pages and saving: CommercialController.
 */
class QuotationController extends CommercialController
{
    // Quotation Status dropdown
    public const STATUSES = ['Approval Awaited', 'Approved', 'Rejected', 'Cancelled'];

    protected function settings(): array
    {
        return [
            'model'           => Quotation::class,
            'label'           => 'Quotation',
            'plural'          => 'Quotations',
            'route'           => 'quotations',
            'documentRoute'   => 'quotation-document',
            'storage'         => 'quotations',
            'noLabel'         => 'Quotation No',
            'dateLabel'       => 'Quotation Date',
            'secondDateLabel' => 'Completion Date',
            'documentLabel'   => 'Before Completion Document',
            'statuses'        => self::STATUSES,
            'defaultStatus'   => 'Approval Awaited',
        ];
    }

    // The list shows each quotation's Sales Order (or the button to make one)
    protected function listWith(): array
    {
        return ['salesOrder'];
    }

    public function create()
    {
        return $this->createPage();
    }

    // Its Sales Order points to it, so that has to go first
    protected function deleteBlockedBy(CommercialDocument $record): ?string
    {
        $order = $record->salesOrder()->first();

        return $order ? 'Quotation ' . $record->docNo() . ' has Sales Order ' . $order->docNo() . ', so it can\'t be deleted. Delete the Sales Order first.' : null;
    }
}
