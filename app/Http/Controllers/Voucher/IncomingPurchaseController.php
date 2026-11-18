<?php

namespace App\Http\Controllers\Voucher;

use App\Http\Controllers\Controller;
use App\Models\Group;
use App\Models\InterCompanyEntry;
use App\Models\Ledger;
use App\Models\User;
use App\Models\Voucher;
use App\Support\FinancialYear;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Incoming Vouchers: sales that other companies on this software made to the current company.
 * OK saves the sale here as a voucher (Purchase by default, or Journal / Payment when the buyer
 * picks that on the View page), so nobody types it twice. Reject turns it down.
 */
class IncomingPurchaseController extends Controller
{
    // Voucher types a sale can be saved as here (keys of VoucherController::TYPES)
    public const SAVE_AS = ['purchase', 'journal', 'payment'];

    // Debit / Credit dropdown options that make the ledger on OK:
    // the seller under Sundry Creditors, or "Purchase" under Purchase Accounts
    public const NEW_SUPPLIER = 'new-supplier';
    public const NEW_PURCHASE = 'new-purchase';

    // Recently rejected entries shown below the pending ones
    private const HISTORY = 20;

    // The list: pending sales (each with View / OK / Reject) and the recently rejected ones.
    // An accepted sale leaves this page: it is in the register of the voucher it was saved as.
    public function index()
    {
        $user = User::find(session('user_id'));

        if (!$user) {
            return redirect()->route('login');
        }

        $companyId = session('company_id');

        $pending = InterCompanyEntry::where('to_company_id', $companyId)
            ->where('status', 'Pending')
            ->with('sale.documents', 'fromCompany', 'purchase')
            ->latest('updated_at')
            ->get();

        $withdrawn = self::withdrawnQuery($companyId)
            ->with('sale', 'fromCompany', 'purchase')
            ->latest('updated_at')
            ->get();

        $rejected = InterCompanyEntry::where('to_company_id', $companyId)
            ->where('status', 'Rejected')
            ->with('sale', 'fromCompany', 'handler')
            ->latest('handled_at')
            ->limit(self::HISTORY)
            ->get();

        // How each pending sale is saved on OK (voucher type and Debit / Credit), so OK is the only click.
        // To save it differently (another voucher type, other accounts or details), use Edit.
        $choices = $this->choices($companyId);

        foreach ($pending as $entry) {
            $entry->defaults = $this->defaults($entry, $choices);
            $entry->save_as = $this->saveAs($entry, $choices);
        }

        return view('voucher.incoming-purchases', compact('user', 'pending', 'withdrawn', 'rejected'));
    }

    // View page: every detail of one incoming sale and its documents, and how to save it while it is pending
    public function show($id)
    {
        $user = User::find(session('user_id'));

        if (!$user) {
            return redirect()->route('login');
        }

        $companyId = session('company_id');

        $entry = InterCompanyEntry::where('to_company_id', $companyId)
            ->with('sale.documents', 'fromCompany', 'purchase', 'handler')
            ->findOrFail($id);

        $choices = null;

        if ($entry->status == 'Pending') {
            $choices = $this->choices($companyId);
            $entry->defaults = $this->defaults($entry, $choices);

            // How OK saves it, as text on the View page
            $entry->save_as = $this->saveAs($entry, $choices);

            // A voucher saved earlier keeps its type (its number has the type in it)
            $type = $entry->purchase ? $entry->purchase->type : $entry->defaults['type'];

            // Edit (?form=payment&dr=..&cr=..): that type's whole form, filled from the sale.
            // Without ?form it is the View page: the sale, read only (and printable).
            $form = request('form');

            if (in_array($form, self::SAVE_AS, true) && (!$entry->purchase || $form == $type)) {
                return $this->voucherForm($user, $entry, $choices, $form, request()->only('dr', 'cr'));
            }
        }

        return view('voucher.show-incoming-purchase', compact('user', 'entry', 'choices'));
    }

