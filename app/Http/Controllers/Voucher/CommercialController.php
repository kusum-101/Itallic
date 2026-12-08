<?php

namespace App\Http\Controllers\Voucher;

use App\Http\Controllers\Controller;
use App\Models\Address;
use App\Models\CommercialDocument;
use App\Models\Company;
use App\Models\Group;
use App\Models\Item;
use App\Models\Ledger;
use App\Models\Term;
use App\Models\Unit;
use App\Models\User;
use App\Support\FinancialYear;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Pages shared by Quotations and Sales Orders (list, add, save, view / print, edit, update, delete).
 * Each child controller says what it is in doc(); the views are commercial/list, commercial/form
 * and commercial/show. A line is an Inventory item (Items master: HSN, GST %, unit) or an Account
 * line (a Sales Accounts ledger, e.g. a service, with the HSN / SAC typed in).
 * The amounts are worked out again here from the lines, not taken from the form.
 */
abstract class CommercialController extends Controller
{
    // Tax (%) of a line
    public const TAX_RATES = [0, 0.25, 3, 5, 12, 18, 28];

    public const PROFORMA_PERCENTS = [10, 20, 25, 30, 40, 50, 60, 70, 75, 80, 90, 100];

    public const PROFORMA_TYPES = ['Advance', 'Against Delivery', 'Milestone'];

    /**
     * What this page is about:
     *   model, label (Quotation), plural, route (quotations -> quotations.index, ...), documentRoute,
     *   storage (folder on the private disk), noLabel, dateLabel, secondDateLabel, documentLabel,
     *   statuses, defaultStatus
     */
    abstract protected function settings(): array;

    /**
     * settings() with the party defaults filled in (a Quotation / Sales Order is to a client):
     *   party (label), partyShort, partyGroups (the party's ledgers), serviceGroups (Services lines),
     *   refLabel / refPlaceholder (the po_no box), proforma (show the Proforma Invoice fields),
     *   acceptLabel (the print page's signature),
 *   lineTypes (the line types it can have: inventory = Goods, account = Services)
     */
    protected function doc(): array
    {
        return $this->settings() + [
            'party'          => 'Client Company',
            'partyShort'     => 'client',
            'partyGroups'    => ['Sundry Debtors'],
            'serviceGroups'  => ['Sales Accounts'],
            'refLabel'       => 'PO No',
            'refPlaceholder' => "Client's PO number",
            'proforma'       => true,
            'acceptLabel'    => 'Client Acceptance',
            'lineTypes'      => ['inventory', 'account'],
        ];
    }

    // The list's extra relations (e.g. the quotation's Sales Order)
    protected function listWith(): array
    {
        return [];
    }

    // Extra rules / values of the form (e.g. a Sales Order's quotation)
    protected function extraRules(Request $request, $companyId, ?CommercialDocument $record): array
    {
        return [];
    }

    protected function extraMessages(): array
    {
        return [];
    }

    protected function extraHeader(Request $request, ?CommercialDocument $record): array
    {
        return [];
    }

    // Extra things the Add / Edit form needs (e.g. the quotations a new Sales Order can be made from)
    protected function extraFormData($companyId, ?CommercialDocument $record, ?CommercialDocument $source): array
    {
        return [];
    }

    // Stop a delete (e.g. a quotation that has a Sales Order): the message, or null to go ahead
    protected function deleteBlockedBy(CommercialDocument $record): ?string
    {
        return null;
    }

