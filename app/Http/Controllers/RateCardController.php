<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Voucher\SalesOrderController;
use App\Models\Group;
use App\Models\Ledger;
use App\Models\Quotation;
use App\Models\RateRequest;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Rate Card (rate-cards.index, .create, .store, .show, .update, .destroy):
 * a quotation's lines are sent to vendors for their rates.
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

        // Quotations not sent for rates yet (not rejected / cancelled), so it shows whose are left.
        // Filter "Not sent yet" shows only these; "Open" / "Closed" only the rate requests.
        $notSent = $request->status && $request->status != 'not_sent' ? collect() : Quotation::where('company_id', session('company_id'))
            ->whereDoesntHave('rateRequests')
            ->whereNotIn('status', SalesOrderController::CLOSED_QUOTATION)
            ->with('client')
            ->withCount('lines')
            ->when($request->search, fn ($query, $search) => $query->where(fn ($query) => $query
                ->where('quotation_no', 'like', "%{$search}%")
                ->orWhereHas('client', fn ($query) => $query->where('name', 'like', "%{$search}%"))))
            ->latest('id')
            ->get();

        $rateRequests = RateRequest::where('company_id', session('company_id'))
            ->when($request->status == 'not_sent', fn ($query) => $query->whereRaw('0 = 1'))
            ->with('quotation.client', 'lines.rates.vendor')
            ->withCount(['vendors', 'vendors as replied_count' => fn ($query) => $query->whereNotNull('submitted_at')])
            ->when($request->search, function ($query, $search) {
                // Quotation No. or the quotation's client
                $query->whereHas('quotation', fn ($query) => $query->where(fn ($query) => $query
                    ->where('quotation_no', 'like', "%{$search}%")
                    ->orWhereHas('client', fn ($query) => $query->where('name', 'like', "%{$search}%"))));
            })
            ->when($request->status == 'open', fn ($query) => $query->where('deadline_at', '>', now()))
            ->when($request->status == 'closed', fn ($query) => $query->where('deadline_at', '<=', now()))
            ->latest('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        return view('rate-card.list', compact('user', 'rateRequests', 'notSent'));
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

        $vendors = $this->vendors($companyId);

        return view('rate-card.create', compact('user', 'quotations', 'quotation', 'vendors'));
    }

    /**
     * Save: quotation_id, lines[] (quotation line ids), vendors[] (ledger ids ticked),
     * new_vendors[] (names), days, hours, minutes, note. The vendors' links are on the next page.
     */
    public function store(Request $request)
    {
        $companyId = session('company_id');

        $request->validate([
            'quotation_id'  => 'required|integer',
            'lines'         => 'required|array|min:1',
            'lines.*'       => 'integer',
            'vendors'       => 'nullable|array',
            'vendors.*'     => 'integer',
            'new_vendors'   => 'nullable|array|max:50',
            'new_vendors.*' => 'nullable|string|max:255',
            'days'          => 'nullable|integer|min:0|max:365',
            'hours'         => 'nullable|integer|min:0|max:23',
            'minutes'       => 'nullable|integer|min:0|max:59',
            'note'          => 'nullable|string|max:1000',
        ], [
            'lines.required' => 'Tick at least one item to send.',
        ]);

        $quotation = Quotation::where('company_id', $companyId)->with('lines')->findOrFail($request->quotation_id);
        $lines = $quotation->lines->whereIn('id', array_map('intval', $request->lines))->values();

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
                'quotation_id' => $quotation->id,
                'deadline_at'  => now()->addMinutes($minutes),
                'note'         => trim((string) $request->note) ?: null,
                'created_by'   => session('user_id'),
            ]);

            foreach ($lines as $index => $line) {
                $rateRequest->lines()->create([
                    'sort'              => $index + 1,
                    'quotation_line_id' => $line->id,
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

        return redirect()->route('rate-cards.index')->with('success', 'Rate request of quotation ' . ($rateRequest->quotation?->docNo() ?? '') . ' deleted.');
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
            ->with('quotation.client', 'creator', 'lines.rates.vendor', 'vendors.rates')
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