    /**
     * A pending sale shown as the form of a voucher type in SAVE_AS (Purchase: voucher/entry-voucher,
     * Journal / Payment: voucher/voucher), filled with the sale and the accounts OK would use
     * ($picked: the Debit / Credit picked on the View page, if any). Submit = OK, with whatever was changed.
     */
    private function voucherForm(User $user, InterCompanyEntry $entry, $choices, $type, array $picked = [])
    {
        $sale = $entry->sale;
        $seller = $entry->fromCompany;
        $booked = $entry->purchase;
        $voucher = VoucherController::TYPES[$type];
        $pick = array_merge($entry->defaults['by_type'][$type], array_filter($picked, fn ($id) => $id !== null && $id !== ''));

        // The form's ledger lists, with the "new ledger" options OK can make. balance: shown under the dropdown
        $list = function ($side) use ($choices, $type, $seller) {
            $ledgers = $choices[$type][$side]['ledgers']->map(fn ($ledger) => (object) ['id' => $ledger->id, 'name' => $ledger->name, 'balance' => null]);

            if ($choices[$type][$side]['purchase']) {
                $ledgers->push((object) ['id' => self::NEW_PURCHASE, 'name' => '+ New ledger: Purchase', 'balance' => null]);
            }

            if ($choices[$type][$side]['supplier']) {
                $ledgers->push((object) ['id' => self::NEW_SUPPLIER, 'name' => '+ New ledger: ' . $seller->company_name, 'balance' => null]);
            }

            return $ledgers;
        };

        $drLedgers = $list('dr');
        $crLedgers = $list('cr');

        // The number it gets on OK: the saved purchase's, else the next one in the sale's financial year
        $financialYear = Voucher::financialYear($sale->date);
        $nextNo = $booked ? $booked->voucher_no : VoucherController::voucherNumber($type, $financialYear,
            Voucher::where('company_id', $entry->to_company_id)->where('type', $type)->where('financial_year', $financialYear)->max('serial') + 1);

        $prefill = [
            'dr'           => $pick['dr'],
            'cr'           => $pick['cr'],
            'amount'       => (float) $sale->amount,
            'date'         => $sale->date,
            'reference'    => $sale->reference,
            'bill_no'      => $sale->voucher_no,
            'quote_amount' => $sale->quote_amount,
            'narration'    => $sale->narration,
        ];

        // Not a saved voucher on this form: the page is the Add form, sent to OK
        $entryVoucher = null;

        // Same form as the voucher type's own Add / Edit page (VoucherController::formView)
        return view(empty($voucher['party']) ? 'voucher.voucher' : 'voucher.entry-voucher', [
            'user'      => $user,
            'type'      => $type,
            'voucher'   => $voucher,
            'entry'     => $entryVoucher,
            'drLedgers' => $drLedgers,
            'crLedgers' => $crLedgers,
            'nextNo'    => $nextNo,
            'prefill'   => $prefill,
            'incoming'  => $entry,
            // Payment / Journal form: any ledger can go in a Dr / Cr row (voucher/entry-rows)
            'allLedgers' => Ledger::where('company_id', $entry->to_company_id)->orderBy('name')->get()
                ->map(fn ($ledger) => (object) ['id' => $ledger->id, 'name' => $ledger->name, 'balance' => null]),
        ]);
    }

    // Open one document of the seller's sale. Only the company the sale was sent to can open it.
    public function document($id, $documentId)
    {
        if (!User::find(session('user_id'))) {
            return redirect()->route('login');
        }

        $entry = InterCompanyEntry::where('to_company_id', session('company_id'))->findOrFail($id);

        // A deleted sale's documents went with it
        abort_unless($entry->sale, 404);

        $document = $entry->sale->documents()->findOrFail($documentId);

        return Storage::disk('local')->response($document->path, $document->original_name);
    }

