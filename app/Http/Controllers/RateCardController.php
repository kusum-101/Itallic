<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Voucher\SalesOrderController;
use App\Models\Group;
use App\Models\Item;
use App\Models\Ledger;
use App\Models\Quotation;
use App\Models\RateRequest;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * RFQ (rate-cards.index, .create, .store, .show, .update, .destroy):
 * a quotation's lines are sent to vendors for their rates, or (without a quotation, e.g. raw material for
 * the company itself) items typed in under a title.
 *   - vendors of the company (Sundry Creditors ledgers) are ticked, and vendors not in the system yet
 *     are added by name
 *   - the sender decides how long the vendors have: days / hours / minutes from now (deadline_at)
 *   - each vendor gets its own link (VendorRateController, no login), copied from the comparison page and
 *     sent on WhatsApp etc.; it fills a rate per line, leaving blank what it does not have, and can change
 *     them until the deadline
 *   - per line the rates from lowest to highest are L1, L2, L3 ..., and the Offer Price is the lowest one,
 *     so each line can come from a different vendor (RateRequest::levels)
 */
class RateCardController extends Controller
{
    private const PER_PAGE = 50;

    // List: every rate request of the company, newest first, with filters
    public function index(Request $request)
    {
        $user = User::find(session('user_id'));

        if (!$user || !session('company_id')) {
            return redirect()->route('login');
        }

        // Quotations not sent for rates yet (not rejected / cancelled / declined for RFQ), so it shows whose are left,
        // and at the bottom the ones declined for RFQ (with Undo).
        // Filter "Not sent yet" / "Declined" shows only that table; "Open" / "Closed" only the rate requests.
        $quotationsOnly = in_array($request->status, ['not_sent', 'declined']);

        $pendingQuotations = fn () => Quotation::where('company_id', session('company_id'))
            ->whereDoesntHave('rateRequests')
            ->whereNotIn('status', SalesOrderController::CLOSED_QUOTATION)
            ->with('client')
            ->withCount('lines')
            ->when($request->search, fn ($query, $search) => $query->where(fn ($query) => $query
                ->where('quotation_no', 'like', "%{$search}%")
                ->orWhereHas('client', fn ($query) => $query->where('name', 'like', "%{$search}%"))))
            ->latest('id');

        $notSent = in_array($request->status, ['', 'not_sent'])
            ? $pendingQuotations()->whereNull('rfq_declined_at')->get()
            : collect();

        $declinedQuotations = in_array($request->status, ['', 'declined'])
            ? $pendingQuotations()->whereNotNull('rfq_declined_at')->get()
            : collect();

        $rateRequests = RateRequest::where('company_id', session('company_id'))
            ->when($quotationsOnly, fn ($query) => $query->whereRaw('0 = 1'))
            ->with('quotation.client', 'lines.rates.vendor')
            ->withCount(['vendors', 'vendors as replied_count' => fn ($query) => $query->whereNotNull('submitted_at')])
            ->when($request->search, function ($query, $search) {
                // Quotation No., the quotation's client, or the title of one without a quotation
                $query->where(fn ($query) => $query
                    ->where('title', 'like', "%{$search}%")
                    ->orWhereHas('quotation', fn ($query) => $query->where(fn ($query) => $query
                        ->where('quotation_no', 'like', "%{$search}%")
                        ->orWhereHas('client', fn ($query) => $query->where('name', 'like', "%{$search}%")))));
            })
            ->when($request->status == 'open', fn ($query) => $query->where('deadline_at', '>', now()))
            ->when($request->status == 'closed', fn ($query) => $query->where('deadline_at', '<=', now()))
            ->latest('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        return view('rate-card.list', compact('user', 'rateRequests', 'notSent', 'declinedQuotations'));
    }

    // Decline: the quotation needs no RFQ, so it moves from "Not sent for rates yet" to "Declined for RFQ" at the bottom
    public function decline($quotation)
    {
        $quotation = Quotation::where('company_id', session('company_id'))->findOrFail($quotation);
        $quotation->update(['rfq_declined_at' => now()]);

        return redirect()->route('rate-cards.index')->with('success', 'Quotation ' . $quotation->docNo() . ' declined for RFQ.');
    }

    // Undo a decline: the quotation is back in "Not sent for rates yet"
    public function undecline($quotation)
    {
        $quotation = Quotation::where('company_id', session('company_id'))->findOrFail($quotation);
        $quotation->update(['rfq_declined_at' => null]);

        return redirect()->route('rate-cards.index')->with('success', 'Quotation ' . $quotation->docNo() . ' is back in "Not sent for rates yet".');
    }

    // Send for rates: pick a quotation (?quotation=id), its lines, the vendors and the deadline
    public function create(Request $request)
    {
        $user = User::find(session('user_id'));

        if (!$user || !session('company_id')) {
            return redirect()->route('login');
        }

        $companyId = session('company_id');

        $quotations = Quotation::where('company_id', $companyId)->with('client')->latest('id')->get(['id', 'quotation_no', 'quotation_date', 'client_ledger_id']);

        $quotation = $request->quotation
            ? Quotation::where('company_id', $companyId)->with('lines', 'client')->find($request->quotation)
            : null;

        // ?manual=1: without a quotation, the items are typed in (picked from the Item master or new)
        $manual = !$quotation && $request->boolean('manual');

        $items = $manual
            ? Item::where('company_id', $companyId)->with('unit.secondUnit')->orderBy('name')->get(['id', 'name', 'unit_id'])
            : collect();

        $vendors = $this->vendors($companyId);

        return view('rate-card.create', compact('user', 'quotations', 'quotation', 'manual', 'items', 'vendors'));
    }

    /**
     * Save: quotation_id + lines[] (quotation line ids), or without a quotation title + items[][name|qty|unit];
     * vendors[] (ledger ids ticked), new_vendors[] (names), days, hours, minutes, note.
     * The vendors' links are on the next page.
     */
    public function store(Request $request)
    {
        $companyId = session('company_id');
        $manual = !$request->filled('quotation_id');

        $request->validate(($manual ? [
            'title'         => 'required|string|max:255',
            'items'         => 'required|array|min:1|max:200',
            'items.*.name'  => 'required|string|max:255',
            'items.*.qty'   => 'required|numeric|min:0.001|max:999999999999',
            'items.*.unit'  => 'required|string|max:70',
        ] : [
            'quotation_id'  => 'required|integer',
            'lines'         => 'required|array|min:1',
            'lines.*'       => 'integer',
        ]) + [
            'vendors'       => 'nullable|array',
            'vendors.*'     => 'integer',
            'new_vendors'   => 'nullable|array|max:50',
            'new_vendors.*' => 'nullable|string|max:255',
            'days'          => 'nullable|integer|min:0|max:365',
            'hours'         => 'nullable|integer|min:0|max:23',
            'minutes'       => 'nullable|integer|min:0|max:59',
            'note'          => 'nullable|string|max:1000',
        ], [
            'lines.required'        => 'Tick at least one item to send.',
            'title.required'        => 'Give it a title, e.g. Raw material - December.',
            'items.required'        => 'Add at least one item.',
            'items.*.name.required' => 'Enter the item.',
            'items.*.qty.required'  => 'Enter the quantity.',
            'items.*.qty.min'       => 'Quantity must be more than 0.',
            'items.*.unit.required' => 'Enter the unit.',
        ]);

        if ($manual) {
            $quotation = null;
            $lines = $this->typedLines($request->items, $companyId);
        } else {
            $quotation = Quotation::where('company_id', $companyId)->with('lines')->findOrFail($request->quotation_id);
            $lines = $quotation->lines->whereIn('id', array_map('intval', $request->lines))->values();
        }

        if ($lines->isEmpty()) {
            throw ValidationException::withMessages(['lines' => 'Tick at least one item to send.']);
        }

        $minutes = (int) $request->days * 1440 + (int) $request->hours * 60 + (int) $request->minutes;

        if ($minutes < 1) {
            throw ValidationException::withMessages(['days' => 'Give the vendors some time: days, hours or minutes.']);
        }

        [$vendorRows, $errors] = $this->vendorRows($request, $companyId);

        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        if (!$vendorRows) {
            throw ValidationException::withMessages(['vendors' => 'Tick at least one vendor, or add one by name.']);
        }

        $rateRequest = DB::transaction(function () use ($request, $companyId, $quotation, $lines, $minutes, $vendorRows) {
            $rateRequest = RateRequest::create([
                'company_id'   => $companyId,
                'quotation_id' => $quotation?->id,
                'title'        => $quotation ? null : trim($request->title),
                'deadline_at'  => now()->addMinutes($minutes),
                'note'         => trim((string) $request->note) ?: null,
                'created_by'   => session('user_id'),
            ]);

            foreach ($lines as $index => $line) {
                $rateRequest->lines()->create([
                    'sort'              => $index + 1,
                    'quotation_line_id' => $quotation ? $line->id : null,
                    'item_id'           => $line->item_id,
                    'name'              => $line->name,
                    'unit_name'         => $line->unit_name,
                    'qty'               => $line->qty,
                ]);
            }

            foreach ($vendorRows as $row) {
                $rateRequest->vendors()->create($row + ['token' => Str::random(48)]);
            }

            return $rateRequest;
        });

        return redirect()->route('rate-cards.show', $rateRequest->id)
            ->with('success', 'Saved ' . $lines->count() . ' item(s) for ' . count($vendorRows) . ' vendor(s). Copy each vendor\'s link below and send it (WhatsApp etc.). They can fill rates until ' . $rateRequest->deadline_at->format('d-m-Y h:i A') . '.');
    }

    // Comparison: each line's L1 / L2 / L3 ... and its Offer Price (the lowest), and each vendor's status
    public function show($id)
    {
        $user = User::find(session('user_id'));

        if (!$user || !session('company_id')) {
            return redirect()->route('login');
        }

        $rateRequest = $this->find($id);
        $levels = $rateRequest->levels();

        // As many L columns as the line with the most rates
        $levelCount = max(1, collect($levels)->max(fn ($rates) => $rates->count()) ?? 0);

        // Vendors of the company not sent to yet, for "Send to more vendors"
        $moreVendors = $this->vendors(session('company_id'))->whereNotIn('id', $rateRequest->vendors->pluck('ledger_id')->filter())->values();

        return view('rate-card.show', compact('user', 'rateRequest', 'levels', 'levelCount', 'moreVendors'));
    }

    /**
     * action=close: close it now. action=add_vendors: send it to more vendors (vendors[], new_vendors[]),
     * each gets its own link. Otherwise the deadline: days / hours / minutes from now.
     */
    public function update(Request $request, $id)
    {
        $rateRequest = $this->find($id);

        if ($request->action == 'add_vendors') {
            return $this->addVendors($request, $rateRequest);
        }

        if ($request->action == 'fix') {
            return $this->fixFinals($request, $rateRequest);
        }

        if ($request->action == 'purchase_order') {
            return $this->purchaseOrder($request, $rateRequest);
        }

        if ($request->action == 'close') {
            $rateRequest->update(['deadline_at' => now()]);

            return back()->with('success', 'Closed. Vendors can no longer fill or change rates.');
        }

        $request->validate([
            'days'    => 'nullable|integer|min:0|max:365',
            'hours'   => 'nullable|integer|min:0|max:23',
            'minutes' => 'nullable|integer|min:0|max:59',
        ]);

        $minutes = (int) $request->days * 1440 + (int) $request->hours * 60 + (int) $request->minutes;

        if ($minutes < 1) {
            return back()->with('error', 'Give the days, hours or minutes from now.');
        }

        $rateRequest->update(['deadline_at' => now()->addMinutes($minutes)]);

        return back()->with('success', 'Vendors can now fill rates until ' . $rateRequest->deadline_at->format('d-m-Y h:i A') . '.');
    }

    public function destroy($id)
    {
        $rateRequest = $this->find($id);
        $rateRequest->delete();

        return redirect()->route('rate-cards.index')->with('success', 'Rate request ' . $rateRequest->label() . ' deleted.');
    }

    /**
     * Fix the Final Rate of each line: final[line id] = the vendor picked from L1 / L2 / L3 ..., or '' for
     * none (the lowest, L1, is used). Only a vendor that gave the line a rate (more than 0) can be picked.
     * remark[line id]: our own remark on it (not shown to vendors).
     */
    private function fixFinals(Request $request, RateRequest $rateRequest)
    {
        $request->validate([
            'remark'   => 'nullable|array',
            'remark.*' => 'nullable|string|max:255',
        ], [
            'remark.*.max' => 'A remark can be at most 255 characters.',
        ]);

        $levels = $rateRequest->levels();
        $picked = (array) $request->input('final', []);
        $remarks = (array) $request->input('remark', []);

        DB::transaction(function () use ($rateRequest, $levels, $picked, $remarks) {
            foreach ($rateRequest->lines as $line) {
                $vendorId = (int) ($picked[$line->id] ?? 0);

                if ($vendorId && !$levels[$line->id]->contains('rate_request_vendor_id', $vendorId)) {
                    throw ValidationException::withMessages(['final' => $line->name . ': pick a vendor that gave it a rate.']);
                }

                $remark = trim((string) ($remarks[$line->id] ?? ''));

                $line->update(['final_vendor_id' => $vendorId ?: null, 'final_remark' => $remark !== '' ? $remark : null]);
            }
        });

        return redirect()->route('rate-cards.show', $rateRequest->id)
            ->with('success', 'Final Rates saved. Final Total ' . '₹' . number_format($rateRequest->fresh('lines.rates.vendor')->finalTotal(), 2) . '.');
    }

    /**
     * Purchase Order for one vendor (vendor = rate_request_vendors.id): the Add Purchase Order page opens
     * filled from its quote (PurchaseOrderController::create, ?rate_quote=). It needs the vendor as a ledger,
     * and one PO per vendor.
     */
    private function purchaseOrder(Request $request, RateRequest $rateRequest)
    {
        $vendor = $rateRequest->vendors->firstWhere('id', (int) $request->vendor);

        abort_unless($vendor, 404);

        if (!$vendor->ledger_id) {
            return back()->with('error', $vendor->name . ' is not in the system. Add it as a ledger under Sundry Creditors first, then send it the RFQ again from "Send to more vendors" (or make the PO by hand).');
        }

        if ($vendor->purchaseOrder) {
            return redirect()->route('purchase-orders.index')
                ->with('error', $vendor->name . ' already has Purchase Order ' . $vendor->purchaseOrder->docNo() . ' from this RFQ.');
        }

        return redirect()->route('purchase-orders.create', ['rate_quote' => $vendor->id]);
    }

    /**
     * The items typed in on an RFQ without a quotation, as lines (objects with item_id, name,
     * unit_name, qty). An item whose name is in the Item master (any case) is linked to it.
     */
    private function typedLines(array $typed, $companyId)
    {
        $items = Item::where('company_id', $companyId)->get(['id', 'name'])
            ->keyBy(fn ($item) => strtolower(trim($item->name)));

        return collect($typed)->values()->map(function ($row) use ($items) {
            $name = trim((string) ($row['name'] ?? ''));

            return (object) [
                'id'        => null,
                'item_id'   => $items->get(strtolower($name))?->id,
                'name'      => $name,
                'unit_name' => trim((string) ($row['unit'] ?? '')),
                'qty'       => round((float) $row['qty'], 3),
            ];
        });
    }

    // More vendors on a request already sent: not one already on it (by name), and only while it is open
    private function addVendors(Request $request, RateRequest $rateRequest)
    {
        if (!$rateRequest->isOpen()) {
            return back()->with('error', 'The last date has passed. Give more time first, then add vendors.');
        }

        $request->validate([
            'vendors'       => 'nullable|array',
            'vendors.*'     => 'integer',
            'new_vendors'   => 'nullable|array|max:50',
            'new_vendors.*' => 'nullable|string|max:255',
        ]);

        $existing = $rateRequest->vendors->map(fn ($vendor) => strtolower($vendor->name))->all();

        [$vendorRows, $errors] = $this->vendorRows($request, $rateRequest->company_id, $existing);

        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        if (!$vendorRows) {
            throw ValidationException::withMessages(['vendors' => 'Tick a vendor, or add one by name.']);
        }

        DB::transaction(function () use ($rateRequest, $vendorRows) {
            foreach ($vendorRows as $row) {
                $rateRequest->vendors()->create($row + ['token' => Str::random(48)]);
            }
        });

        return back()->with('success', 'Added ' . count($vendorRows) . ' vendor(s): ' . implode(', ', array_column($vendorRows, 'name')) . '. Copy their links below and send them.');
    }

    /**
     * The vendors to save, from the form: ticked vendors of the company and the new ones (by name).
     * A name only once, and not one in $names already (lower case). Returns [rows, errors].
     */
    private function vendorRows(Request $request, $companyId, array $names = [])
    {
        $rows = [];
        $errors = [];

        $ledgers = $this->vendors($companyId)->keyBy('id');

        foreach (array_unique(array_map('intval', (array) $request->input('vendors', []))) as $ledgerId) {
            $ledger = $ledgers->get($ledgerId);

            if ($ledger && !in_array(strtolower($ledger->name), $names)) {
                $names[] = strtolower($ledger->name);
                $rows[] = ['ledger_id' => $ledger->id, 'name' => $ledger->name];
            }
        }

        foreach (array_values((array) $request->input('new_vendors', [])) as $i => $name) {
            $name = trim((string) $name);

            if ($name === '') {
                continue;
            }

            if (in_array(strtolower($name), $names)) {
                $errors["new_vendors.$i"] = 'This vendor is already in the list.';
                continue;
            }

            $names[] = strtolower($name);
            $rows[] = ['ledger_id' => null, 'name' => $name];
        }

        return [$rows, $errors];
    }

    // One rate request of the current company, with everything the pages need (404 for anything else)
    private function find($id)
    {
        return RateRequest::where('company_id', session('company_id'))
            ->with('quotation.client', 'creator', 'lines.rates.vendor', 'vendors.rates', 'vendors.purchaseOrder')
            ->findOrFail($id);
    }

    // The vendors: ledgers under Sundry Creditors (and its sub-groups)
    private function vendors($companyId)
    {
        return Ledger::where('company_id', $companyId)
            ->whereIn('group_id', Group::idsUnder($companyId, ['Sundry Creditors']))
            ->orderBy('name')
            ->get(['id', 'name']);
    }
}
