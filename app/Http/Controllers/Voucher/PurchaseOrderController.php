<?php

namespace App\Http\Controllers\Voucher;

use App\Models\CommercialDocument;
use App\Models\Item;
use App\Models\PurchaseOrder;
use App\Models\RateRequestVendor;
use App\Models\StockVoucher;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Purchase Orders (purchase-orders.index, .create, .store, .show, .edit, .update, .destroy).
 * An order for material this company sends to a supplier (a Sundry Creditors ledger). Its lines are Goods
 * only (items of the Items master); services are ordered on a Work Order. The pages and saving: CommercialController.
 */
class PurchaseOrderController extends CommercialController
{
    // Purchase Order Status dropdown
    public const STATUSES = ['Draft', 'Sent to Supplier', 'Partially Received', 'Received', 'Cancelled'];

    protected function settings(): array
    {
        return [
            'model'           => PurchaseOrder::class,
            'label'           => 'Purchase Order',
            'plural'          => 'Purchase Orders',
            'route'           => 'purchase-orders',
            'documentRoute'   => 'purchase-order-document',
            'storage'         => 'purchase-orders',
            'noLabel'         => 'PO No',
            'dateLabel'       => 'PO Date',
            'secondDateLabel' => 'Delivery Date',
            'documentLabel'   => 'PO Document',
            'statuses'        => self::STATUSES,
            'defaultStatus'   => 'Draft',

            // The party is a supplier
            'party'           => 'Supplier',
            'partyShort'      => 'supplier',
            'partyGroups'     => ['Sundry Creditors'],
            'serviceGroups'   => ['Purchase Accounts'],
            'refLabel'        => 'Supplier Ref No',
            'refPlaceholder'  => "Supplier's quotation / ref no",
            'proforma'        => false,
            'acceptLabel'     => 'Supplier Acceptance',
            // Goods (material) only: services go on a Work Order
            'lineTypes'       => ['inventory'],
        ];
    }

    /**
     * Add page. ?rate_quote={rate_request_vendors.id}: a supplier's quote on an RFQ picked, so the page
     * opens again filled from it (supplier, its Final Rate lines, Supplier Ref No).
     */
    public function create(Request $request)
    {
        if ($request->rate_quote) {
            $quote = $this->openQuotes(session('company_id'))->firstWhere('vendor.id', (int) $request->rate_quote);

            if (!$quote) {
                return redirect()->route('purchase-orders.create')
                    ->with('warning', 'That RFQ already has a Purchase Order, or none of its items are this supplier\'s Final Rate.');
            }

            $response = redirect()->route('purchase-orders.create')->withInput($quote['input']);

            return $quote['skipped']
                ? $response->with('warning', 'Left out (not in the Item master): ' . implode(', ', $quote['skipped']) . '. Add them as items to put them on a PO.')
                : $response;
        }

        return $this->createPage();
    }

    /**
     * Add page: the RFQs a PO can be made from: per RFQ vendor that is a ledger, has no PO
     * yet and is the Final Rate of at least one item (an Item master item), newest first.
     * Each: ['vendor' => RateRequestVendor, 'input' => form fields, 'skipped' => line names, 'amount' => total].
     */
    private function openQuotes($companyId)
    {
        $vendors = RateRequestVendor::whereNotNull('ledger_id')
            ->whereDoesntHave('purchaseOrder')
            ->whereHas('rateRequest', fn ($query) => $query->where('company_id', $companyId))
            ->with('rateRequest.quotation', 'rateRequest.lines.rates.vendor')
            ->orderByDesc('rate_request_id')
            ->get();

        $items = Item::where('company_id', $companyId)->with('unit.secondUnit')->get()->keyBy('id');
        $finals = [];
        $quotes = collect();

        foreach ($vendors as $vendor) {
            $rateRequest = $vendor->rateRequest;
            $finals[$rateRequest->id] ??= $rateRequest->finals();

            $built = $vendor->purchaseOrderInput($finals[$rateRequest->id], $items);

            if ($built['input']) {
                $quotes->push(['vendor' => $vendor] + $built);
            }
        }

        return $quotes;
    }