    // OK: save the sale as a voucher here (or update the one saved earlier, when the sale was edited)
    public function accept(Request $request, $id)
    {
        if (!User::find(session('user_id'))) {
            return redirect()->route('login');
        }

        $companyId = session('company_id');
        $entry = $this->findEntry($id)->load('sale.documents', 'fromCompany', 'purchase');

        if ($entry->status != 'Pending') {
            return $this->alreadyHandled($entry);
        }

        $sale = $entry->sale;
        $seller = $entry->fromCompany;
        $booked = $entry->purchase;

        // A voucher saved earlier keeps its type (its number has the type in it)
        $type = $booked ? $booked->type : $request->voucher_type;

        if (!$booked) {
            $request->validate(['voucher_type' => ['required', Rule::in(self::SAVE_AS)]], [
                'voucher_type.*' => 'Please select the Voucher Type.',
            ]);
        }

        $choice = $this->choices($companyId)[$type];

        $request->validate([
            'dr_ledger_id' => ['required', Rule::in($this->allowed($choice['dr']))],
            'cr_ledger_id' => ['required', Rule::in($this->allowed($choice['cr'])), 'different:dr_ledger_id'],
        ], [
            'dr_ledger_id.required'  => 'Please select the Debit Account.',
            'dr_ledger_id.in'        => 'This ledger can\'t be used as the Debit Account of a ' . $choice['label'] . '.',
            'cr_ledger_id.required'  => 'Please select the Credit Account.',
            'cr_ledger_id.in'        => 'This ledger can\'t be used as the Credit Account of a ' . $choice['label'] . '.',
            'cr_ledger_id.different' => 'Debit and Credit Account can\'t be the same ledger.',
        ]);

        // Sent from the Purchase form (View): the details as changed there, else the sale's own
        $fromForm = $request->boolean('from_form');

        if ($fromForm) {
            $request->validate([
                'date'         => 'required|date',
                'reference'    => ['required', Rule::in(VoucherController::REFERENCES)],
                'bill_no'      => 'nullable|string|max:100',
                'quote_amount' => 'nullable|numeric|min:0|max:9999999999999.99',
                'amount'       => 'required|numeric|min:0.01|max:9999999999999.99',
                'narration'    => 'nullable|string|max:1000',
                'documents'    => 'nullable|array|max:10',
                // 1 MB, same as every other form (components/documents-field)
                'documents.*'  => 'file|mimes:jpg,jpeg,png,webp,pdf|max:1024',
            ], [
                'documents.max'     => 'You can attach up to 10 documents at a time.',
                'documents.*.mimes' => 'Documents must be images (jpg, png, webp) or PDF.',
                'documents.*.max'   => 'Each document must be 1 MB or smaller.',
                'documents.*.file'  => 'A document could not be uploaded. Each one must be 1 MB or smaller.',
            ]);

            // A purchase saved earlier keeps its number, which has its financial year in it
            if ($booked && Voucher::financialYear(\Illuminate\Support\Carbon::parse($request->date)) != $booked->financial_year) {
                throw ValidationException::withMessages([
                    'date' => 'The date must stay in financial year ' . $booked->financial_year . ' (' . $booked->voucher_no . ').',
                ]);
            }
        }

        // The Dr / Cr rows from the form (e.g. a GST row next to the purchase), checked here; saved below
        $formRows = $fromForm && $request->filled('entries') ? $this->formRows($request, $companyId, $choice) : null;

        if ($booked && $booked->isVerified()) {
            return back()->with('error', $booked->voucher_no . ' is verified. Unverify it first, then OK the changed sale again.');
        }

        $voucher = DB::transaction(function () use ($request, $companyId, $entry, $sale, $seller, $booked, $type, $fromForm, $formRows) {
            // A second OK of the same sale (double click, or another user at the same moment) waits
            // here until the first one is saved, then finds it already handled and saves nothing
            if (!$this->stillPending($entry)) {
                return null;
            }

            // The sale as it is now (the seller may have edited it since the page was opened)
            $sale->refresh();

            // Same bill as the sale. The seller's voucher number is the bill number here.
            $data = [
                'date'         => $sale->date,
                'dr_ledger_id' => $this->ledgerId($request->dr_ledger_id, $companyId, $seller),
                'cr_ledger_id' => $this->ledgerId($request->cr_ledger_id, $companyId, $seller),
                'reference'    => $sale->reference,
                'bill_no'      => $sale->voucher_no,
                'quote_amount' => $sale->quote_amount,
                'amount'       => $sale->amount,
                'due_amount'   => $sale->due_amount,
                'narration'    => $sale->narration,
            ];

            if ($fromForm) {
                $quoteAmount = $request->filled('quote_amount') ? round($request->quote_amount, 2) : null;
                $amount = round($request->amount, 2);

                $data = array_merge($data, [
                    'date'         => \Illuminate\Support\Carbon::parse($request->date),
                    'reference'    => $request->reference,
                    'bill_no'      => $request->bill_no,
                    'quote_amount' => $quoteAmount,
                    'amount'       => $amount,
                    'due_amount'   => max(($quoteAmount ?? 0) - $amount, 0),
                    'narration'    => $request->narration,
                ]);
            }

            if ($booked) {
                $booked->update(array_merge($data, ['updated_by' => session('user_id')]));
                $voucher = $booked;
            } else {
                // Goes into the financial year of its date (the sale's), whatever year is picked in the header
                $financialYear = Voucher::financialYear($data['date']);
                $serial = Voucher::nextSerial($companyId, $type, $financialYear);

                $voucher = Voucher::create(array_merge($data, [
                    'company_id'     => $companyId,
                    'type'           => $type,
                    'financial_year' => $financialYear,
                    'serial'         => $serial,
                    'voucher_no'     => VoucherController::voucherNumber($type, $financialYear, $serial),
                    'created_by'     => session('user_id'),
                ]));

                $this->copyDocuments($sale, $voucher);
            }

            // Its Dr / Cr rows: the form's (a "+ New ledger" there is the one just made above), else one Dr
            // row and one Cr row of the amount
            $made = [$request->dr_ledger_id => $data['dr_ledger_id'], $request->cr_ledger_id => $data['cr_ledger_id']];
            $voucher->saveEntries($formRows === null ? null : array_map(function ($row) use (&$made, $companyId, $seller) {
                $made[$row['ledger_id']] ??= $this->ledgerId($row['ledger_id'], $companyId, $seller);
                return ['ledger_id' => $made[$row['ledger_id']], 'side' => $row['side'], 'amount' => $row['amount']];
            }, $formRows));

            // Files added on the Purchase form
            foreach ($request->file('documents', []) as $file) {
                $voucher->documents()->create([
                    'path'          => $file->store("vouchers/{$voucher->company_id}/{$voucher->id}", 'local'),
                    'original_name' => $file->getClientOriginalName(),
                    'size'          => $file->getSize(),
                ]);
            }

            $entry->update([
                'status'              => 'Accepted',
                'reject_reason'       => null,
                'purchase_voucher_id' => $voucher->id,
                'handled_by'          => session('user_id'),
                'handled_at'          => now(),
            ]);

            return $voucher;
        });

        if (!$voucher) {
            return $this->alreadyHandled($entry);
        }

        $message = VoucherController::TYPES[$type]['label'] . ' ' . $voucher->voucher_no . ' saved from ' . $seller->company_name . '\'s sale ' . $sale->voucher_no . '.';

        // The voucher is in the sale's financial year. The registers only list the year picked in the
        // header, so when that is another year, say where it went and open the voucher itself.
        $otherYear = $voucher->financial_year != FinancialYear::code();

        if ($otherYear) {
            $message .= ' It is in financial year ' . $voucher->financial_year . ': to see it in the '
                . VoucherController::TYPES[$type]['label'] . ' Register, change the year in the header.';
        }

        // Back to the list while more sales are waiting, else to the voucher's register (or the voucher, for another year)
        if (InterCompanyEntry::where('to_company_id', $companyId)->where('status', 'Pending')->exists()) {
            return redirect()->route('incoming-purchases')->with('success', $message);
        }

        if ($otherYear) {
            return redirect()->route($type . '.show', $voucher->id)->with('success', $message);
        }

        return redirect()->route($type . '-register')->with('success', $message);
    }

