@extends('layouts.app')

@section('title', ($entry ? 'Edit ' : 'Add ') . $voucher['label'])

@section('content')

  {{-- Every account voucher's form (Add and Edit), laid out like a journal: Debit Account | Dr | Amount on the left,
       Credit Account | Cr | Amount on the right. Enter / + puts the pair as a row in the table below,
       a new row needs its Credit Account (the Debit side may be left out). Each side lists only its own groups (VoucherController::TYPES):
         Journal:  Dr = all ledgers,                       Cr = all ledgers
         Sales:    Dr = Sundry Debtors (customer),         Cr = Sales Accounts + Duties & Taxes (GST rows)
         Purchase: Dr = Purchase Accounts + Duties & Taxes (input GST), Cr = Sundry Creditors (supplier) + Duties & Taxes (TDS)
         Receipt:  Dr = Bank / Cash,                       Cr = Sundry Debtors / Loans (Liability)
         Payment:  Dr = Purchase Accounts / Sundry Creditors / Direct / Indirect Expenses, Cr = Bank / Cash
         Contra:   Dr = Bank / Cash,                       Cr = Bank / Cash
       Every row is saved (entries[i][ledger_id|side|amount], VoucherController::entryRows); the first Dr / Cr
       row of each side's own groups is the main dr_ledger_id / cr_ledger_id, and the amount is the Dr total.
       pv-* classes: public/css/custom.css --}}
  @php
    // Sales made from a Sales Order (VoucherController::create / edit): the order, and what the form starts with
    $salesOrder = $salesOrder ?? null;
    $prefill = $prefill ?? null;
    // Payment made with "Make Payment" on the Purchase Register: the Purchase it pays (create / edit)
    $purchase = $purchase ?? null;
    // A sale another company made to this one, shown as this form (IncomingPurchaseController::show): Submit = OK
    $incoming = $incoming ?? null;
    // The entry's first row: the saved voucher (Edit), else the Sales Order's customer / Sales account (null: empty)
    $savedRow = $entry
        ? ['dr' => $entry->dr_ledger_id, 'cr' => $entry->cr_ledger_id, 'amount' => (float) $entry->amount]
        : ($prefill ? ['dr' => $prefill['dr'], 'cr' => $prefill['cr'], 'amount' => $prefill['amount']] : null);
    // New Payment of a Purchase: the supplier and amount wait in the entry bar (Debit side), not as a row,
    // so the Bank / Cash is picked on the Credit side and the pair added together
    $barRow = null;
    if ($purchase && !$entry) {
        $barRow = $savedRow;
        $savedRow = null;
    }
    $company = \App\Models\Company::find(session('company_id'));
    $input = 'mt-1.5 h-10 w-full rounded-lg border border-input bg-background px-3 text-sm outline-none focus:border-ring focus:ring-1 focus:ring-ring/20';
    $readonly = 'mt-1.5 h-10 w-full cursor-not-allowed rounded-lg border border-input bg-muted px-3 text-sm text-muted-foreground outline-none';

    // Sales: the Duties & Taxes ledgers (GST rows) are listed on the Credit side too; Purchase: on both sides
    // (input GST on Debit, TDS on Credit) (VoucherController::taxLedgers)
    $taxLedgers = $taxLedgers ?? ['sides' => [], 'ledgers' => collect()];

    // Dr on the left, Cr on the right, each with its own groups' ledgers (and the tax ledgers on the tax side)
    $entrySides = [];
    foreach (['dr' => 'Debit', 'cr' => 'Credit'] as $side => $title) {
        $own = $side == 'dr' ? $drLedgers : $crLedgers;
        $entrySides[$side] = [
            'title'   => $title,
            'groups'  => $voucher[$side],
            // "Ledgers under ..." hint (Journal: no groups, every ledger)
            'hint'    => $voucher[$side] ? 'Ledgers under ' . implode(' / ', $voucher[$side]) : 'All ledgers',
            'ledgers' => $own,
            'tax'     => in_array($side, $taxLedgers['sides']) ? $taxLedgers['ledgers']->whereNotIn('id', $own->pluck('id'))->values() : collect(),
        ];
    }
  @endphp

  <div class="flex items-center gap-2">
    @include('components.back', ['url' => $incoming ? route('incoming-purchases') : route($type . '-register')])
    <h1 class="text-xl font-bold tracking-tight text-foreground">{{ ($incoming ? $incoming->purchase : $entry) ? 'Edit' : 'Add' }} {{ $voucher['label'] }}</h1>
  </div>

  {{-- Incoming sale: where it comes from, and what OK does --}}
  @if($incoming)
    @include('voucher.incoming-notice')
  @endif

  @if(session('error'))
  <div class="mt-3 rounded-lg border border-border px-4 py-2" style="background: color-mix(in oklch, var(--destructive) 10%, transparent)">
    <p class="text-sm text-destructive-text">{{ session('error') }}</p>
  </div>
  @endif

  {{-- After Save & Next / a problem on save --}}
  @if(session('success'))
  <div class="mt-3 rounded-lg border border-border px-4 py-2" style="background: color-mix(in oklch, var(--success) 10%, transparent)">
    <p class="text-sm text-success-text">{{ session('success') }}</p>
  </div>
  @endif

  @if($errors->any())
  <div class="mt-3 rounded-lg border border-border px-4 py-2" style="background: color-mix(in oklch, var(--destructive) 10%, transparent)">
    <p class="text-sm text-destructive-text">{{ $errors->first() }}</p>
  </div>
  @endif

  {{-- Made from a Sales Order: its customer, Sales account and total are filled in --}}
  @if($salesOrder)
  <div class="mt-3 rounded-lg border border-border px-4 py-2" style="background: color-mix(in oklch, var(--primary) 8%, transparent)">
    <p class="text-sm text-foreground">
      {{ $entry ? 'Made from' : 'Making from' }} Sales Order
      <a href="{{ route('sales-orders.show', $salesOrder->id) }}" target="_blank" class="font-semibold text-primary-text underline">{{ $salesOrder->docNo() }}</a>
      (₹{{ number_format($salesOrder->total_amount, 2) }}).
      @unless($entry) The customer, Sales account and amount are filled in: check the row and Submit. Saving marks the order Completed. @endunless
    </p>
  </div>
  @endif

  {{-- Payment of a Purchase: its supplier and amount are filled in, the Bank / Cash is picked here --}}
  @if($purchase)
  <div class="mt-3 rounded-lg border border-border px-4 py-2" style="background: color-mix(in oklch, var(--primary) 8%, transparent)">
    <p class="text-sm text-foreground">
      {{ $entry ? 'Payment of' : 'Paying' }} Purchase
      <a href="{{ route('purchase.show', $purchase->id) }}" target="_blank" class="font-semibold text-primary-text underline">{{ $purchase->voucher_no }}</a>
      ({{ $purchase->crLedger->name ?? '-' }}, ₹{{ number_format($purchase->amount, 2) }}).
      @unless($entry) The supplier and amount are filled in on the Debit side: pick the Bank / Cash it is paid from in Credit Account, press + to add the row and Submit. @endunless
    </p>
  </div>
  @endif

  <form id="voucher-form" action="{{ $incoming ? route('incoming-purchases.accept', $incoming->id) : ($entry ? route($type . '.update', $entry->id) : route($type . '.store')) }}" method="POST" enctype="multipart/form-data" data-enter-next class="form-grid mt-4 form-card">
    @csrf
    <div class="form-card-head col-full">{{ ($incoming ? $incoming->purchase : $entry) ? 'Edit' : 'Add' }} {{ $voucher['label'] }}</div>
    @if($incoming)
      {{-- OK with the details as on this form --}}
      <input type="hidden" name="from_form" value="1">
      <input type="hidden" name="voucher_type" value="{{ $type }}">
    @endif
    @if($salesOrder && !$entry)
      {{-- The order this sale is made from, and its Location (place of supply) for the GST details --}}
      <input type="hidden" name="sales_order_id" value="{{ $salesOrder->id }}">
      <input type="hidden" name="place_of_supply_id" value="{{ $prefill['place_of_supply_id'] ?? '' }}">
    @endif
    @if($purchase && !$entry)
      {{-- The Purchase this Payment pays (Edit: kept from the saved Payment) --}}
      <input type="hidden" name="purchase_id" value="{{ $purchase->id }}">
    @endif
    @if($entry)
      @method('PUT')
    @endif

    <!-- Sales / Purchase No | Own Company Name | Date -->
    <div>
      <label for="voucher_no" class="block text-sm font-medium text-foreground">{{ $voucher['label'] }} No <span class="text-destructive-text">*</span></label>
      {{-- Add page: the number this voucher will get (given on save) --}}
      <input type="text" id="voucher_no" value="{{ $entry?->voucher_no ?? $nextNo }}" readonly tabindex="-1" class="{{ $readonly }} font-mono font-semibold text-foreground">
    </div>

    <div class="col-2">
      <label for="company_name" class="block text-sm font-medium text-foreground">Own Company Name <span class="text-destructive-text">*</span></label>
      <input type="text" id="company_name" value="{{ $company?->company_name }}" readonly tabindex="-1" class="{{ $readonly }}">
    </div>

    <div>
      <label for="date" class="block text-sm font-medium text-foreground">{{ $voucher['label'] }} Date <span class="text-destructive-text">*</span></label>
      @php
        // Incoming sale: the sale's date, in its financial year
        $startDate = $entry?->date ?? ($prefill['date'] ?? null);
        $dateYear = $startDate ? \App\Support\FinancialYear::of($startDate) : \App\Support\FinancialYear::selected();
      @endphp
      {{-- Only dates of the voucher's financial year: the year picked in the header for a new one --}}
      <input type="date" id="date" name="date" required
        value="{{ old('date', ($startDate ?? \App\Support\FinancialYear::defaultDate())->format('Y-m-d')) }}"
        min="{{ \App\Support\FinancialYear::start($dateYear)->format('Y-m-d') }}"
        max="{{ \App\Support\FinancialYear::end($dateYear)->format('Y-m-d') }}"
        class="{{ $input }}">
      @error('date')
        <p class="mt-1 text-sm text-destructive-text">{{ $message }}</p>
      @enderror
    </div>

    <!-- Entry bar: Debit Account | Dr | Amount (left), Credit Account | Cr | Amount (right). No names: not sent -->
    <div id="accounting-entry" class="col-full pv-entry"
      data-dr-ids="{{ $drLedgers->pluck('id')->join(',') }}"
      data-cr-ids="{{ $crLedgers->pluck('id')->join(',') }}"
      data-dr-groups="{{ $voucher['dr'] ? implode(' / ', $voucher['dr']) : 'any' }}"
      data-cr-groups="{{ $voucher['cr'] ? implode(' / ', $voucher['cr']) : 'any' }}"
      {{-- Edit page: the saved voucher as its first row. From a Sales Order: the customer / Sales account row --}}
      data-saved='@json($savedRow)'
      {{-- Payment of a Purchase: filled into the entry bar instead --}}
      data-bar='@json($barRow)'
      {{-- The saved rows (Edit, or the form sent back after an error): one row each --}}
      data-start='@json(array_values(old('entries') ?? ($entry ? $entry->entries->map(fn ($row) => ['ledger_id' => $row->ledger_id, 'side' => $row->side, 'amount' => (float) $row->amount])->all() : [])))'>

      <div class="pv-entry-bar">
        @foreach($entrySides as $side => $info)
        <div>
          <div class="flex items-center gap-1.5">
            <label for="entry_{{ $side }}_ledger" class="block text-sm font-medium text-foreground">{{ $info['title'] }} Account <span class="text-destructive-text">*</span></label>
            {{-- Opens Add Ledger in a new tab, so this half-filled voucher is not lost --}}
            @include('components.add-new', ['route' => 'ledgers.create', 'title' => 'Add new ledger'])
          </div>
          <div class="mt-1.5 flex gap-2">
            <select id="entry_{{ $side }}_ledger" data-entry-ledger="{{ $side }}" class="h-10 min-w-0 flex-1 rounded-lg border border-input bg-background px-3 text-sm">
              <option value="">Select ledger</option>
              @if($info['tax']->isNotEmpty())
                <optgroup label="{{ implode(' / ', $info['groups']) }}">
              @endif
              @foreach($info['ledgers'] as $option)
                <option value="{{ $option->id }}" data-balance="{{ $option->balance ?? '' }}">{{ $option->name }}</option>
              @endforeach
              @if($info['tax']->isNotEmpty())
                </optgroup>
                {{-- GST etc.: a row of its own next to the Sales row. Not the saved Credit Account (that is the Sales ledger) --}}
                <optgroup label="Duties & Taxes">
                  @foreach($info['tax'] as $option)
                    <option value="{{ $option->id }}" data-balance="{{ $option->balance ?? '' }}">{{ $option->name }}</option>
                  @endforeach
                </optgroup>
              @endif
            </select>
            <span class="pv-side pv-side-{{ $side }}" title="{{ $info['title'] }}">{{ ucfirst($side) }}</span>
            <input type="number" id="entry_{{ $side }}_amount" data-entry-amount="{{ $side }}" min="0" step="0.01" placeholder="Amount" aria-label="{{ $info['title'] }} amount" class="h-10 w-36 shrink-0 rounded-lg border border-input bg-background px-3 text-end text-sm outline-none focus:border-ring focus:ring-1 focus:ring-ring/20">
            {{-- At the end of the Credit side: adds the Dr / Cr pair as a row (a tick while a row is being changed) --}}
            @if($side == 'cr')
              <button type="button" data-entry-add class="pv-add" title="Add row" aria-label="Add row">
                <svg data-icon-add xmlns="http://www.w3.org/2000/svg" class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14"/><path d="M12 5v14"/></svg>
                <svg data-icon-update hidden xmlns="http://www.w3.org/2000/svg" class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6 9 17l-5-5"/></svg>
              </button>
            @endif
          </div>
          {{-- The picked ledger's current balance, and which groups come first in the list --}}
          <p class="mt-1 text-xs text-muted-foreground"><span data-entry-balance="{{ $side }}"></span><span data-entry-groups>{{ $info['hint'] }}{{ $info['tax']->isNotEmpty() ? ' and Duties & Taxes' : '' }}.</span></p>
        </div>
        @endforeach
      </div>

      <div class="pv-entry-actions">
        <p data-entry-error class="text-sm text-destructive-text" hidden></p>
        <button type="button" data-entry-cancel class="rounded-lg border border-input px-4 py-2 text-sm font-medium text-foreground transition-colors hover:bg-accent" hidden>Cancel edit</button>
      </div>

      <!-- The rows: Debit half | Credit half -->
      <div class="pv-table-wrap">
        <table class="pv-table">
          <thead>
            <tr>
              <th>Debit Account</th>
              <th class="pv-col-type">Debit Type</th>
              <th class="pv-col-amount">Debit Amount</th>
              <th>Credit Account</th>
              <th class="pv-col-type">Credit Type</th>
              <th class="pv-col-amount">Credit Amount</th>
              <th class="pv-col-act">#</th>
            </tr>
          </thead>
          <tbody data-entry-body></tbody>
          <tfoot>
            <tr>
              <td colspan="3" class="pv-col-amount" data-entry-total="dr">DR 0.00</td>
              <td colspan="3" class="pv-col-amount" data-entry-total="cr">CR 0.00</td>
              <td></td>
            </tr>
          </tfoot>
        </table>
      </div>

      {{-- Saved: filled from the rows by the script. entries[i][ledger_id|side|amount]: every Dr / Cr part of every row --}}
      <div data-entry-inputs></div>
      <input type="hidden" id="dr_ledger_id" name="dr_ledger_id" value="{{ old('dr_ledger_id', $entry?->dr_ledger_id) }}">
      <input type="hidden" id="cr_ledger_id" name="cr_ledger_id" value="{{ old('cr_ledger_id', $entry?->cr_ledger_id) }}">
    </div>

    {{-- Payment: a Purchase row on the Debit side asks for its Material Inward (pick one, or add the material here) --}}
    @if(($inward ?? null) && !$incoming)
      @include('voucher.material-inward-box')
    @endif

    <!-- Reference | Challan / Bill No | Quote Amount | Purchase Amount | Due Amount -->
    <div class="col-full pv-row-5">
      <div>
        <label for="reference" class="block text-sm font-medium text-foreground">Reference <span class="text-destructive-text">*</span></label>
        <select id="reference" name="reference" required class="{{ $input }}">
          <option value="">Select</option>
          @foreach(\App\Http\Controllers\Voucher\VoucherController::REFERENCES as $option)
            <option value="{{ $option }}" @selected(old('reference', $entry?->reference ?? ($prefill['reference'] ?? null)) == $option)>{{ $option }}</option>
          @endforeach
        </select>
        @error('reference')
          <p class="mt-1 text-sm text-destructive-text">{{ $message }}</p>
        @enderror
      </div>

      <div>
        <label for="bill_no" class="block text-sm font-medium text-foreground">Challan / Bill No</label>
        <input type="text" id="bill_no" name="bill_no" value="{{ old('bill_no', $entry?->bill_no ?? ($prefill['bill_no'] ?? null)) }}" maxlength="100" placeholder="e.g. CH-101 / 11051" class="{{ $input }}">
        @error('bill_no')
          <p class="mt-1 text-sm text-destructive-text">{{ $message }}</p>
        @enderror
      </div>

      <div>
        <label for="quote_amount" class="block text-sm font-medium text-foreground">Quote Amount</label>
        <input type="number" id="quote_amount" name="quote_amount" value="{{ old('quote_amount', $entry?->quote_amount ?? ($prefill['quote_amount'] ?? null)) }}" step="0.01" min="0" placeholder="0.00" class="{{ $input }}">
        @error('quote_amount')
          <p class="mt-1 text-sm text-destructive-text">{{ $message }}</p>
        @enderror
      </div>

      <div>
        <label for="amount" class="block text-sm font-medium text-foreground">{{ $voucher['label'] }} Amount</label>
        {{-- The Dr total of the rows --}}
        <input type="number" id="amount" name="amount" value="{{ old('amount', $entry?->amount) }}" readonly tabindex="-1" placeholder="0.00" class="{{ $readonly }}">
        @error('amount')
          <p class="mt-1 text-sm text-destructive-text">{{ $message }}</p>
        @enderror
      </div>

      <div>
        <label for="due_amount" class="block text-sm font-medium text-foreground">Due Amount</label>
        <input type="text" id="due_amount" value="0.00" readonly tabindex="-1" class="{{ $readonly }}">
      </div>
    </div>

    <!-- Narration | Financial Year -->
    <div class="col-2">
      <label for="narration" class="block text-sm font-medium text-foreground">Narration</label>
      <textarea id="narration" name="narration" rows="2" maxlength="1000" placeholder="e.g. Q-3150" class="mt-1.5 w-full rounded-lg border border-input bg-background px-3 py-2 text-sm outline-none focus:border-ring focus:ring-1 focus:ring-ring/20">{{ old('narration', $entry?->narration ?? ($prefill['narration'] ?? null)) }}</textarea>
      @error('narration')
        <p class="mt-1 text-sm text-destructive-text">{{ $message }}</p>
      @enderror
    </div>

    <div>
      <label for="financial_year" class="block text-sm font-medium text-foreground">Financial Year</label>
      <input type="text" id="financial_year" readonly tabindex="-1" class="{{ $readonly }}">
    </div>

    <!-- Document Proof: pick files (more than once if needed), remove any with the cross -->
    <div class="col-full">
      @include('components.documents-field', ['label' => 'Document Proof', 'class' => '', 'documents' => $entry?->documents, 'route' => 'voucher-document'])

      {{-- Incoming sale: the seller's documents, copied to the voucher on OK --}}
      @if($incoming)
        @include('voucher.incoming-form-bits', ['part' => 'documents'])
      @endif
    </div>

    <p class="col-full pv-note">Note: debit and credit amount should be same.</p>

    <div class="form-card-foot col-full">
      @if($incoming)
        @include('voucher.incoming-form-bits', ['part' => 'buttons'])
      @else
      <button type="submit" id="voucher-submit" class="rounded-lg bg-primary px-4 py-2 text-sm font-medium text-primary-foreground transition-colors hover:bg-primary/90">
        {{ $entry ? 'Update' : 'Submit' }}
      </button>
      <a href="{{ route($type . '-register') }}" class="rounded-lg border border-input px-4 py-2 text-sm font-medium text-foreground transition-colors hover:bg-accent">
        List
      </a>
      <a href="{{ route('dashboardUser') }}" class="rounded-lg border border-input px-4 py-2 text-sm font-medium text-foreground transition-colors hover:bg-accent">
        Exit
      </a>
      @endif
    </div>
  </form>

  @if($incoming)
    @include('voucher.reject-dialog')
  @endif

@endsection

@push('scripts')
<script>
  // Dr / Cr rows (saved as entries[i][...]): pick a Debit and / or Credit ledger with
  // its amount, Enter or + Add puts them as one row. Edit loads a row back into the bar, the bin removes it.
  // The rows fill the saved fields: dr_ledger_id = first Dr row's ledger, cr_ledger_id = first Cr row's
  // ledger, amount = Dr total.
  (function() {
    var card = document.getElementById("accounting-entry");
    var form = document.getElementById("voucher-form");
    var amountInput = document.getElementById("amount");
    var body = card.querySelector("[data-entry-body]");
    var error = card.querySelector("[data-entry-error]");
    var addButton = card.querySelector("[data-entry-add]");
    var cancelButton = card.querySelector("[data-entry-cancel]");
    var sides = ["dr", "cr"];
    var names = { dr: "Debit", cr: "Credit" };
    var bar = {};
    var rows = [];
    var editing = -1;

    sides.forEach(function(side) {
      bar[side] = {
        ledger: card.querySelector('[data-entry-ledger="' + side + '"]'),
        amount: card.querySelector('[data-entry-amount="' + side + '"]'),
        balance: card.querySelector('[data-entry-balance="' + side + '"]'),
        groups: card.querySelector('[data-entry-ledger="' + side + '"]').closest("div").parentElement.querySelector("[data-entry-groups]"),
        saved: document.getElementById(side + "_ledger_id"),
        ids: (card.dataset[side + "Ids"] || "").split(",").filter(Boolean),
      };
    });

    function money(value) {
      return (value || 0).toLocaleString("en-IN", { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }

    function round(value) {
      return Math.round(value * 100) / 100;
    }

    function ledgerName(side, id) {
      var option = bar[side].ledger.querySelector('option[value="' + id + '"]');
      return option ? option.text : "";
    }

    function total(side) {
      return round(rows.reduce(function(sum, row) { return sum + (row[side] ? row[side].amount : 0); }, 0));
    }

    function showError(text) {
      error.textContent = text || "";
      error.hidden = !text;
    }

    function showBalance(side) {
      var select = bar[side].ledger;
      var option = select.value ? select.options[select.selectedIndex] : null;
      var text = option && option.dataset.balance ? "Balance: " + option.dataset.balance : "";
      bar[side].balance.textContent = text;
      // The balance takes the place of the "Ledgers under ..." hint
      bar[side].groups.hidden = !!text;
    }

    function setLedger(side, id) {
      bar[side].ledger.value = id ? String(id) : "";
      showBalance(side);
    }

    // Empty bar: the amount still needed on the short side, so Dr = Cr (no ledger is picked by itself)
    function suggest() {
      if (editing !== -1) return;

      var dr = total("dr"), cr = total("cr");
      var need = { dr: cr > dr ? cr - dr : 0, cr: dr > cr ? dr - cr : 0 };

      sides.forEach(function(side) {
        var input = bar[side].amount;
        // Only fill a box the user hasn't typed in
        if (!input.value || input.dataset.suggested === "1") {
          input.value = need[side] > 0 ? round(need[side]).toFixed(2) : "";
          input.dataset.suggested = "1";
        }
      });
    }

    // The green button: + to add a row, a tick while a row is being changed
    function setAddMode(updating) {
      var label = updating ? "Update row" : "Add row";
      addButton.title = label;
      addButton.setAttribute("aria-label", label);
      // SVG elements have no .hidden property, so the attribute is set
      addButton.querySelector("[data-icon-add]").toggleAttribute("hidden", updating);
      addButton.querySelector("[data-icon-update]").toggleAttribute("hidden", !updating);
    }

    function clearBar() {
      sides.forEach(function(side) {
        setLedger(side, "");
        bar[side].amount.value = "";
        bar[side].amount.dataset.suggested = "1";
      });
      editing = -1;
      setAddMode(false);
      cancelButton.hidden = true;
    }

    function add() {
      var row = {};
      var problem = "";

      sides.forEach(function(side) {
        var id = bar[side].ledger.value;
        var typed = bar[side].amount.value.trim();
        var amount = round(parseFloat(typed) || 0);

        // A picked ledger with an amount typed in is added, 0 too; an empty box still asks for it
        if (id && typed !== "" && amount >= 0) {
          row[side] = { id: id, name: ledgerName(side, id), amount: amount };
        } else if (id && !problem) {
          problem = "Enter the " + names[side] + " amount.";
        } else if (!id && amount > 0 && !problem) {
          problem = "Pick the " + names[side] + " Account.";
        }
      });

      if (!problem && !row.dr && !row.cr) problem = "Pick a ledger and enter its amount.";
      // A new row always needs its Credit Account (+ does nothing without it). Changing a saved row
      // (tick) doesn't: the Edit page loads saved vouchers one side per row
      if (!problem && editing === -1 && !row.cr) problem = "Pick the Credit Account before adding the row.";
      if (!problem && row.dr && row.cr && row.dr.id === row.cr.id) problem = "Debit and Credit Account can't be the same ledger.";

      if (problem) {
        showError(problem);
        return;
      }

      showError("");
      if (editing === -1) {
        rows.push(row);
      } else {
        rows[editing] = row;
      }

      clearBar();
      render();
      bar.dr.ledger.focus();
    }

    function edit(index) {
      var row = rows[index];
      editing = index;

      sides.forEach(function(side) {
        setLedger(side, row[side] ? row[side].id : "");
        bar[side].amount.value = row[side] ? row[side].amount.toFixed(2) : "";
        bar[side].amount.dataset.suggested = "0";
      });

      setAddMode(true);
      cancelButton.hidden = false;
      showError("");
      render();
      bar.dr.ledger.focus();
    }

    function remove(index) {
      rows.splice(index, 1);
      if (editing === index) {
        clearBar();
      } else if (editing > index) {
        editing--;
      }
      render();
    }

    function cell(text, className) {
      var td = document.createElement("td");
      if (className) td.className = className;
      td.textContent = text;
      return td;
    }

    function actionButton(label, className, path, onClick) {
      var button = document.createElement("button");
      button.type = "button";
      button.className = "pv-icon " + className;
      button.title = label;
      button.setAttribute("aria-label", label);
      button.innerHTML = '<svg xmlns="http://www.w3.org/2000/svg" class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">' + path + "</svg>";
      button.addEventListener("click", onClick);
      return button;
    }

    function render() {
      body.innerHTML = "";

      if (!rows.length) {
        var empty = document.createElement("tr");
        var td = cell("No rows yet. Pick the Debit / Credit Account and amount above, then press Enter or + Add.", "pv-empty");
        td.colSpan = 7;
        empty.appendChild(td);
        body.appendChild(empty);
      }

      rows.forEach(function(row, index) {
        var tr = document.createElement("tr");
        if (index === editing) tr.className = "pv-editing";

        sides.forEach(function(side) {
          var part = row[side];
          tr.appendChild(cell(part ? part.name : "-", part ? "" : "text-muted-foreground"));
          tr.appendChild(cell(part ? side.toUpperCase() : "", "pv-col-type"));
          tr.appendChild(cell(part ? money(part.amount) : "", "pv-col-amount"));
        });

        var actions = document.createElement("td");
        actions.className = "pv-col-act";
        actions.append(
          actionButton("Edit row " + (index + 1), "pv-icon-edit",
            '<path d="M12 3H5a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"/><path d="M18.375 2.625a1 1 0 0 1 3 3l-9.013 9.014a2 2 0 0 1-.853.505l-2.873.84a.5.5 0 0 1-.62-.62l.84-2.873a2 2 0 0 1 .506-.852z"/>',
            function() { edit(index); }),
          actionButton("Delete row " + (index + 1), "pv-icon-delete",
            '<path d="M3 6h18"/><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6"/><path d="M8 6V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/>',
            function() { remove(index); })
        );
        tr.appendChild(actions);
        body.appendChild(tr);
      });

      var dr = total("dr"), cr = total("cr");
      card.querySelector('[data-entry-total="dr"]').textContent = "DR " + money(dr);
      card.querySelector('[data-entry-total="cr"]').textContent = "CR " + money(cr);
      card.classList.toggle("pv-unbalanced", rows.length > 0 && dr !== cr);

      sync();
      suggest();
    }

    // The first ledger of the side's own groups in the rows ("" when there is none)
    function rowLedger(side) {
      var found = "";
      rows.some(function(row) {
        var part = row[side];
        if (part && bar[side].ids.indexOf(String(part.id)) !== -1) {
          found = part.id;
          return true;
        }
        return false;
      });
      return found;
    }

    // The saved fields: every row (entries[i][...]), the rows' main ledgers, and the Dr total as the amount
    function sync() {
      var inputs = card.querySelector("[data-entry-inputs]");
      var count = 0;
      inputs.innerHTML = "";
      rows.forEach(function(row) {
        sides.forEach(function(side) {
          if (!row[side]) return;
          [["ledger_id", row[side].id], ["side", side === "dr" ? "Dr" : "Cr"], ["amount", row[side].amount.toFixed(2)]].forEach(function(field) {
            var input = document.createElement("input");
            input.type = "hidden";
            input.name = "entries[" + count + "][" + field[0] + "]";
            input.value = field[1];
            inputs.appendChild(input);
          });
          count++;
        });
      });

      sides.forEach(function(side) {
        bar[side].saved.value = rowLedger(side);
      });

      var dr = total("dr");
      amountInput.value = dr ? dr.toFixed(2) : "";
      amountInput.dispatchEvent(new Event("input"));

      // e.g. the Material Inward box (voucher/material-inward-script) shows when a Purchase row is added
      card.dispatchEvent(new CustomEvent("entry-rows-change"));
    }

    // Before saving: a balanced entry with a ledger of each side's own groups
    form.addEventListener("submit", function(e) {
      var dr = total("dr"), cr = total("cr");
      var problem = "";

      if (!rows.length) {
        problem = "Add the Debit / Credit rows.";
      } else if (dr !== cr) {
        problem = "Debit total (" + money(dr) + ") and Credit total (" + money(cr) + ") must be the same.";
      } else if (!bar.dr.saved.value) {
        problem = "Add a row with a " + card.dataset.drGroups + " ledger on the Debit side.";
      } else if (!bar.cr.saved.value) {
        problem = "Add a row with a " + card.dataset.crGroups + " ledger on the Credit side.";
      }

      if (problem) {
        e.preventDefault();
        // The other submit handler (form-scripts) would lock the Submit button
        e.stopImmediatePropagation();
        showError(problem);
        card.scrollIntoView({ behavior: "smooth", block: "center" });
      }
    });

    sides.forEach(function(side) {
      bar[side].ledger.addEventListener("change", function() {
        showBalance(side);
        showError("");
      });
      bar[side].amount.addEventListener("input", function() {
        this.dataset.suggested = "0";
        showError("");
      });
      // Enter in an amount box adds the row
      bar[side].amount.addEventListener("keydown", function(e) {
        if (e.key === "Enter") {
          e.preventDefault();
          e.stopPropagation();
          add();
        }
      });
    });

    addButton.addEventListener("click", add);
    cancelButton.addEventListener("click", function() {
      clearBar();
      showError("");
      render();
    });

    // Edit page / sent back after an error: the saved rows, one row each. Else the saved voucher
    // (or the Sales Order's customer / Sales account) is the first row
    var start = JSON.parse(card.dataset.start || "[]");
    var saved = JSON.parse(card.dataset.saved || "null");
    start.forEach(function(entry) {
      var side = entry.side === "Dr" ? "dr" : "cr";
      var amount = round(parseFloat(entry.amount) || 0);
      if (!entry.ledger_id || amount < 0) return;
      var row = {};
      row[side] = { id: String(entry.ledger_id), name: ledgerName(side, entry.ledger_id), amount: amount };
      rows.push(row);
    });
    if (!rows.length && saved && saved.amount > 0) {
      var first = {};
      sides.forEach(function(side) {
        if (saved[side]) first[side] = { id: String(saved[side]), name: ledgerName(side, saved[side]), amount: round(saved.amount) };
      });
      rows.push(first);
    }

    clearBar();
    render();

    // Payment of a Purchase: the supplier and amount in the bar (unless rows came back after an error)
    var barStart = JSON.parse(card.dataset.bar || "null");
    if (!rows.length && barStart && barStart.amount > 0) {
      sides.forEach(function(side) {
        if (!barStart[side]) return;
        setLedger(side, barStart[side]);
        bar[side].amount.value = round(barStart.amount).toFixed(2);
        bar[side].amount.dataset.suggested = "0";
      });
    }
  })();

  // Due Amount = Quote Amount - Purchase Amount (never below 0)
  (function() {
    var quoteInput = document.getElementById("quote_amount");
    var amountInput = document.getElementById("amount");
    var dueInput = document.getElementById("due_amount");

    function fillDue() {
      var quote = parseFloat(quoteInput.value) || 0;
      var amount = parseFloat(amountInput.value) || 0;
      dueInput.value = Math.max(quote - amount, 0).toFixed(2);
    }

    quoteInput.addEventListener("input", fillDue);
    amountInput.addEventListener("input", fillDue);
    fillDue();
  })();

  // Financial Year from the Purchase Date: April to March, e.g. 09-Oct-2026 -> 26-27
  (function() {
    var dateInput = document.getElementById("date");
    var yearInput = document.getElementById("financial_year");

    function fillYear() {
      if (!dateInput.value) {
        yearInput.value = "";
        return;
      }

      var parts = dateInput.value.split("-");
      var year = parseInt(parts[0], 10);
      var month = parseInt(parts[1], 10);
      var start = month >= 4 ? year : year - 1;

      yearInput.value = String(start).slice(-2) + "-" + String(start + 1).slice(-2);
    }

    dateInput.addEventListener("change", fillYear);
    fillYear();
  })();

  @if(($inward ?? null) && !$incoming)
    @include('voucher.material-inward-script')
  @endif

  @include('voucher.form-scripts')
</script>
@endpush
