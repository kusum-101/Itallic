<?php

namespace App\Http\Controllers\Voucher;

use App\Http\Controllers\Controller;
use App\Models\Address;
use App\Models\Group;
use App\Models\InterCompanyEntry;
use App\Models\Ledger;
use App\Models\LedgerAddress;
use App\Models\SalesOrder;
use App\Models\State;
use App\Models\User;
use App\Models\Voucher;
use App\Models\VoucherDocument;
use App\Support\FinancialYear;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class VoucherController extends Controller
{
    /**
     * Every account voucher uses the same pages (Add / Edit form, Register, View).
     * Only these settings differ:
     *   label  -> shown in headings and field labels
     *   prefix -> start of the voucher number, e.g. Jv/26-27/00001
     *   dr, cr -> default groups whose ledgers can be picked on the Debit / Credit side
     *             (their sub-groups count too). Empty = all ledgers.
     *   party  -> (optional) the customer's / supplier's side: picking that ledger shows its GSTIN,
     *             billing / shipping address and place of supply, which are saved with the voucher.
     *             These types get the Dr / Cr rows form (voucher/entry-voucher)
     *   party_label -> what that ledger is called on the form (Customer / Supplier)
     *   tax    -> (optional) the side whose dropdown also lists the Duties & Taxes ledgers (e.g. GST rows of a sale)
     *
     * To add a new voucher type, add one line here: its routes (/type,
     * /type-register, ...) are made from this list in routes/web.php.
     */
    public const TYPES = [
        'journal'  => ['label' => 'Journal',  'prefix' => 'Jv',  'dr' => [], 'cr' => []],
        'sales'    => ['label' => 'Sales',    'prefix' => 'Sl',  'dr' => ['Sundry Debtors'], 'cr' => ['Sales Accounts'], 'party' => 'dr', 'party_label' => 'Customer', 'tax' => 'cr'],
        'purchase' => ['label' => 'Purchase', 'prefix' => 'Pur', 'dr' => ['Purchase Accounts'], 'cr' => ['Sundry Creditors'], 'party' => 'cr', 'party_label' => 'Supplier'],
        'receipt'  => ['label' => 'Receipt',  'prefix' => 'Rct', 'dr' => ['Bank Accounts', 'Cash-in-Hand'], 'cr' => ['Sundry Debtors', 'Loans (Liability)']],
        'payment'  => ['label' => 'Payment',  'prefix' => 'Pmt', 'dr' => ['Sundry Creditors', 'Direct Expenses', 'Indirect Expenses'],'cr' => ['Bank Accounts', 'Cash-in-Hand']],
        'contra'   => ['label' => 'Contra',   'prefix' => 'Ctr', 'dr' => ['Bank Accounts', 'Cash-in-Hand'], 'cr' => ['Bank Accounts', 'Cash-in-Hand']],
    ];

    public const REFERENCES = ['New Ref', 'Against Ref', 'Advance', 'On Account'];

    // Rows shown on one page of the register
    private const PER_PAGE = 50;

    // The Dr / Cr rows of the form being saved, checked by entryRows() (set in voucherData)
    private array $entryRows = [];

    // Register page: all vouchers of this type for the current company, with filters
    public function index(Request $request)
    {
        $user = User::find(session('user_id'));

        if (!$user) {
            return redirect()->route('login');
        }

        $companyId = session('company_id');
        $type = $this->type();
        $voucher = self::TYPES[$type];

        $query = $this->filteredVouchers($request, $type, $companyId);

        $vouchers = $query->paginate(self::PER_PAGE)->withQueryString();

        // "Ledger" filter dropdown: every ledger this voucher type can use on either side
        $ledgerOptions = $this->ledgersUnder($companyId, $voucher['dr'])
            ->merge($this->ledgersUnder($companyId, $voucher['cr']))
            ->unique('id')
            ->sortBy('name');

        return view('voucher.list-voucher', compact('user', 'type', 'voucher', 'vouchers', 'ledgerOptions'));
    }

    // Export to Excel: every voucher that matches the register's filters, as a .csv file
    public function export(Request $request)
    {
        if (!User::find(session('user_id'))) {
            return redirect()->route('login');
        }

        $type = $this->type();
        $voucher = self::TYPES[$type];

        $vouchers = $this->filteredVouchers($request, $type, session('company_id'))->get();

        return response()->streamDownload(function () use ($vouchers, $voucher) {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, [
                'S.No.', $voucher['label'] . ' No', 'Date', 'Debit Account (Dr)', 'Credit Account (Cr)', 'Narration',
                'Reference', 'Bill No', 'Quote Amount', 'Amount', 'Due Amount', 'Status', 'Created Date', 'Created By',
            ]);

            foreach ($vouchers as $index => $entry) {
                fputcsv($handle, [
                    $index + 1,
                    $entry->voucher_no,
                    $entry->date->format('d-m-Y'),
                    $entry->drLedger->name,
                    $entry->crLedger->name,
                    $entry->narration,
                    $entry->reference,
                    $entry->bill_no,
                    $entry->quote_amount,
                    $entry->amount,
                    $entry->due_amount,
                    $entry->status,
                    $entry->created_at->format('d-m-Y h:i A'),
                    $entry->creator->name ?? '-',
                ]);
            }

            fclose($handle);
        }, $type . '-register.csv', ['Content-Type' => 'text/csv']);
    }

    // Add page: the form to create a new voucher of this type
    public function create()
    {
        $user = User::find(session('user_id'));

        if (!$user) {
            return redirect()->route('login');
        }

        $companyId = session('company_id');
        $type = $this->type();
        $voucher = self::TYPES[$type];

        // Ledgers for the Debit / Credit Account dropdowns
        $drLedgers = $this->ledgersUnder($companyId, $voucher['dr']);
        $crLedgers = $this->ledgersUnder($companyId, $voucher['cr']);

        // No saved voucher yet: the form (shared with the Edit page) starts empty
        $entry = null;

        // The number this voucher will get, shown in the No box
        $nextNo = $this->nextNumber($companyId, $type);

        // Sales: /sales?sales_order={id} starts from that Sales Order
        $salesOrder = null;
        $prefill = null;

        if ($type == 'sales' && request('sales_order')) {
            $salesOrder = SalesOrder::where('company_id', $companyId)->with('quotation', 'lines', 'sale')->findOrFail(request('sales_order'));

            if ($salesOrder->sale) {
                return redirect()->route('sales.show', $salesOrder->sale->id)
                    ->with('error', 'Sales Order ' . $salesOrder->docNo() . ' already has sale ' . $salesOrder->sale->voucher_no . '.');
            }

            if ($salesOrder->status == 'Cancelled') {
                return redirect()->route('sales-orders.index')
                    ->with('error', 'Sales Order ' . $salesOrder->docNo() . ' is Cancelled, so a sale can\'t be made from it.');
            }

            $prefill = $this->salesOrderPrefill($salesOrder, $crLedgers);
        }

        return view($this->formView($type), array_merge(
            compact('user', 'type', 'voucher', 'entry', 'drLedgers', 'crLedgers', 'nextNo', 'salesOrder', 'prefill') + ['taxLedgers' => $this->taxLedgers($companyId, $voucher), 'allLedgers' => $this->allLedgers($companyId, $voucher)],
            $this->partyView($companyId, $voucher, $drLedgers, $crLedgers)
        ));
    }

    /**
     * What a sale made from a Sales Order starts with:
     *   dr     -> the customer (the order's client), cr -> the Sales account, amount -> the order's total.
     *   The Sales account: the order's first Account line ledger (a Sales Accounts ledger), else the
     *   only Sales ledger, else none (picked on the form).
     *   quote_amount -> the quotation's total (else the order's), narration, place_of_supply_id.
     */
    private function salesOrderPrefill(SalesOrder $order, $crLedgers)
    {
        $salesIds = $crLedgers->pluck('id');
        $salesLedger = $order->lines->where('line_type', 'account')->pluck('ledger_id')->first(fn ($id) => $salesIds->contains($id))
            ?? ($crLedgers->count() == 1 ? $crLedgers->first()->id : null);

        return [
            'dr'                 => $order->client_ledger_id,
            'cr'                 => $salesLedger,
            'amount'             => (float) $order->total_amount,
            'quote_amount'       => (float) ($order->quotation->total_amount ?? $order->total_amount),
            'narration'          => 'Against Sales Order ' . $order->docNo() . ($order->quotation ? ' (Quotation ' . $order->quotation->docNo() . ')' : ''),
            'place_of_supply_id' => $order->place_of_supply_id,
        ];
    }

    // Save the new voucher
    public function store(Request $request)
    {
        $companyId = session('company_id');
        $type = $this->type();

        $data = $this->voucherData($request, $type, $companyId);
        $financialYear = Voucher::financialYear(Carbon::parse($request->date));

        // Sales made from a Sales Order: an order of this company that has no sale yet and isn't Cancelled
        $salesOrderId = null;

        if ($type == 'sales' && $request->filled('sales_order_id')) {
            $order = SalesOrder::where('company_id', $companyId)
                ->where('status', '!=', 'Cancelled')
                ->whereDoesntHave('sale')
                ->find($request->sales_order_id);

            if (!$order) {
                throw ValidationException::withMessages(['sales_order_id' => 'This Sales Order already has a sale, or it is Cancelled.']);
            }

            // The sale's customer must be the order's client
            if ($order->client_ledger_id != $request->dr_ledger_id) {
                throw ValidationException::withMessages(['dr_ledger_id' => 'The customer must be the Sales Order\'s client (' . ($order->client->name ?? '') . ').']);
            }

            $salesOrderId = $order->id;
        }

        // A new voucher goes into the financial year picked in the header
        if ($financialYear != FinancialYear::code()) {
            throw ValidationException::withMessages([
                'date' => 'The date must be in financial year ' . FinancialYear::label()
                    . ' (' . FinancialYear::start()->format('d-m-Y') . ' to ' . FinancialYear::end()->format('d-m-Y') . ').'
                    . ' To enter another year, change the year in the header.',
            ]);
        }

        // Voucher, its number and its documents are saved together: if one fails, nothing is saved
        $entry = DB::transaction(function () use ($request, $data, $type, $companyId, $financialYear, $salesOrderId) {
            $serial = Voucher::nextSerial($companyId, $type, $financialYear);

            $entry = Voucher::create(array_merge($data, [
                'company_id'     => $companyId,
                'type'           => $type,
                'sales_order_id' => $salesOrderId,
                'financial_year' => $financialYear,
                'serial'         => $serial,
                // e.g. Jv/26-27/00001
                'voucher_no'     => self::voucherNumber($type, $financialYear, $serial),
                'created_by'     => session('user_id'),
            ]));

            $entry->saveEntries($this->entryRows);
            $this->saveDocuments($request, $entry);

            // The Sales Order is done once its sale is made
            if ($salesOrderId) {
                SalesOrder::where('id', $salesOrderId)->update(['status' => 'Completed']);
            }

            // A sale to another company on this software goes to its Incoming Vouchers
            if ($type == 'sales') {
                InterCompanyEntry::syncFromSale($entry);
            }

            return $entry;
        });

        // Save & Next (Sales form): straight to a new, empty form
        return redirect()->route($request->boolean('save_next') ? $type : $type . '-register')
            ->with('success', self::TYPES[$type]['label'] . ' ' . $entry->voucher_no . ' saved successfully.');
    }

    // View page: every detail of one voucher
    public function show(Request $request, $id)
    {
        $user = User::find(session('user_id'));

        if (!$user) {
            return redirect()->route('login');
        }

        $type = $this->type();
        $voucher = self::TYPES[$type];

        $entry = $this->findVoucher($id)->load('drLedger', 'crLedger', 'entries.ledger', 'placeOfSupply', 'salesOrder', 'documents', 'creator', 'verifier', 'sentTo.toCompany', 'receivedFrom.fromCompany', 'receivedFrom.sale');

        return view('voucher.show-voucher', compact('user', 'type', 'voucher', 'entry'));
    }

    // Edit page: the form to edit an existing voucher
    public function edit(Request $request, $id)
    {
        $user = User::find(session('user_id'));

        if (!$user) {
            return redirect()->route('login');
        }

        $companyId = session('company_id');
        $type = $this->type();
        $voucher = self::TYPES[$type];

        $entry = $this->findVoucher($id)->load('documents', 'salesOrder', 'entries');

        if ($entry->isVerified()) {
            return redirect()->route($type . '-register')->with('error', $this->lockedMessage($entry));
        }

        $drLedgers = $this->ledgersUnder($companyId, $voucher['dr']);
        $crLedgers = $this->ledgersUnder($companyId, $voucher['cr']);

        return view($this->formView($type), array_merge(
            compact('user', 'type', 'voucher', 'entry', 'drLedgers', 'crLedgers') + ['salesOrder' => $entry->salesOrder, 'prefill' => null, 'taxLedgers' => $this->taxLedgers($companyId, $voucher), 'allLedgers' => $this->allLedgers($companyId, $voucher)],
            $this->partyView($companyId, $voucher, $drLedgers, $crLedgers)
        ));
    }

    // Save changes to an existing voucher
    public function update(Request $request, $id)
    {
        $companyId = session('company_id');
        $type = $this->type();

        $entry = $this->findVoucher($id);

        if ($entry->isVerified()) {
            return redirect()->route($type . '-register')->with('error', $this->lockedMessage($entry));
        }

        $data = $this->voucherData($request, $type, $companyId, $entry);

        // The voucher number has the financial year in it, so the date can't move to another year
        if (Voucher::financialYear(Carbon::parse($request->date)) != $entry->financial_year) {
            throw ValidationException::withMessages([
                'date' => 'The date must stay in financial year ' . $entry->financial_year . ' (' . $entry->voucher_no . ').',
            ]);
        }

        // Documents ticked "Remove" on the form
        $removed = $entry->documents()->whereIn('id', (array) $request->input('remove_documents', []))->get();

        DB::transaction(function () use ($request, $entry, $data, $removed, $type) {
            $entry->update(array_merge($data, ['updated_by' => session('user_id')]));

            $entry->documents()->whereIn('id', $removed->pluck('id'))->delete();

            $entry->saveEntries($this->entryRows);
            $this->saveDocuments($request, $entry);

            // The buyer company gets the edited sale again
            if ($type == 'sales') {
                InterCompanyEntry::syncFromSale($entry);
            }
        });

        // Files go only after the rows are really gone
        Storage::disk('local')->delete($removed->pluck('path')->all());

        return redirect()->route($type . '-register')
            ->with('success', self::TYPES[$type]['label'] . ' ' . $entry->voucher_no . ' updated successfully.');
    }

    // Delete a voucher (and its document files)
    public function destroy(Request $request, $id)
    {
        $type = $this->type();

        $entry = $this->findVoucher($id);

        if ($entry->isVerified()) {
            return redirect()->route($type . '-register')->with('error', $this->lockedMessage($entry));
        }

        $paths = $entry->documents()->pluck('path')->all();

        // voucher_documents rows go with the voucher (onDelete cascade). For a sale, a buyer company
        // that already saved it is told (Voucher::booted), in the same transaction.
        DB::transaction(function () use ($entry) {
            // A sale made from a Sales Order: the order is open again (a new sale can be made from it)
            if ($entry->sales_order_id) {
                SalesOrder::where('id', $entry->sales_order_id)->where('status', 'Completed')->update(['status' => 'Open']);
            }

            $entry->delete();
        });

        Storage::disk('local')->delete($paths);

        return redirect()->route($type . '-register')
            ->with('success', self::TYPES[$type]['label'] . ' ' . $entry->voucher_no . ' deleted successfully.');
    }

    // Verify a voucher, or unverify it again. A verified voucher can't be edited or deleted.
    public function verify(Request $request, $id)
    {
        $entry = $this->findVoucher($id);

        if ($entry->isVerified()) {
            $entry->update(['status' => 'Not Verified', 'verified_by' => null, 'verified_at' => null]);
            $message = $entry->voucher_no . ' is not verified any more.';
        } else {
            $entry->update(['status' => 'Verified', 'verified_by' => session('user_id'), 'verified_at' => now()]);
            $message = $entry->voucher_no . ' verified.';
        }

        return back()->with('success', $message);
    }

    // Open one document proof. Files are on the private disk, so they can only be
    // reached through here, and only by a user of the company the voucher belongs to.
    public function document($id)
    {
        if (!User::find(session('user_id'))) {
            return redirect()->route('login');
        }

        $document = VoucherDocument::whereHas('voucher', function ($query) {
            $query->where('company_id', session('company_id'));
        })->findOrFail($id);

        return Storage::disk('local')->response($document->path, $document->original_name);
    }

    // The voucher type of the current page (journal, sales, ...): set on each route in routes/web.php
    private function type()
    {
        return request()->route('type');
    }

    // The Add / Edit form: types with a party (Sales, Purchase) get the Dr / Cr rows page
    // (Sales with its GST part), the others share one
    private function formView($type)
    {
        return empty(self::TYPES[$type]['party']) ? 'voucher.voucher' : 'voucher.entry-voucher';
    }

    // One voucher of the current company and the current type (404 for anything else)
    private function findVoucher($id)
    {
        return Voucher::where('company_id', session('company_id'))
            ->where('type', $this->type())
            ->findOrFail($id);
    }

    private function lockedMessage(Voucher $entry)
    {
        return $entry->voucher_no . ' is verified. Unverify it first to edit or delete it.';
    }

    /**
     * The register's list with its filters applied, newest first.
     * Used by both the register page and Export to Excel, so they always match.
     */
    private function filteredVouchers(Request $request, $type, $companyId)
    {
        return Voucher::where('company_id', $companyId)
            ->where('type', $type)
            // Only the financial year picked in the header
            ->where('financial_year', FinancialYear::code())
            ->with('drLedger', 'crLedger', 'documents', 'creator')
            ->when($request->voucher_no, function ($query, $voucherNo) {
                $query->where('voucher_no', 'like', "%{$voucherNo}%");
            })
            // A voucher shows up when this ledger is in any of its Dr / Cr rows
            ->when($request->ledger, function ($query, $ledgerId) {
                $query->whereHas('entries', fn ($entries) => $entries->where('ledger_id', $ledgerId));
            })
            ->when($request->bill_no, function ($query, $billNo) {
                $query->where('bill_no', 'like', "%{$billNo}%");
            })
            ->when($request->status, function ($query, $status) {
                $query->where('status', $status);
            })
            ->when($request->from, function ($query, $from) {
                $query->whereDate('date', '>=', $from);
            })
            ->when($request->to, function ($query, $to) {
                $query->whereDate('date', '<=', $to);
            })
            ->orderByDesc('date')
            ->orderByDesc('id');
    }

    /**
     * Check the form and return the values to save (used by both store and update).
     * The Debit / Credit ledgers must be ones this voucher type allows.
     */
    private function voucherData(Request $request, $type, $companyId, ?Voucher $entry = null)
    {
        $voucher = self::TYPES[$type];

        // The Dr / Cr rows first: they give the main Debit / Credit ledger and the amount checked below
        $this->entryRows = $this->entryRows($request, $type, $companyId);

        $request->validate([
            'date'         => 'required|date',
            'reference'    => ['required', Rule::in(self::REFERENCES)],
            'bill_no'      => 'nullable|string|max:100',
            // 9999999999999.99 is the biggest amount the columns can hold
            'quote_amount' => 'nullable|numeric|min:0|max:9999999999999.99',
            'amount'       => 'required|numeric|min:0.01|max:9999999999999.99',
            'narration'    => 'nullable|string|max:1000',
            // Customer section (types with a 'party'): one of the customer's shipping address ids, or
            // "saved" = keep the one already on this voucher. No place of supply = the shipping address's state
            'shipping_address_id' => 'nullable|string|max:20',
            'place_of_supply_id'  => 'nullable|integer|exists:states,id',
            'documents'    => 'nullable|array|max:10',
            // 1 MB, to keep storage small. Photos are made smaller in the browser before upload
            // (components/documents-field), so only a big PDF should hit this.
            'documents.*'  => 'file|mimes:jpg,jpeg,png,webp,pdf|max:1024',
        ], [
            'documents.max'          => 'You can attach up to 10 documents at a time.',
            'documents.*.mimes'      => 'Documents must be images (jpg, png, webp) or PDF.',
            'documents.*.max'        => 'Each document must be 1 MB or smaller.',
            'documents.*.file'       => 'A document could not be uploaded. Each one must be 1 MB or smaller.',
        ]);

        $quoteAmount = $request->filled('quote_amount') ? round($request->quote_amount, 2) : null;
        $amount = round($request->amount, 2);

        return array_merge([
            'date'         => $request->date,
            'dr_ledger_id' => $request->dr_ledger_id,
            'cr_ledger_id' => $request->cr_ledger_id,
            'reference'    => $request->reference,
            'bill_no'      => $request->bill_no,
            'quote_amount' => $quoteAmount,
            'amount'       => $amount,
            // Worked out here again, not taken from the form
            'due_amount'   => max(($quoteAmount ?? 0) - $amount, 0),
            'narration'    => $request->narration,
        ], $this->partyFields($request, $voucher, $entry, $companyId));
    }

    /**
     * The Dr / Cr rows of the form, checked: entries[i][ledger_id], [side] (Dr / Cr), [amount].
     *   - a voucher has at least one Dr and one Cr row, and the Dr total = the Cr total
     *   - Sales / Purchase (types with a 'party'): each side only its own ledgers (and Duties & Taxes on the
     *     'tax' side); the other types: any ledger of the company on either side (Dr / Cr is picked per row)
     *   - a row on each side has to be a ledger of that side's groups (TYPES), e.g. a Payment needs a Bank /
     *     Cash ledger on the Credit side. The first such row is the voucher's main Debit / Credit ledger.
     * The main ledgers and the Dr total go into the request (dr_ledger_id, cr_ledger_id, amount), so the
     * rest of the save works as before. Returns the rows to save (Voucher::saveEntries).
     */
    private function entryRows(Request $request, $type, $companyId)
    {
        $voucher = self::TYPES[$type];

        $request->validate([
            'entries'             => 'required|array|min:2|max:100',
            'entries.*.ledger_id' => 'required|integer',
            'entries.*.side'      => ['required', Rule::in(['Dr', 'Cr'])],
            'entries.*.amount'    => 'required|numeric|min:0.01|max:9999999999999.99',
        ], [
            'entries.required'   => 'Add the Debit / Credit rows.',
            'entries.min'        => 'Add at least one Debit and one Credit row.',
            'entries.max'        => 'A voucher can have up to 100 rows.',
            'entries.*.*'        => 'Every row needs a ledger, Dr / Cr and an amount above 0.',
        ]);

        $sideIds = [
            'Dr' => $this->ledgersUnder($companyId, $voucher['dr'])->pluck('id')->all(),
            'Cr' => $this->ledgersUnder($companyId, $voucher['cr'])->pluck('id')->all(),
        ];

        if (!empty($voucher['party'])) {
            $allowed = $sideIds;
            if (!empty($voucher['tax'])) {
                $side = ucfirst($voucher['tax']);
                $allowed[$side] = array_merge($allowed[$side], $this->taxLedgers($companyId, $voucher)['ledgers']->pluck('id')->all());
            }
        } else {
            $all = Ledger::where('company_id', $companyId)->pluck('id')->all();
            $allowed = ['Dr' => $all, 'Cr' => $all];
        }

        $rows = [];
        $totals = ['Dr' => 0, 'Cr' => 0];
        $main = ['Dr' => null, 'Cr' => null];

        foreach (array_values($request->input('entries')) as $row) {
            $side = $row['side'];
            $ledgerId = (int) $row['ledger_id'];
            $amount = round($row['amount'], 2);

            if (!in_array($ledgerId, $allowed[$side])) {
                throw ValidationException::withMessages(['entries' => 'A ' . ($side == 'Dr' ? 'Debit' : 'Credit') . ' row has a ledger that can\'t be used there.']);
            }

            if ($main[$side] === null && in_array($ledgerId, $sideIds[$side])) {
                $main[$side] = $ledgerId;
            }

            $totals[$side] += $amount;
            $rows[] = ['ledger_id' => $ledgerId, 'side' => $side, 'amount' => $amount];
        }

        $dr = round($totals['Dr'], 2);
        $cr = round($totals['Cr'], 2);

        if (!$dr || !$cr) {
            throw ValidationException::withMessages(['entries' => 'Add at least one Debit and one Credit row.']);
        }

        if ($dr != $cr) {
            throw ValidationException::withMessages(['entries' => 'Debit total (' . number_format($dr, 2) . ') and Credit total (' . number_format($cr, 2) . ') must be the same.']);
        }

        foreach (['Dr' => 'Debit', 'Cr' => 'Credit'] as $side => $name) {
            if ($main[$side] === null) {
                throw ValidationException::withMessages(['entries' => 'Add a ' . $name . ' row with a ledger under ' . implode(' / ', $voucher[strtolower($side)]) . '.']);
            }
        }

        // One ledger can't be on both sides
        $drLedgers = array_column(array_filter($rows, fn ($row) => $row['side'] == 'Dr'), 'ledger_id');
        $crLedgers = array_column(array_filter($rows, fn ($row) => $row['side'] == 'Cr'), 'ledger_id');

        if (array_intersect($drLedgers, $crLedgers)) {
            throw ValidationException::withMessages(['entries' => 'The same ledger can\'t be on both the Debit and the Credit side.']);
        }

        $request->merge(['dr_ledger_id' => $main['Dr'], 'cr_ledger_id' => $main['Cr'], 'amount' => $dr]);

        return $rows;
    }

    /**
     * Customer / supplier details saved with the voucher (only types with a 'party' side: Sales, Purchase):
     * GSTIN, billing address, the shipping (Purchase: dispatch from) address picked on the form and the place of supply.
     * They are read from the customer's ledger here (not taken from the form) and kept as text,
     * so editing the ledger later doesn't change this voucher. When the same customer's ledger
     * has no address any more, editing the voucher keeps the one already saved.
     */
    private function partyFields(Request $request, array $voucher, ?Voucher $entry, $companyId)
    {
        if (empty($voucher['party'])) {
            return [];
        }

        $column = $voucher['party'] . '_ledger_id';

        // Already checked above: a ledger of this company that this side allows
        $ledger = Ledger::with('addresses.state', 'addresses.district')->find($request->$column);

        $samePartyAsSaved = $entry && $entry->$column == $ledger->id;

        $billing = $ledger->addresses->firstWhere('type', 'Billing');
        $shippingRows = $ledger->addresses->where('type', 'Shipping');

        if ($request->shipping_address_id == 'saved' && $samePartyAsSaved) {
            $shippingText = $entry->shipping_address;
            $shippingStateId = $entry->place_of_supply_id;
        } else {
            // The one picked, else the first shipping address, else the billing address
            $shipping = $shippingRows->firstWhere('id', (int) $request->shipping_address_id) ?? $shippingRows->first() ?? $billing;
            $shippingText = $shipping?->fullText() ?? ($samePartyAsSaved ? $entry->shipping_address : null);
            $shippingStateId = $shipping?->state_id ?? ($samePartyAsSaved ? $entry->place_of_supply_id : null);
        }

        return [
            'party_gst_no'       => $ledger->gst_no,
            'billing_address'    => $billing?->fullText() ?? ($samePartyAsSaved ? $entry->billing_address : null),
            'shipping_address'   => $shippingText,
            // Picked on the form, else the state the goods are sent to:
            // Sales = the customer's shipping address, Purchase (party on Credit side) = this company
            'place_of_supply_id' => $request->place_of_supply_id
                ?: ($voucher['party'] == 'cr' ? self::companyStateId($companyId) : $shippingStateId),
        ];
    }

    /**
     * What the form's customer section needs (only types with a 'party' side, e.g. Sales):
     *   partyDetails   -> per customer ledger id: GSTIN, billing address, shipping addresses
     *   states         -> Place of Supply dropdown
     *   companyStateId -> this company's state, to tell CGST + SGST (same state) from IGST
     */
    private function partyView($companyId, array $voucher, $drLedgers, $crLedgers)
    {
        if (empty($voucher['party'])) {
            return [];
        }

        return self::partyData($companyId, $voucher['party'] == 'dr' ? $drLedgers : $crLedgers);
    }

    // partyView for these customer ledgers (also used by the Quotation form)
    public static function partyData($companyId, $ledgers)
    {
        $addresses = LedgerAddress::where('company_id', $companyId)
            ->whereIn('ledger_id', $ledgers->pluck('id'))
            ->with('state', 'district')
            ->orderBy('id')
            ->get()
            ->groupBy('ledger_id');

        $partyDetails = $ledgers->mapWithKeys(function ($ledger) use ($addresses) {
            $rows = $addresses[$ledger->id] ?? collect();
            $billing = $rows->firstWhere('type', 'Billing');

            return [$ledger->id => [
                'gst_no'   => $ledger->gst_no,
                'billing'  => $billing?->summary(),
                'shipping' => $rows->where('type', 'Shipping')->map->summary()->values(),
            ]];
        });

        $states = State::list();
        $companyStateId = self::companyStateId($companyId, $states);

        return compact('partyDetails', 'states', 'companyStateId');
    }

    // This company's state id (null when it isn't given). The state is typed on the company form,
    // so it is matched to the states list by name
    public static function companyStateId($companyId, $states = null)
    {
        $companyState = trim((string) Address::where('company_id', $companyId)->where('type', 'Billing address')->value('state'));

        return ($states ?? State::list())->first(fn ($state) => strcasecmp($state->name, $companyState) == 0)?->id;
    }

    // Store the uploaded document proofs of a voucher: storage/app/private/vouchers/{company}/{voucher}/
    private function saveDocuments(Request $request, Voucher $entry)
    {
        foreach ($request->file('documents', []) as $file) {
            $entry->documents()->create([
                'path'          => $file->store("vouchers/{$entry->company_id}/{$entry->id}", 'local'),
                'original_name' => $file->getClientOriginalName(),
                'size'          => $file->getSize(),
            ]);
        }
    }

    /**
     * Ledgers of the company that sit under the given default groups
     * (e.g. ['Bank Accounts', 'Cash-in-Hand']) or under any sub-group below them.
     * An empty list means all ledgers. Each ledger also gets ->balance, e.g. "1,500.00 Dr".
     */
    private function ledgersUnder($companyId, $groupNames)
    {
        $query = Ledger::where('company_id', $companyId)->orderBy('name');

        if ($groupNames) {
            $query->whereIn('group_id', Group::idsUnder($companyId, $groupNames));
        }

        $ledgers = $query->get();

        // Current balance = opening balance + everything debited - everything credited (every Dr / Cr row of every voucher)
        $totals = Voucher::ledgerTotals($companyId);

        foreach ($ledgers as $ledger) {
            // Dr balance is counted as plus, Cr balance as minus
            $balance = ($ledger->opening_type == 'Dr' ? 1 : -1) * $ledger->opening_balance
                + ($totals['dr'][$ledger->id] ?? 0)
                - ($totals['cr'][$ledger->id] ?? 0);

            $ledger->balance = number_format(abs($balance), 2) . ' ' . ($balance >= 0 ? 'Dr' : 'Cr');
        }

        return $ledgers;
    }

    // The Duties & Taxes ledgers (GST etc.) for the form's 'tax' side, as ['side' => 'cr', 'ledgers' => ...]. Empty for other types
    private function taxLedgers($companyId, array $voucher)
    {
        if (empty($voucher['tax'])) {
            return ['side' => null, 'ledgers' => collect()];
        }

        return ['side' => $voucher['tax'], 'ledgers' => $this->ledgersUnder($companyId, ['Duties & Taxes'])];
    }

    // Every ledger, with its balance, for the Dr / Cr rows of the account voucher form (voucher/entry-rows),
    // where any ledger can go on either side. Sales / Purchase keep their own lists (entry-voucher): none here
    public function allLedgers($companyId, array $voucher)
    {
        return empty($voucher['party']) ? $this->ledgersUnder($companyId, []) : collect();
    }

    // A voucher number: prefix / year / serial with 5 digits, e.g. Sl/26-27/00001
    public static function voucherNumber($type, $financialYear, $serial)
    {
        return self::TYPES[$type]['prefix'] . '/' . $financialYear . '/' . str_pad($serial, 5, '0', STR_PAD_LEFT);
    }

    /**
     * The number the next voucher of this type will get, in the financial year picked in the header.
     * Only shown on the Add page: the real number is given on save, so if someone else
     * saves one first, this voucher gets the number after it.
     */
    private function nextNumber($companyId, $type)
    {
        $financialYear = FinancialYear::code();

        $serial = Voucher::where('company_id', $companyId)
            ->where('type', $type)
            ->where('financial_year', $financialYear)
            ->max('serial') + 1;

        return self::voucherNumber($type, $financialYear, $serial);
    }
}