    // Reject: the sale is not saved here. The seller can see it was rejected and why; editing the sale sends it again.
    public function reject(Request $request, $id)
    {
        if (!User::find(session('user_id'))) {
            return redirect()->route('login');
        }

        $entry = $this->findEntry($id)->load('sale');

        if ($entry->status != 'Pending') {
            return $this->alreadyHandled($entry);
        }

        $request->validate([
            'reject_reason' => ['required', Rule::in(InterCompanyEntry::REJECT_REASONS)],
            'reject_note'   => ['required_if:reject_reason,Other', 'nullable', 'string', 'max:255'],
        ], [
            'reject_reason.*'         => 'Please select why you are rejecting this sale.',
            'reject_note.required_if' => 'Please write why you are rejecting this sale.',
            'reject_note.max'         => 'The reason can be at most 255 characters.',
        ]);

        // Other: what they typed is the reason
        $reason = $request->reject_reason == 'Other' ? trim($request->reject_note) : $request->reject_reason;

        // Same lock as OK: an OK and a Reject at the same moment can't both happen
        $rejected = DB::transaction(function () use ($entry, $reason) {
            if (!$this->stillPending($entry)) {
                return false;
            }

            $entry->update([
                'status'        => 'Rejected',
                'reject_reason' => $reason,
                'handled_by'    => session('user_id'),
                'handled_at'    => now(),
            ]);

            return true;
        });

        if (!$rejected) {
            return $this->alreadyHandled($entry);
        }

        return redirect()->route('incoming-purchases')
            ->with('success', 'Sale ' . $entry->sale_no . ' rejected.');
    }