    // List page: newest first, with search / status / date filters
    public function index(Request $request)
    {
        $user = User::find(session('user_id'));

        if (!$user) {
            return redirect()->route('login');
        }

        $doc = $this->doc();
        $model = $doc['model'];
        $dateColumn = $model::$dateColumn;
        $numberColumn = $model::$numberColumn;

        $records = $model::where('company_id', session('company_id'))
            // Only the financial year picked in the header (like the voucher registers)
            ->where('financial_year', FinancialYear::code())
            ->with(array_merge(['client', 'creator'], $this->listWith()))
            ->when($request->search, function ($query, $search) use ($numberColumn) {
                $query->where(function ($query) use ($search, $numberColumn) {
                    $query->where($numberColumn, 'like', "%{$search}%")
                        ->orWhere('po_no', 'like', "%{$search}%")
                        ->orWhereHas('client', fn ($client) => $client->where('name', 'like', "%{$search}%"));
                });
            })
            ->when($request->status, fn ($query, $status) => $query->where('status', $status))
            ->when($request->from, fn ($query, $from) => $query->whereDate($dateColumn, '>=', $from))
            ->when($request->to, fn ($query, $to) => $query->whereDate($dateColumn, '<=', $to))
            ->orderByDesc($dateColumn)
            ->orderByDesc('id')
            ->get();

        return view('commercial.list', compact('user', 'doc', 'records'));
    }

    /**
     * Add page. $source: another document to start from (e.g. the quotation of a new Sales Order).
     * $copyOptions (Quotation's "Copy details from"): the saved ones of this kind that can be copied, and
     * $copyFrom the one picked: the form starts with its client, lines, terms and other details.
     */
    protected function createPage(?CommercialDocument $source = null, $copyOptions = null, ?CommercialDocument $copyFrom = null)
    {
        $user = User::find(session('user_id'));

        if (!$user) {
            return redirect()->route('login');
        }

        $doc = $this->doc();
        $model = $doc['model'];
        $companyId = session('company_id');
        $financialYear = FinancialYear::code();
        $serial = $model::where('company_id', $companyId)->where('financial_year', $financialYear)->max('serial') + 1;

        // Shown in the No box: the number it will get (given on save)
        $number = $model::number($financialYear, $serial);
        $record = null;

        if ($source) {
            $source->load('lines', 'terms');
        }

        if ($copyFrom) {
            $copyFrom->load('lines', 'terms');
        }

        return view('commercial.form', array_merge(
            compact('user', 'doc', 'record', 'source', 'number', 'copyOptions', 'copyFrom'),
            $this->formData($companyId),
            $this->extraFormData($companyId, $record, $source)
        ));
    }

    // Save a new one
    public function store(Request $request)
    {
        $doc = $this->doc();
        $model = $doc['model'];
        $companyId = session('company_id');
        $data = $this->documentData($request, $companyId);
        // "26-27"
        $financialYear = FinancialYear::code(FinancialYear::of($request->doc_date));

        // A new one goes into the financial year picked in the header
        if ($financialYear != FinancialYear::code()) {
            throw ValidationException::withMessages([
                'doc_date' => 'The ' . $doc['dateLabel'] . ' must be in financial year ' . FinancialYear::label()
                    . '. To enter another year, change the year in the header.',
            ]);
        }

        // The header, its number, lines, terms and documents are saved together
        $record = DB::transaction(function () use ($request, $data, $companyId, $financialYear, $model) {
            $serial = $model::nextSerial($companyId, $financialYear);

            $record = $model::create($data['header'] + $this->extraHeader($request, null) + [
                'company_id'          => $companyId,
                'financial_year'      => $financialYear,
                'serial'              => $serial,
                $model::$numberColumn => $model::number($financialYear, $serial),
                'created_by'          => session('user_id'),
            ]);

            $this->saveChildren($request, $record, $data);

            return $record;
        });

        return redirect()->route($doc['route'] . '.index')
            ->with('success', $doc['label'] . ' ' . $record->docNo() . ' saved successfully.');
    }

    // View page: laid out for printing
    public function show($id)
    {
        $user = User::find(session('user_id'));

        if (!$user) {
            return redirect()->route('login');
        }

        $doc = $this->doc();
        $record = $this->find($id)->load(array_merge(['client', 'placeOfSupply', 'lines', 'terms', 'documents', 'creator'], $this->listWith()));
        $company = Company::find(session('company_id'));
        $companyAddress = Address::where('company_id', session('company_id'))->where('type', 'Billing address')->first();

        return view('commercial.show', compact('user', 'doc', 'record', 'company', 'companyAddress'));
    }

