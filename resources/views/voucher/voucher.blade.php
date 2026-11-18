    @extends('layouts.app')

@section('title', ($entry ? 'Edit ' : 'Add ') . $voucher['label'])

@section('content')

  @php
    // A sale another company made to this one, shown as this form (IncomingPurchaseController::show): Submit = OK.
    // $prefill: what the form starts with (the sale's details and the accounts OK would use)
    $incoming = $incoming ?? null;
    $prefill = $prefill ?? null;
    $editing = $incoming ? $incoming->purchase : $entry;
  @endphp

  <div>
    <div class="flex items-center gap-2">
      @include('components.back', ['url' => $incoming ? route('incoming-purchases') : route($type . '-register')])
      <h1 class="text-xl font-bold tracking-tight text-foreground">{{ $editing ? 'Edit' : 'Add' }} {{ $voucher['label'] }}</h1>
    </div>
    @unless($incoming)
      <p class="mt-0.5 text-sm text-muted-foreground">{{ $entry ? 'Change the details of ' . $entry->voucher_no . '.' : 'Move an amount from one ledger to another.' }}</p>
    @endunless
  </div>

  @if($incoming)
    @include('voucher.incoming-notice')
  @endif

  {{-- One form for every voucher type (Journal, Sales, Purchase, Receipt, Payment, Contra):
       $type / $voucher come from VoucherController and set the labels and the Dr / Cr ledgers.
       The same form is the Add page ($entry is null) and the Edit page ($entry is the saved voucher).
       form-grid (public/css/custom.css): 1 field per row on mobile, 2 on tablet, 4 on big screens.
       data-enter-next (layouts/app): Enter moves to the next field instead of saving. --}}
  <form id="voucher-form" action="{{ $incoming ? route('incoming-purchases.accept', $incoming->id) : ($entry ? route($type . '.update', $entry->id) : route($type . '.store')) }}" method="POST" enctype="multipart/form-data" data-enter-next class="form-grid mt-4 form-card">
    @csrf
    <div class="form-card-head col-full">{{ $voucher['label'] }} Details</div>
    @if($incoming)
      {{-- OK with the details as on this form --}}
      <input type="hidden" name="from_form" value="1">
      <input type="hidden" name="voucher_type" value="{{ $type }}">
    @endif
    @if($entry)
      @method('PUT')
    @endif

    <div>
      <label for="voucher_no" class="block text-sm font-medium text-foreground">{{ $voucher['label'] }} No</label>
      <input
        type="text"
        id="voucher_no"
        {{-- Add page: the number this voucher will get (nextNumber in the controller) --}}
        value="{{ $entry?->voucher_no ?? $nextNo }}"
        readonly
        tabindex="-1"
        class="mt-1.5 h-10 w-full cursor-not-allowed rounded-lg border border-input bg-muted px-3 font-mono text-sm font-semibold text-foreground outline-none">
      @unless($entry)
        <p class="mt-1 text-xs text-muted-foreground">Next number, given when you save.</p>
      @endunless
    </div>

    <!-- Date sits on the right end of the first row on big screens -->
    <div class="col-end">
      <label for="date" class="block text-sm font-medium text-foreground">{{ $voucher['label'] }} Date <span class="text-destructive-text">*</span></label>
      <input
        type="date"
        id="date"
        name="date"
        {{-- Incoming sale: the sale's date, in its financial year --}}
        @php
          $startDate = $entry?->date ?? ($prefill['date'] ?? null);
          $dateYear = $startDate ? \App\Support\FinancialYear::of($startDate) : \App\Support\FinancialYear::selected();
        @endphp
        value="{{ old('date', ($startDate ?? \App\Support\FinancialYear::defaultDate())->format('Y-m-d')) }}"
        {{-- Only dates of the voucher's financial year: the year picked in the header for a new one --}}
        min="{{ \App\Support\FinancialYear::start($dateYear)->format('Y-m-d') }}"
        max="{{ \App\Support\FinancialYear::end($dateYear)->format('Y-m-d') }}"
        required
        class="mt-1.5 h-10 w-full rounded-lg border border-input bg-background px-3 text-sm outline-none focus:border-ring focus:ring-1 focus:ring-ring/20">
      @error('date')
        <p class="mt-1 text-sm text-destructive-text">{{ $message }}</p>
      @enderror
    </div>

    <!-- From Account | Dr/Cr | Amount, To Account | Dr/Cr | Amount, then + : as many rows as needed
         (expense, GST, TDS, bank ...). Saved when the Dr total = the Cr total. voucher/entry-rows -->
    @php
      // The rows the form starts with: sent back after an error, else the saved voucher's (Edit),
      // else an incoming sale's two accounts
      $startRows = old('entries')
        ?? ($entry ? $entry->entries->map(fn ($row) => ['ledger_id' => $row->ledger_id, 'side' => $row->side, 'amount' => (float) $row->amount])->all() : null)
        ?? ($prefill ? [
             ['ledger_id' => $prefill['cr'], 'side' => 'Cr', 'amount' => $prefill['amount']],
             ['ledger_id' => $prefill['dr'], 'side' => 'Dr', 'amount' => $prefill['amount']],
           ] : []);
      // A voucher saved before the rows existed: its Debit and Credit ledger
      if ($entry && !$startRows) {
        $startRows = [
          ['ledger_id' => $entry->cr_ledger_id, 'side' => 'Cr', 'amount' => (float) $entry->amount],
          ['ledger_id' => $entry->dr_ledger_id, 'side' => 'Dr', 'amount' => (float) $entry->amount],
        ];
      }
    @endphp
    @include('voucher.entry-rows', ['allLedgers' => $allLedgers ?? $drLedgers->merge($crLedgers)->unique('id')])

    {{-- Sales: the customer's Billing Address, GSTIN, Place of Supply and Shipping Address --}}
    @if(!empty($voucher['party']))
      @include('voucher.party-details')
    @endif

    <div>
      <label for="reference" class="block text-sm font-medium text-foreground">Reference <span class="text-destructive-text">*</span></label>
      <select id="reference" name="reference" required class="mt-1.5 h-10 w-full rounded-lg border border-input bg-background px-3 text-sm">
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
      <label for="bill_no" class="block text-sm font-medium text-foreground">Bill No</label>
      <input
        type="text"
        id="bill_no"
        name="bill_no"
        value="{{ old('bill_no', $entry?->bill_no ?? ($prefill['bill_no'] ?? null)) }}"
        maxlength="100"
        placeholder="e.g. INV-101"
        class="mt-1.5 h-10 w-full rounded-lg border border-input bg-background px-3 text-sm outline-none focus:border-ring focus:ring-1 focus:ring-ring/20">
      @error('bill_no')
        <p class="mt-1 text-sm text-destructive-text">{{ $message }}</p>
      @enderror
    </div>

    <div>
      <label for="quote_amount" class="block text-sm font-medium text-foreground">Quote Amount</label>
      <input
        type="number"
        id="quote_amount"
        name="quote_amount"
        value="{{ old('quote_amount', $entry?->quote_amount ?? ($prefill['quote_amount'] ?? null)) }}"
        step="0.01"
        min="0"
        placeholder="0.00"
        class="mt-1.5 h-10 w-full rounded-lg border border-input bg-background px-3 text-sm outline-none focus:border-ring focus:ring-1 focus:ring-ring/20">
      @error('quote_amount')
        <p class="mt-1 text-sm text-destructive-text">{{ $message }}</p>
      @enderror
    </div>

    <div>
      <label for="amount" class="block text-sm font-medium text-foreground">{{ $voucher['label'] }} Amount <span class="text-destructive-text">*</span></label>
      <input
        type="number"
        id="amount"
        name="amount"
        value="{{ old('amount', $entry?->amount ?? ($prefill['amount'] ?? null)) }}"
        step="0.01"
        readonly
        tabindex="-1"
        placeholder="0.00"
        class="mt-1.5 h-10 w-full cursor-not-allowed rounded-lg border border-input bg-muted px-3 text-sm text-foreground outline-none">
      {{-- The Dr total of the rows above (filled by voucher/entry-rows) --}}
      <p class="mt-1 text-xs text-muted-foreground">Total of the Debit rows.</p>
      @error('amount')
        <p class="mt-1 text-sm text-destructive-text">{{ $message }}</p>
      @enderror
    </div>

    <div class="col-2">
      <label for="narration" class="block text-sm font-medium text-foreground">Narration</label>
      <textarea
        id="narration"
        name="narration"
        rows="2"
        maxlength="1000"
        placeholder="e.g. Being rent paid for October"
        class="mt-1.5 w-full rounded-lg border border-input bg-background px-3 py-2 text-sm outline-none focus:border-ring focus:ring-1 focus:ring-ring/20">{{ old('narration', $entry?->narration ?? ($prefill['narration'] ?? null)) }}</textarea>
      @error('narration')
        <p class="mt-1 text-sm text-destructive-text">{{ $message }}</p>
      @enderror
    </div>

    <div>
      <label for="due_amount" class="block text-sm font-medium text-foreground">Due Amount</label>
      <input
        type="text"
        id="due_amount"
        value="0.00"
        readonly
        tabindex="-1"
        class="mt-1.5 h-10 w-full cursor-not-allowed rounded-lg border border-input bg-muted px-3 text-sm text-muted-foreground outline-none">
      <p class="mt-1 text-xs text-muted-foreground">Quote Amount minus {{ $voucher['label'] }} Amount.</p>
    </div>

    <div>
      <label for="financial_year" class="block text-sm font-medium text-foreground">Financial Year</label>
      <input
        type="text"
        id="financial_year"
        readonly
        tabindex="-1"
        class="mt-1.5 h-10 w-full cursor-not-allowed rounded-lg border border-input bg-muted px-3 text-sm text-muted-foreground outline-none">
      <p class="mt-1 text-xs text-muted-foreground">Set from the {{ $voucher['label'] }} Date. It is part of the {{ $voucher['label'] }} No.</p>
    </div>

    <!-- Document Proof: pick files (more than once if needed), remove any with the cross -->
    <div class="col-full">
      @include('components.documents-field', ['label' => 'Document Proof', 'class' => '', 'documents' => $entry?->documents, 'route' => 'voucher-document'])

      {{-- Incoming sale: the seller's documents, copied to the voucher on OK --}}
      @if($incoming)
        @include('voucher.incoming-form-bits', ['part' => 'documents'])
      @endif
    </div>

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
  // Due Amount = Quote Amount - voucher Amount (never below 0)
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

  // Financial Year from the voucher Date: April to March,
  // e.g. 09-Oct-2026 -> 26-27, 15-Feb-2027 -> 26-27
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

  @include('voucher.form-scripts')
</script>
@endpush