    // Dismiss a sale the seller moved to another customer: this company has seen it and
    // decided about its voucher (kept or deleted), so it leaves the list
    public function dismiss($id)
    {
        if (!User::find(session('user_id'))) {
            return redirect()->route('login');
        }

        $entry = self::withdrawnQuery(session('company_id'))->with('sale')->findOrFail($id);

        $entry->update(['handled_by' => session('user_id'), 'handled_at' => now()]);

        return redirect()->route('incoming-purchases')
            ->with('success', 'Withdrawn sale ' . $entry->sale_no . ' dismissed.');
    }

    /**
     * Sales the seller moved to another customer after this company had saved them, not dismissed yet,
     * and whose voucher is still here (once the voucher is deleted there is nothing left to decide).
     * Also counted in the sidebar.
     */
    public static function withdrawnQuery($companyId)
    {
        return InterCompanyEntry::where('to_company_id', $companyId)
            ->where('status', 'Withdrawn')
            ->whereNull('handled_by')
            ->whereNotNull('purchase_voucher_id');
    }

    // An entry sent to the current company (404 for anything else)
    private function findEntry($id)
    {
        return InterCompanyEntry::where('to_company_id', session('company_id'))->findOrFail($id);
    }

    /**
     * Inside a DB transaction: lock the entry's row and check nobody handled it since this page
     * was opened (still Pending, still pointing at the same voucher). Anyone else handling it waits for the lock.
     */
    private function stillPending(InterCompanyEntry $entry)
    {
        $now = InterCompanyEntry::lockForUpdate()->find($entry->id);

        return $now && $now->status == 'Pending' && $now->purchase_voucher_id == $entry->purchase_voucher_id;
    }

    // OK / Reject on a sale someone already handled (e.g. a double click): say what happened to it, change nothing
    private function alreadyHandled(InterCompanyEntry $entry)
    {
        $now = InterCompanyEntry::with('purchase')->find($entry->id);

        // The seller deleted the sale meanwhile (an entry nobody had saved a voucher for goes with it)
        if (!$now) {
            return redirect()->route('incoming-purchases')
                ->with('error', 'Sale ' . $entry->sale_no . ' was deleted by the seller. Nothing was saved.');
        }

        $entry = $now;

        $message = 'Sale ' . $entry->sale_no . ' was already '
            . ($entry->status == 'Accepted' && $entry->purchase ? 'saved as ' . $entry->purchase->voucher_no : strtolower($entry->status))
            . '. Nothing was changed.';

        return redirect()->route('incoming-purchases')->with('success', $message);
    }

    /**
     * For each voucher type in SAVE_AS: its label and, for the Debit and the Credit side,
     * the ledgers it allows (same groups as VoucherController::TYPES) and whether
     * a new supplier / purchase ledger can go on that side.
     */
    private function choices($companyId)
    {
        $groups = Group::where('company_id', $companyId)->get(['id', 'parent_id', 'name', 'is_primary']);
        $ledgers = Ledger::where('company_id', $companyId)->orderBy('name')->get();
        $supplierGroups = Group::idsUnder($companyId, ['Sundry Creditors']);
        $purchaseGroups = Group::idsUnder($companyId, ['Purchase Accounts']);

        $choices = [];

        foreach (self::SAVE_AS as $type) {
            $voucher = VoucherController::TYPES[$type];
            $choices[$type] = ['label' => $voucher['label']];

            foreach (['dr', 'cr'] as $side) {
                // No groups = every ledger
                $groupIds = $voucher[$side] ? Group::idsUnder($companyId, $voucher[$side]) : $groups->pluck('id')->all();

                $choices[$type][$side] = [
                    'ledgers'  => $ledgers->whereIn('group_id', $groupIds)->values(),
                    'supplier' => (bool) array_intersect($supplierGroups, $groupIds),
                    'purchase' => (bool) array_intersect($purchaseGroups, $groupIds),
                    'purchase_ids' => $ledgers->whereIn('group_id', array_intersect($purchaseGroups, $groupIds))->pluck('id')->all(),
                ];
            }
        }

        return $choices;
    }