    // Edit page
    public function edit($id)
    {
        $user = User::find(session('user_id'));

        if (!$user) {
            return redirect()->route('login');
        }

        $doc = $this->doc();
        $record = $this->find($id)->load(array_merge(['lines', 'terms', 'documents'], $this->listWith()));
        $number = $record->docNo();
        $source = null;

        return view('commercial.form', array_merge(
            compact('user', 'doc', 'record', 'source', 'number'),
            $this->formData(session('company_id')),
            $this->extraFormData(session('company_id'), $record, $source)
        ));
    }

    // Save changes (the lines and terms are replaced by the ones on the form)
    public function update(Request $request, $id)
    {
        $doc = $this->doc();
        $companyId = session('company_id');
        $record = $this->find($id);
        
        $data = $this->documentData($request, $companyId, $record);

        // The number has the financial year in it, so the date can't move to another year
        if (FinancialYear::code(FinancialYear::of($request->doc_date)) != $record->financial_year) {
            throw ValidationException::withMessages([
                'doc_date' => 'The ' . $doc['dateLabel'] . ' must stay in financial year ' . $record->financial_year . ' (it is part of the ' . $doc['noLabel'] . ').',
            ]);
        }

        DB::transaction(function () use ($request, $record, $data) {
            $record->update($data['header'] + $this->extraHeader($request, $record) + ['updated_by' => session('user_id')]);

            $record->lines()->delete();
            $record->terms()->delete();

            // Saved documents ticked "Remove"
            $record->documents()->whereIn('id', (array) $request->input('remove_documents', []))->get()
                ->each(function ($document) {
                    Storage::disk('local')->delete($document->path);
                    $document->delete();
                });

            $this->saveChildren($request, $record, $data);
        });

        return redirect()->route($doc['route'] . '.index')
            ->with('success', $doc['label'] . ' ' . $record->docNo() . ' updated successfully.');
    }

    // Delete, with its documents
    public function destroy($id)
    {
        $doc = $this->doc();
        $record = $this->find($id);

        if ($message = $this->deleteBlockedBy($record)) {
            return redirect()->route($doc['route'] . '.index')->with('error', $message);
        }

        Storage::disk('local')->deleteDirectory("{$doc['storage']}/{$record->company_id}/{$record->id}");
        $record->delete();

        return redirect()->route($doc['route'] . '.index')
            ->with('success', $doc['label'] . ' ' . $record->docNo() . ' deleted successfully.');
    }

    // Open a document (kept on the private disk)
    public function document($id)
    {
        if (!User::find(session('user_id'))) {
            return redirect()->route('login');
        }

        $model = $this->doc()['model'];
        $document = (new $model)->documents()->getRelated()
            ->whereHas(lcfirst(class_basename($model)), fn ($query) => $query->where('company_id', session('company_id')))
            ->findOrFail($id);

        return Storage::disk('local')->response($document->path, $document->original_name);
    }

    // One of the current company (404 for anything else)
    protected function find($id)
    {
        return $this->doc()['model']::where('company_id', session('company_id'))->findOrFail($id);
    }

    /**
     * What the Add / Edit form needs: clients with their addresses, items, Sales Accounts
     * ledgers, units, the Terms master and the company's state (CGST + SGST or IGST).
     */
    protected function formData($companyId)
    {
        $company = Company::find($companyId);
        $customers = $this->clientsQuery($companyId)->orderBy('name')->get();

        // Inventory lines: the company's items, with what fills the line (HSN, GST %, unit, rate).
        // Rate: the item's Purchase Rate on a supplier's document (Purchase / Work Order), else its Sales Rate;
        // it can still be changed on the line
        $purchaseSide = in_array('Sundry Creditors', $this->doc()['partyGroups'], true);

        $items = Item::where('company_id', $companyId)
            ->with('unit.secondUnit')
            ->orderBy('name')
            ->get()
            ->map(function ($item) use ($purchaseSide) {
                $rate = $purchaseSide ? $item->purchase_rate : $item->sales_rate;

                return [
                    'id'      => $item->id,
                    'name'    => $item->name,
                    'hsn'     => $item->hsn_code,
                    'gst'     => $item->gst_percent !== null ? (float) $item->gst_percent : null,
                    'unit_id' => $item->unit?->quantityUnit()?->id,
                    'rate'    => $rate !== null ? (float) $rate : null,
                ];
            });

        $accounts = $this->accountsQuery($companyId)->orderBy('name')->get(['id', 'name']);

        // UOM dropdown: the simple units (a compound unit's quantity is in its smaller unit)
        $units = Unit::where('company_id', $companyId)->where('type', 'Simple')->orderBy('symbol')->get(['id', 'symbol']);

        // Terms & Condition box: the Terms & Conditions master, as "Title - Term"
        $terms = Term::options($companyId);

        return array_merge(
            compact('company', 'customers', 'items', 'accounts', 'units', 'terms'),
            [
                'taxRates'         => self::TAX_RATES,
                'proformaPercents' => self::PROFORMA_PERCENTS,
                'proformaTypes'    => self::PROFORMA_TYPES,
            ],
            VoucherController::partyData($companyId, $customers)
        );
    }

