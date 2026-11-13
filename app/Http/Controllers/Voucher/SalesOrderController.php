<?php

namespace App\Http\Controllers\Voucher;

use App\Models\CommercialDocument;
use App\Models\Quotation;
use App\Models\SalesOrder;
use App\Models\StockVoucher;
use App\Support\FinancialYear;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Sales Orders (sales-orders.index, .create, .store, .show, .edit, .update, .destroy).
 * Usually made from a quotation: /sales-orders/create?quotation={id} starts the form with the
 * quotation's client, lines and terms. One Sales Order per quotation. A sale is made from it later.
 * The pages and saving: CommercialController.
 */
class SalesOrderController extends CommercialController
{
    // Sales Order Status dropdown
    public const STATUSES = ['Open', 'In Progress', 'Completed', 'Cancelled'];

    // Quotations that can't become a Sales Order
    public const CLOSED_QUOTATION = ['Rejected', 'Cancelled'];

    protected function settings(): array
    {
        return [
            'model'           => SalesOrder::class,
            'label'           => 'Sales Order',
            'plural'          => 'Sales Orders',
            'route'           => 'sales-orders',
            'documentRoute'   => 'sales-order-document',
            'storage'         => 'sales-orders',
            'noLabel'         => 'Sales Order No',
            'dateLabel'       => 'Order Date',
            'secondDateLabel' => 'Delivery Date',
            'documentLabel'   => 'Order Document',
            'statuses'        => self::STATUSES,
            'defaultStatus'   => 'Open',
        ];
    }

    // The list and the view show the quotation it was made from, and its sale (or "Make Sale")
    protected function listWith(): array
    {
        return ['quotation', 'sale'];
    }

    // Its sale and its Material Outward entries point to it, so they have to go first
    protected function deleteBlockedBy(CommercialDocument $record): ?string
    {
        $sale = $record->sale()->first();

        if ($sale) {
            return 'Sales Order ' . $record->docNo() . ' has sale ' . $sale->voucher_no . ', so it can\'t be deleted. Delete the sale first.';
        }

        return $this->sentBlock($record, 'deleted');
    }

    /**
     * An order with material sent against it (a Material Outward) can't be edited: saving replaces its
     * lines, and the outward rows point to them.
     */
    public function edit($id)
    {
        if ($message = $this->sentBlock($this->find($id), 'edited')) {
            return redirect()->route('sales-orders.index')->with('error', $message);
        }

        return parent::edit($id);
    }

    public function update(Request $request, $id)
    {
        if ($message = $this->sentBlock($this->find($id), 'edited')) {
            return redirect()->route('sales-orders.index')->with('error', $message);
        }

        return parent::update($request, $id);
    }

    // The message when material has gone out against this order, else null
    private function sentBlock(CommercialDocument $record, $action): ?string
    {
        $outward = StockVoucher::where('sales_order_id', $record->id)->orderBy('id')->first();

        if (!$outward) {
            return null;
        }

        return $record->docNo() . ' can\'t be ' . $action . ': material has been sent against it (Material Outward '
            . $outward->voucher_no . '). Delete its Material Outward entries first.';
    }

    // Add page; ?quotation={id}: start from that quotation
    public function create(Request $request)
    {
        $quotation = null;

        if ($request->quotation) {
            $quotation = Quotation::where('company_id', session('company_id'))->with('salesOrder')->findOrFail($request->quotation);

            if ($quotation->salesOrder) {
                return redirect()->route('sales-orders.show', $quotation->salesOrder->id)
                    ->with('error', 'Quotation ' . $quotation->docNo() . ' already has Sales Order ' . $quotation->salesOrder->docNo() . '.');
            }

            if (in_array($quotation->status, self::CLOSED_QUOTATION)) {
                return redirect()->route('quotations.index')
                    ->with('error', 'Quotation ' . $quotation->docNo() . ' is ' . $quotation->status . ', so a Sales Order can\'t be made from it.');
            }
        }

        return $this->createPage($quotation);
    }

    // Add page: the Quotation No dropdown, the quotations a new order can be made from
    // (no Sales Order yet, not Rejected / Cancelled), newest first
    protected function extraFormData($companyId, ?CommercialDocument $record, ?CommercialDocument $source): array
    {
        if ($record) {
            return [];
        }

        $openQuotations = Quotation::where('company_id', $companyId)
            // Only the financial year picked in the header
            ->where('financial_year', FinancialYear::code())
            ->whereNotIn('status', self::CLOSED_QUOTATION)
            ->whereDoesntHave('salesOrder')
            ->with('client')
            ->orderByDesc('quotation_date')
            ->orderByDesc('id')
            ->get();

        return compact('openQuotations');
    }

    // A new order may point to a quotation of this company that has no order yet and isn't closed
    protected function extraRules(Request $request, $companyId, ?CommercialDocument $record): array
    {
        if ($record) {
            return [];
        }

        $open = Quotation::where('company_id', $companyId)
            ->where('financial_year', FinancialYear::code())
            ->whereNotIn('status', self::CLOSED_QUOTATION)
            ->whereDoesntHave('salesOrder')
            ->pluck('id')
            ->all();

        return ['quotation_id' => ['nullable', Rule::in($open)]];
    }

    protected function extraMessages(): array
    {
        return ['quotation_id.in' => 'This quotation already has a Sales Order, or it is Rejected / Cancelled.'];
    }

    // The quotation is set when the order is made, and stays (not changed on Edit)
    protected function extraHeader(Request $request, ?CommercialDocument $record): array
    {
        return $record ? [] : ['quotation_id' => $request->quotation_id ?: null];
    }
}