    // Values a Debit / Credit dropdown may send: its ledgers, and the "new ledger" options it offers
    /**
     * The Dr / Cr rows sent by the voucher form (entries[i][ledger_id|side|amount]), checked:
     * each ledger a ledger of this company or a "+ New ledger" option of that side, the Dr total =
     * the Cr total = the Amount, and the main Debit / Credit ledgers among them.
     */
    private function formRows(Request $request, $companyId, array $choice)
    {
        $request->validate([
            'entries'             => 'array|min:2|max:100',
            'entries.*.ledger_id' => 'required|string|max:20',
            'entries.*.side'      => ['required', Rule::in(['Dr', 'Cr'])],
            'entries.*.amount'    => 'required|numeric|min:0.01|max:9999999999999.99',
        ], [
            'entries.*' => 'Add at least one Debit and one Credit row.',
            'entries.*.*' => 'Every row needs a ledger, Dr / Cr and an amount above 0.',
        ]);

        $ledgers = Ledger::where('company_id', $companyId)->pluck('id')->map(fn ($id) => (string) $id)->all();
        $allowed = [
            'Dr' => array_merge($ledgers, array_map('strval', $this->allowed($choice['dr']))),
            'Cr' => array_merge($ledgers, array_map('strval', $this->allowed($choice['cr']))),
        ];

        $rows = [];
        $totals = ['Dr' => 0, 'Cr' => 0];

        foreach (array_values($request->input('entries')) as $row) {
            if (!in_array((string) $row['ledger_id'], $allowed[$row['side']], true)) {
                throw ValidationException::withMessages(['entries' => 'A row has a ledger that can\'t be used here.']);
            }
            $amount = round($row['amount'], 2);
            $totals[$row['side']] += $amount;
            $rows[] = ['ledger_id' => (string) $row['ledger_id'], 'side' => $row['side'], 'amount' => $amount];
        }

        $dr = round($totals['Dr'], 2);

        if ($dr != round($totals['Cr'], 2) || $dr != round($request->amount, 2)) {
            throw ValidationException::withMessages(['entries' => 'The Debit total, the Credit total and the Amount must be the same.']);
        }

        $sides = collect($rows)->groupBy('side')->map(fn ($side) => $side->pluck('ledger_id')->all());

        if (!in_array((string) $request->dr_ledger_id, $sides['Dr'] ?? [], true) || !in_array((string) $request->cr_ledger_id, $sides['Cr'] ?? [], true)) {
            throw ValidationException::withMessages(['entries' => 'The Debit and Credit Account must be among the rows.']);
        }

        return $rows;
    }

    private function allowed($side)
    {
        $values = $side['ledgers']->pluck('id')->all();

        if ($side['supplier']) {
            $values[] = self::NEW_SUPPLIER;
        }

        if ($side['purchase']) {
            $values[] = self::NEW_PURCHASE;
        }

        return $values;
    }

    /**
     * What the dropdowns start on: ['type' => ..., 'by_type' => [type => ['dr' => ..., 'cr' => ...]]].
     * The type is the one the last sale from this seller was saved as (Purchase the first time).
     * The seller goes on the side that takes Sundry Creditors (Credit for Purchase / Journal,
     * Debit for Payment), and the other side gets a Purchase ledger where it can.
     */
    private function defaults(InterCompanyEntry $entry, $choices)
    {
        // Saved earlier and edited by the seller: same type and accounts as then
        $last = $entry->purchase ?? InterCompanyEntry::where('to_company_id', $entry->to_company_id)
            ->where('from_company_id', $entry->from_company_id)
            ->whereNotNull('purchase_voucher_id')
            ->latest('handled_at')
            ->first()?->purchase;

        $byType = [];

        foreach ($choices as $type => $choice) {
            if ($last && $last->type == $type
                && $choice['dr']['ledgers']->contains('id', $last->dr_ledger_id)
                && $choice['cr']['ledgers']->contains('id', $last->cr_ledger_id)) {
                $byType[$type] = ['dr' => $last->dr_ledger_id, 'cr' => $last->cr_ledger_id];
                continue;
            }

            $supplierSide = $choice['cr']['supplier'] ? 'cr' : ($choice['dr']['supplier'] ? 'dr' : null);
            $otherSide = $supplierSide == 'dr' ? 'cr' : 'dr';
            $pick = ['dr' => '', 'cr' => ''];

            if ($supplierSide) {
                $pick[$supplierSide] = $this->supplierIn($entry, $choice[$supplierSide]['ledgers']) ?? self::NEW_SUPPLIER;
            }

            $other = $choice[$otherSide];

            if ($other['purchase']) {
                $pick[$otherSide] = $other['purchase_ids'][0] ?? self::NEW_PURCHASE;
            } else {
                // e.g. Payment: the first Bank / Cash ledger
                $pick[$otherSide] = $other['ledgers']->first()->id ?? '';
            }

            $byType[$type] = $pick;
        }

        return [
            'type'    => $last && isset($choices[$last->type]) ? $last->type : 'purchase',
            'by_type' => $byType,
        ];
    }