    // The party: ledgers under Sundry Debtors (clients), or Sundry Creditors for a Purchase / Work Order (suppliers, vendors)
    protected function clientsQuery($companyId)
    {
        return Ledger::where('company_id', $companyId)->whereIn('group_id', Group::idsUnder($companyId, $this->doc()['partyGroups']));
    }

    // Services lines: ledgers under Sales Accounts, or the purchase / expense groups for a Work Order
    protected function accountsQuery($companyId)
    {
        return Ledger::where('company_id', $companyId)->whereIn('group_id', Group::idsUnder($companyId, $this->doc()['serviceGroups']));
    }

    /**
     * Check the form and work out what to save (used by both store and update):
     *   header -> the main row (addresses as text, totals worked out from the lines)
     *   lines  -> the line rows
     *   terms  -> the terms' text
     */
    protected function documentData(Request $request, $companyId, ?CommercialDocument $record = null)
    {
        $doc = $this->doc();
        $model = $doc['model'];
        $clientIds = $this->clientsQuery($companyId)->pluck('id')->all();
        $accountIds = $this->accountsQuery($companyId)->pluck('id')->all();
        $itemIds = Item::where('company_id', $companyId)->pluck('id')->all();
        $unitIds = Unit::where('company_id', $companyId)->pluck('id')->all();

        $request->validate(array_merge([
            'doc_date'            => 'required|date',
            'second_date'         => 'required|date|after_or_equal:doc_date',
            'status'              => ['required', Rule::in($doc['statuses'])],
            'client_ledger_id'    => ['required', Rule::in($clientIds)],
            // One of the client's shipping address ids, "billing" (same as billing) or "saved" (keep the one saved)
            'shipping_address_id' => 'nullable|string|max:20',
            'place_of_supply_id'  => 'nullable|integer|exists:states,id',
            'payment_terms'       => 'nullable|string|max:255',
            'discount_type'       => 'nullable|in:%,₹',
            'po_no'               => 'nullable|string|max:100',
            'proforma_percent'    => ['nullable', Rule::in(self::PROFORMA_PERCENTS)],
            'proforma_type'       => ['nullable', Rule::in(self::PROFORMA_TYPES)],

            'lines'                 => 'required|array|min:1|max:200',
            'lines.*.type'          => ['required', Rule::in($doc['lineTypes'])],
            'lines.*.item_id'       => ['required_if:lines.*.type,inventory', 'nullable', Rule::in($itemIds)],
            'lines.*.ledger_id'     => ['required_if:lines.*.type,account', 'nullable', Rule::in($accountIds)],
            'lines.*.hsn'           => ['required', 'regex:/^\d{4,8}$/'],
            'lines.*.unit_id'       => ['required', Rule::in($unitIds)],
            'lines.*.qty'           => 'required|numeric|gt:0|max:9999999999',
            'lines.*.rate'          => 'required|numeric|gt:0|max:9999999999999',
            'lines.*.disc'          => 'nullable|numeric|min:0|max:9999999999999',
            'lines.*.tax'           => ['required', Rule::in(self::TAX_RATES)],
            'lines.*.specification' => 'nullable|string|max:1000',
            'lines.*.scope'         => 'nullable|string|max:2000',

            'terms'   => 'nullable|array|max:50',
            'terms.*' => 'string|max:1000',

            'documents'   => 'nullable|array|max:10',
            // 1 MB, to keep storage small. Photos are made smaller in the browser before upload
            // (components/documents-field), so only a big PDF should hit this.
            'documents.*' => 'file|mimes:jpg,jpeg,png,webp,pdf|max:1024',
        ], $this->extraRules($request, $companyId, $record)), $this->extraMessages() + [
            'documents.max'              => 'You can attach up to 10 documents at a time.',
            'documents.*.mimes'          => 'Documents must be images (jpg, png, webp) or PDF.',
            'documents.*.max'            => 'Each document must be 1 MB or smaller.',
            'documents.*.file'           => 'A document could not be uploaded. Each one must be 1 MB or smaller.',
            'client_ledger_id.required'  => 'Pick the ' . $doc['party'] . '.',
            'client_ledger_id.in'        => 'Pick a ' . $doc['partyShort'] . ' under ' . implode(' / ', $doc['partyGroups']) . '.',
            'lines.required'             => 'Add at least one line item.',
            'lines.*.hsn.regex'          => 'The HSN/SAC Code of every line must be 4 to 8 digits.',
            'lines.*.item_id.in'         => 'A line has an item that is not in this company.',
            'lines.*.type.in'            => 'A ' . $doc['label'] . ' can only have ' . ($doc['lineTypes'] == ['inventory'] ? 'Goods' : 'Services') . ' lines.',
            'lines.*.ledger_id.in'       => 'A Services line must be a ' . implode(' / ', $doc['serviceGroups']) . ' ledger.',
            'second_date.after_or_equal' => 'The ' . $doc['secondDateLabel'] . ' can\'t be before the ' . $doc['dateLabel'] . '.',
        ]);

        // ----- Client: GSTIN and addresses, read from the ledger and kept as text -----
        $client = Ledger::with('addresses.state', 'addresses.district')->find($request->client_ledger_id);
        $sameClient = $record && $record->client_ledger_id == $client->id;
        $billing = $client->addresses->firstWhere('type', 'Billing');
        $shippingRows = $client->addresses->where('type', 'Shipping');

        if ($request->shipping_address_id == 'saved' && $sameClient) {
            $shippingText = $record->shipping_address;
            $shippingStateId = $record->place_of_supply_id;
        } else {
            $shipping = $shippingRows->firstWhere('id', (int) $request->shipping_address_id) ?? $shippingRows->first() ?? $billing;
            $shippingText = $shipping?->fullText();
            $shippingStateId = $shipping?->state_id;
        }

        $billingText = $billing?->fullText() ?? ($sameClient ? $record->billing_address : null);

        if (!$billingText) {
            throw ValidationException::withMessages(['client_ledger_id' => 'The ' . $doc['partyShort'] . ' has no billing address: add it in the ' . $doc['partyShort'] . '\'s ledger.']);
        }

        // Place of supply: the one picked, else the shipping address's state
        $placeId = $request->place_of_supply_id ?: $shippingStateId;

        if (!$placeId) {
            throw ValidationException::withMessages(['place_of_supply_id' => 'Pick the Place of Supply.']);
        }

        // Same state as the company (or the company's state isn't known): CGST + SGST, else IGST
        $companyStateId = VoucherController::companyStateId($companyId);
        $inter = $companyStateId && $placeId != $companyStateId;

        // ----- Lines: names and units as text, the amounts worked out here -----
        $items = Item::whereIn('id', collect($request->lines)->pluck('item_id')->filter())->get()->keyBy('id');
        $accounts = Ledger::whereIn('id', collect($request->lines)->pluck('ledger_id')->filter())->get()->keyBy('id');
        $units = Unit::whereIn('id', collect($request->lines)->pluck('unit_id'))->get()->keyBy('id');
        $discountType = $request->discount_type ?: null;

        $lines = [];
        $taxable = 0;
        $taxTotal = 0;

        foreach (array_values($request->lines) as $index => $line) {
            $isItem = $line['type'] == 'inventory';
            $qty = round((float) $line['qty'], 3);
            $rate = round((float) $line['rate'], 2);
            $gross = $qty * $rate;
            $disc = $discountType ? round((float) ($line['disc'] ?? 0), 2) : 0;
            $discountAmount = round(min(max($discountType == '%' ? $gross * $disc / 100 : $disc, 0), $gross), 2);
            $lineTaxable = round($gross - $discountAmount, 2);
            $taxPercent = (float) $line['tax'];
            $lineTax = round($lineTaxable * $taxPercent / 100, 2);

            $taxable += $lineTaxable;
            $taxTotal += $lineTax;

            $lines[] = [
                'sort'            => $index + 1,
                'line_type'       => $line['type'],
                'item_id'         => $isItem ? $line['item_id'] : null,
                'ledger_id'       => $isItem ? null : $line['ledger_id'],
                'name'            => $isItem ? $items[$line['item_id']]->name : $accounts[$line['ledger_id']]->name,
                'hsn_code'        => $line['hsn'],
                'unit_id'         => $line['unit_id'],
                'unit_name'       => $units[$line['unit_id']]->symbol,
                'qty'             => $qty,
                'rate'            => $rate,
                'discount'        => $disc,
                'discount_amount' => $discountAmount,
                'taxable_amount'  => $lineTaxable,
                'tax_percent'     => $taxPercent,
                'tax_amount'      => $lineTax,
                'amount'          => round($lineTaxable + $lineTax, 2),
                'specification'   => trim((string) ($line['specification'] ?? '')) ?: null,
                'scope_of_work'   => trim((string) ($line['scope'] ?? '')) ?: null,
            ];
        }

        $taxable = round($taxable, 2);
        $taxTotal = round($taxTotal, 2);
        $exact = round($taxable + $taxTotal, 2);
        $total = round($exact);
        $cgst = $inter ? 0 : round($taxTotal / 2, 2);

        $terms = collect($request->input('terms', []))->map(fn ($term) => trim($term))->filter()->unique()->values()->all();

        return [
            'header' => [
                $model::$dateColumn       => $request->doc_date,
                $model::$secondDateColumn => $request->second_date,
                'status'                  => $request->status,
                'client_ledger_id'        => $client->id,
                'client_gst_no'           => $client->gst_no,
                'billing_address'         => $billingText,
                'shipping_address'        => $shippingText ?? $billingText,
                'place_of_supply_id'      => $placeId,
                'payment_terms'           => $request->payment_terms,
                'discount_type'           => $discountType,
                'po_no'                   => $request->po_no,
                // A Purchase Order has no Proforma Invoice fields
                'proforma_percent'        => $doc['proforma'] ? ($request->proforma_percent ?: null) : null,
                'proforma_type'           => $doc['proforma'] ? ($request->proforma_type ?: null) : null,
                'taxable_amount'          => $taxable,
                'cgst'                    => $cgst,
                // SGST takes what is left, so CGST + SGST is always the whole tax
                'sgst'                    => $inter ? 0 : round($taxTotal - $cgst, 2),
                'igst'                    => $inter ? $taxTotal : 0,
                'round_off'               => round($total - $exact, 2),
                'total_amount'            => $total,
            ],
            'lines' => $lines,
            'terms' => $terms,
        ];
    }

    // Lines, terms and new documents
    protected function saveChildren(Request $request, CommercialDocument $record, array $data)
    {
        $record->lines()->createMany($data['lines']);

        foreach ($data['terms'] as $index => $term) {
            $record->terms()->create(['sort' => $index + 1, 'text' => $term]);

            // A term typed here (not in the master yet) is added to the master, so it can be picked next time
            Term::remember($record->company_id, $term);
        }

        // storage/app/private/{quotations|sales-orders}/{company}/{id}/
        foreach ($request->file('documents', []) as $file) {
            $record->documents()->create([
                'path'          => $file->store("{$this->doc()['storage']}/{$record->company_id}/{$record->id}", 'local'),
                'original_name' => $file->getClientOriginalName(),
                'size'          => $file->getSize(),
            ]);
        }
    }
}