    protected function extraFormData($companyId, ?CommercialDocument $record, ?CommercialDocument $source): array
    {
        return $record ? [] : ['rateQuotes' => $this->openQuotes($companyId)];
    }

    // A new PO may point to an open RFQ of this company, of the supplier picked
    protected function extraRules(Request $request, $companyId, ?CommercialDocument $record): array
    {
        if ($record) {
            return [];
        }

        $open = $this->openQuotes($companyId)
            ->filter(fn ($quote) => $quote['vendor']->ledger_id == $request->client_ledger_id)
            ->pluck('vendor.id')
            ->all();

        return ['rate_request_vendor_id' => ['nullable', Rule::in($open)]];
    }

    protected function extraMessages(): array
    {
        return ['rate_request_vendor_id.in' => 'The RFQ is not of this supplier, or it already has a Purchase Order.'];
    }

    // The RFQ is set when the PO is made, and stays (not changed on Edit)
    protected function extraHeader(Request $request, ?CommercialDocument $record): array
    {
        return $record ? [] : ['rate_request_vendor_id' => $request->rate_request_vendor_id ?: null];
    }

    /**
     * A PO with material received against it (a Material Inward) can't be edited: saving replaces its
     * lines, and the inward rows point to them. Its status follows the inwards by itself
     * (StockVoucherController::refreshPurchaseOrderStatus).
     */
    public function edit($id)
    {
        if ($message = $this->receivedBlock($this->find($id), 'edited')) {
            return redirect()->route('purchase-orders.index')->with('error', $message);
        }

        return parent::edit($id);
    }

    public function update(Request $request, $id)
    {
        if ($message = $this->receivedBlock($this->find($id), 'edited')) {
            return redirect()->route('purchase-orders.index')->with('error', $message);
        }

        return $this->withUnitWarning(parent::update($request, $id));
    }

    protected function deleteBlockedBy(CommercialDocument $record): ?string
    {
        return $this->receivedBlock($record, 'deleted');
    }

    // Set by documentData when a Goods line is not in its item's unit: shown as a warning after saving
    private ?string $unitWarning = null;

    public function store(Request $request)
    {
        return $this->withUnitWarning(parent::store($request));
    }

    /**
     * A Goods line should be in its item's own unit: Material Inward counts the item in that unit,
     * so what is pending (PO qty - received) is only right when both are the same unit.
     * It is still saved, with a warning (the form warns too, as the UOM is picked).
     */
    protected function documentData(Request $request, $companyId, ?CommercialDocument $record = null)
    {
        $data = parent::documentData($request, $companyId, $record);

        $items = Item::where('company_id', $companyId)
            ->whereIn('id', collect($data['lines'])->pluck('item_id')->filter())
            ->with('unit.secondUnit')
            ->get()
            ->keyBy('id');

        $mismatches = [];

        foreach ($data['lines'] as $line) {
            $unit = $line['item_id'] ? $items[$line['item_id']]->unit?->quantityUnit() : null;

            if ($unit && $line['unit_id'] != $unit->id) {
                $mismatches[] = $line['name'] . ' is in ' . $line['unit_name'] . ' (its item unit is ' . $unit->symbol . ')';
            }
        }

        $this->unitWarning = $mismatches
            ? 'Saved, but check the UOM: ' . implode('; ', $mismatches) . '. Material Inward counts an item in its own unit, so the quantity left to receive on this PO may not be right.'
            : null;

        return $data;
    }

    // The save's redirect, with the UOM warning when there is one
    private function withUnitWarning($response)
    {
        return $this->unitWarning ? $response->with('warning', $this->unitWarning) : $response;
    }

    // The message when material has come against this PO, else null
    private function receivedBlock(CommercialDocument $record, $action): ?string
    {
        $inward = StockVoucher::where('purchase_order_id', $record->id)->orderBy('id')->first();

        if (!$inward) {
            return null;
        }

        return $record->docNo() . ' can\'t be ' . $action . ': material has been received against it (Material Inward '
            . $inward->voucher_no . '). Delete its Material Inward entries first.';
    }
}