    // "Purchase: Dr Purchase / Cr We4U" for the list page, from the defaults
    private function saveAs(InterCompanyEntry $entry, $choices)
    {
        $type = $entry->defaults['type'];
        $pick = $entry->defaults['by_type'][$type];

        $name = function ($side) use ($choices, $type, $pick, $entry) {
            return match ($pick[$side]) {
                self::NEW_SUPPLIER => $entry->fromCompany->company_name . ' (new)',
                self::NEW_PURCHASE => 'Purchase (new)',
                ''                 => '-',
                default            => $choices[$type][$side]['ledgers']->firstWhere('id', $pick[$side])->name,
            };
        };

        return $choices[$type]['label'] . ': Dr ' . $name('dr') . ' / Cr ' . $name('cr');
    }

    // The ledger among these with the seller's GST No. (or PAN No., or name), null if none
    private function supplierIn(InterCompanyEntry $entry, $ledgers)
    {
        $seller = $entry->fromCompany;
        $gst = InterCompanyEntry::clean($seller->gst);
        $pan = InterCompanyEntry::clean($seller->pan);

        return $ledgers->first(function ($ledger) use ($gst, $pan, $seller) {
            return ($gst && InterCompanyEntry::clean($ledger->gst_no) == $gst)
                || ($pan && InterCompanyEntry::clean($ledger->pan_no) == $pan)
                || strcasecmp(trim($ledger->name), trim($seller->company_name)) == 0;
        })?->id;
    }

    // The ledger id a dropdown value stands for, making the ledger for a "new" option
    private function ledgerId($value, $companyId, $seller)
    {
        if ($value == self::NEW_SUPPLIER) {
            return $this->newLedger($companyId, 'Sundry Creditors', $seller->company_name, [
                'contact'      => $seller->company_phone_no,
                'gst_no'       => substr(InterCompanyEntry::clean($seller->gst), 0, 15) ?: null,
                'pan_no'       => substr(InterCompanyEntry::clean($seller->pan), 0, 10) ?: null,
                'opening_type' => 'Cr',
            ]);
        }

        if ($value == self::NEW_PURCHASE) {
            return $this->newLedger($companyId, 'Purchase Accounts', 'Purchase');
        }

        return $value;
    }

    // Make a ledger under a default group and return its id
    private function newLedger($companyId, $groupName, $name, $details = [])
    {
        // Ledger names are unique in a company
        if (Ledger::where('company_id', $companyId)->where('name', $name)->exists()) {
            throw ValidationException::withMessages([
                'ledger' => 'A ledger named "' . $name . '" already exists under another group. Pick it in the dropdown, or move it under ' . $groupName . '.',
            ]);
        }

        return Ledger::create(array_merge([
            'company_id' => $companyId,
            'group_id'   => Group::where('company_id', $companyId)->where('is_primary', true)->where('name', $groupName)->value('id'),
            'name'       => $name,
        ], $details))->id;
    }

    // The sale's document proofs go with the voucher too (copied, so each company keeps its own files)
    private function copyDocuments(Voucher $sale, Voucher $voucher)
    {
        foreach ($sale->documents as $document) {
            $path = "vouchers/{$voucher->company_id}/{$voucher->id}/" . basename($document->path);

            if (Storage::disk('local')->copy($document->path, $path)) {
                $voucher->documents()->create([
                    'path'          => $path,
                    'original_name' => $document->original_name,
                    'size'          => $document->size,
                ]);
            }
        }
    }
}
