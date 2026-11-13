<?php

namespace App\Http\Controllers\Voucher;

use App\Models\WorkOrder;

/**
 * Work Orders (work-orders.index, .create, .store, .show, .edit, .update, .destroy).
 * An order for services (work: installation, repair, labour, transport ...) this company gives a vendor
 * (a Sundry Creditors ledger). Its lines are Services only: ledgers under Purchase Accounts, Direct Expenses
 * or Indirect Expenses. Material (Goods) is ordered on a Purchase Order. The pages and saving: CommercialController.
 */
class WorkOrderController extends CommercialController
{
    // Work Order Status dropdown
    public const STATUSES = ['Draft', 'Issued', 'In Progress', 'Completed', 'Cancelled'];

    protected function settings(): array
    {
        return [
            'model'           => WorkOrder::class,
            'label'           => 'Work Order',
            'plural'          => 'Work Orders',
            'route'           => 'work-orders',
            'documentRoute'   => 'work-order-document',
            'storage'         => 'work-orders',
            'noLabel'         => 'WO No',
            'dateLabel'       => 'WO Date',
            'secondDateLabel' => 'Completion Date',
            'documentLabel'   => 'WO Document',
            'statuses'        => self::STATUSES,
            'defaultStatus'   => 'Draft',

            // The party is a vendor (who does the work)
            'party'           => 'Vendor',
            'partyShort'      => 'vendor',
            'partyGroups'     => ['Sundry Creditors'],
            'serviceGroups'   => ['Purchase Accounts', 'Direct Expenses', 'Indirect Expenses'],
            'refLabel'        => 'Vendor Ref No',
            'refPlaceholder'  => "Vendor's quotation / ref no",
            'proforma'        => false,
            'acceptLabel'     => 'Vendor Acceptance',
            // Services only
            'lineTypes'       => ['account'],
        ];
    }

    public function create()
    {
        return $this->createPage();
    }
}
