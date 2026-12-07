@extends('layouts.app')

@section('title', ($entry ? 'Edit ' : 'Add ') . $voucher['label'])

@php
  // Saved rows (Edit page) or the form's old values (back with an error); one empty row to start with
  if (session()->hasOldInput()) {
    $lines = old('lines', []);
  }

  if (!$lines) {
    $lines = [[]];
  }
@endphp

@section('content')

  <div>
    <div class="flex items-center gap-2">
      @include('components.back', ['url' => route($type . '-register')])
      <h1 class="text-xl font-bold tracking-tight text-foreground">{{ $entry ? 'Edit' : 'Add' }} {{ $voucher['label'] }}</h1>
    </div>
    <p class="mt-0.5 text-sm text-muted-foreground">{{ $entry ? 'Change the details of ' . $entry->voucher_no . '.' : 'Move material from one godown to another.' }}</p>
  </div>

  {{-- Godown Transfer (StockVoucherController, type godown-transfer): the Add page ($entry is null) and the
       Edit page. Each row moves an item from one godown to another: saved as an out row (From) and an in
       row (To), so the item's total stock stays the same. Saving checks the From godown has it (checkStock).
       data-enter-next (layouts/app): Enter moves to the next field instead of saving.
       data-keep-draft (layouts/app): what is typed stays after a page reload. --}}
  <form id="stock-voucher-form" action="{{ $entry ? route($type . '.update', $entry->id) : route($type . '.store') }}" method="POST" enctype="multipart/form-data" data-enter-next data-keep-draft class="form-grid mt-4 form-card">
    @csrf
    @if($entry)
      @method('PUT')
    @endif
    <div class="form-card-head col-full">{{ $voucher['label'] }} Details</div>

    <div>
      <label for="voucher_no" class="block text-sm font-medium text-foreground">{{ $voucher['label'] }} No</label>
      <input
        type="text"
        id="voucher_no"
        value="{{ $entry?->voucher_no ?? $nextNo }}"
        readonly
        tabindex="-1"
        class="mt-1.5 h-10 w-full cursor-not-allowed rounded-lg border border-input bg-muted px-3 font-mono text-sm font-semibold text-foreground outline-none">
      @unless($entry)
        <p class="mt-1 text-xs text-muted-foreground">Next number, given when you save.</p>
      @endunless
    </div>

    <div>
      <label for="financial_year" class="block text-sm font-medium text-foreground">Financial Year</label>
      <input
        type="text"
        id="financial_year"
        readonly
        tabindex="-1"
        class="mt-1.5 h-10 w-full cursor-not-allowed rounded-lg border border-input bg-muted px-3 text-sm text-muted-foreground outline-none">
    </div>

    <div>
      <label for="reference_no" class="block text-sm font-medium text-foreground">Challan No</label>
      <input
        type="text"
        id="reference_no"
        name="reference_no"
        value="{{ old('reference_no', $entry?->reference_no) }}"
        maxlength="100"
        placeholder="e.g. GT-101"
        class="mt-1.5 h-10 w-full rounded-lg border border-input bg-background px-3 text-sm outline-none focus:border-ring focus:ring-1 focus:ring-ring/20">
      @error('reference_no')
        <p class="mt-1 text-sm text-destructive-text">{{ $message }}</p>
      @enderror
    </div>

    <!-- Date sits on the right end of the first row on big screens -->
    <div class="col-end">
      <label for="date" class="block text-sm font-medium text-foreground">{{ $voucher['label'] }} Date <span class="text-destructive-text">*</span></label>
      @php $dateYear = $entry ? \App\Support\FinancialYear::of($entry->date) : \App\Support\FinancialYear::selected(); @endphp
      <input
        type="date"
        id="date"
        name="date"
        value="{{ old('date', ($entry?->date ?? \App\Support\FinancialYear::defaultDate())->format('Y-m-d')) }}"
        {{-- Only dates of the voucher's financial year: the year picked in the header for a new one --}}
        min="{{ \App\Support\FinancialYear::start($dateYear)->format('Y-m-d') }}"
        max="{{ \App\Support\FinancialYear::end($dateYear)->format('Y-m-d') }}"
        required
        class="mt-1.5 h-10 w-full rounded-lg border border-input bg-background px-3 text-sm outline-none focus:border-ring focus:ring-1 focus:ring-ring/20">
      @error('date')
        <p class="mt-1 text-sm text-destructive-text">{{ $message }}</p>
      @enderror
    </div>

    <div>
      <label for="vehicle_no" class="block text-sm font-medium text-foreground">Vehicle No</label>
      <input
        type="text"
        id="vehicle_no"
        name="vehicle_no"
        value="{{ old('vehicle_no', $entry?->vehicle_no) }}"
        maxlength="20"
        placeholder="e.g. UP32 AB 1234"
        class="mt-1.5 h-10 w-full rounded-lg border border-input bg-background px-3 text-sm uppercase outline-none focus:border-ring focus:ring-1 focus:ring-ring/20">
      @error('vehicle_no')
        <p class="mt-1 text-sm text-destructive-text">{{ $message }}</p>
      @enderror
    </div>

    <!-- Items: one row per item moved -->
    <div class="col-full border-t border-border pt-4">
      <div class="flex items-center gap-1.5">
        <h2 class="text-base font-semibold text-foreground">Items</h2>
        @include('components.add-new', ['route' => 'items.create', 'title' => 'Add new item'])
      </div>

      <div class="mt-3 overflow-x-auto">
        <table class="form-table w-full text-sm">
          <thead>
            <tr>
              <th class="px-2 py-2 text-start font-semibold">Item <span class="text-destructive-text">*</span></th>
              <th class="px-2 py-2 text-start font-semibold">
                <span class="flex items-center gap-1.5">
                  From Godown <span class="text-destructive-text">*</span>
                  @include('components.add-new', ['route' => 'godowns.create', 'title' => 'Add new godown'])
                </span>
              </th>
              <th class="px-2 py-2 text-start font-semibold">To Godown <span class="text-destructive-text">*</span></th>
              <th class="px-2 py-2 text-start font-semibold">Quantity <span class="text-destructive-text">*</span></th>
              <th class="px-2 py-2 text-start font-semibold">Remark</th>
              <th class="px-2 py-2"></th>
            </tr>
          </thead>

          {{-- data-draft-list / data-draft-template (layouts/app): rows added here come back after a page reload --}}
          <tbody data-line-list data-draft-list="lines" data-draft-template="line-template">
            @foreach($lines as $i => $row)
              @include('stock-voucher.transfer-row', ['i' => $i, 'row' => $row])
            @endforeach
          </tbody>
        </table>
      </div>

      {{-- Not enough stock, or no row: from the controller --}}
      @error('lines')
        <p class="mt-1 text-sm text-destructive-text">{{ $message }}</p>
      @enderror

      <button type="button" data-add-line class="mt-3 flex items-center gap-1.5 rounded-lg border border-input px-4 py-2 text-sm font-medium text-foreground transition-colors hover:bg-accent">
        <i data-lucide="plus" class="size-4"></i> Add Item
      </button>

      <!-- A new, empty row. "+ Add Item" copies it (__INDEX__ becomes a number) -->
      <template id="line-template">
        @include('stock-voucher.transfer-row', ['i' => '__INDEX__', 'row' => []])
      </template>
    </div>

    <div class="col-2">
      <label for="narration" class="block text-sm font-medium text-foreground">Narration</label>
      <textarea
        id="narration"
        name="narration"
        rows="2"
        maxlength="1000"
        placeholder="e.g. Sent to site godown"
        class="mt-1.5 w-full rounded-lg border border-input bg-background px-3 py-2 text-sm outline-none focus:border-ring focus:ring-1 focus:ring-ring/20">{{ old('narration', $entry?->narration) }}</textarea>
      @error('narration')
        <p class="mt-1 text-sm text-destructive-text">{{ $message }}</p>
      @enderror
    </div>

    @include('components.documents-field', ['documents' => $entry?->documents, 'route' => $type . '.document'])

    <!-- Shown on Submit when something is missing (checked on screen before sending) -->
    <p id="transfer-message" class="col-full text-sm text-destructive-text" hidden></p>

    <div class="form-card-foot col-full">
      <button type="submit" id="stock-voucher-submit" class="rounded-lg bg-primary px-4 py-2 text-sm font-medium text-primary-foreground transition-colors hover:bg-primary/90">
        {{ $entry ? 'Update' : 'Submit' }}
      </button>
      {{-- Opens the register in a new tab, so what is typed here is not lost --}}
      <a href="{{ route($type . '-register') }}" target="_blank" class="flex items-center gap-1.5 rounded-lg border border-input px-4 py-2 text-sm font-medium text-foreground transition-colors hover:bg-accent">
        <i data-lucide="list" class="size-4"></i> List
      </a>
      <a href="{{ route($type . '-register') }}" class="rounded-lg border border-input px-4 py-2 text-sm font-medium text-foreground transition-colors hover:bg-accent">
        Exit
      </a>
    </div>
  </form>

@endsection

@push('scripts')
<script>
  {{-- First: its submit check (photos still being made smaller) must run before the one below that locks Submit --}}
  @include('voucher.document-picker-script')

  // Item rows: + Add / Remove a row, each row's unit and the stock of its From godown
  (function() {
    var list = document.querySelector("[data-line-list]");
    var template = document.getElementById("line-template");

    // The picked item's unit under Quantity ("Kg", or "Pcs (1 Box = 12 Pcs)"),
    // and the step of the Quantity box (Nos: whole numbers only, Kg: 0.001)
    function applyUnit(row) {
      var select = row.querySelector("[data-line-item]");
      var selected = select.options[select.selectedIndex];
      var label = row.querySelector("[data-line-unit]");
      var input = row.querySelector("[data-line-quantity]");

      if (!selected.value) {
        label.textContent = "";
        input.step = "any";
        return;
      }

      var decimals = Number(selected.dataset.decimals || 0);
      label.textContent = selected.dataset.symbol + (selected.dataset.hint ? " (" + selected.dataset.hint + ")" : "");
      input.step = decimals ? (1 / Math.pow(10, decimals)).toFixed(decimals) : "1";
    }

    // Stock now: { item_id: { godown_id: quantity } } (StockVoucherController::stockByGodown,
    // Edit page: without this voucher's own rows)
    var stock = @json((object) $stock);

    // Under From Godown: "In stock: 25 Pcs", red when the rows take out more than that.
    // Rows of the same item and From godown are added up. To = From is marked too.
    function showStock() {
      var used = {};
      var rows = list.querySelectorAll("[data-line-row]");

      rows.forEach(function(row) {
        var key = row.querySelector("[data-line-item]").value + "-" + row.querySelector("[data-line-from]").value;
        used[key] = (used[key] || 0) + (parseFloat(row.querySelector("[data-line-quantity]").value) || 0);
      });

      rows.forEach(function(row) {
        var item = row.querySelector("[data-line-item]").value;
        var from = row.querySelector("[data-line-from]").value;
        var to = row.querySelector("[data-line-to]").value;
        var note = row.querySelector("[data-line-stock]");

        row.dataset.same = from && to && from === to ? "1" : "";

        if (!item || !from) {
          note.textContent = "";
          row.dataset.short = "";
          return;
        }

        var available = Number((stock[item] || {})[from] || 0);
        var itemOption = row.querySelector("[data-line-item]").selectedOptions[0];
        var decimals = Number(itemOption.dataset.decimals || 0);
        var short = used[item + "-" + from] > available + 0.00001;

        note.textContent = "In stock: " + available.toLocaleString("en-IN", { maximumFractionDigits: decimals }) + " " + itemOption.dataset.symbol;
        note.className = "mt-1 text-xs " + (short || available <= 0 ? "text-destructive-text" : "text-muted-foreground");
        row.dataset.short = short ? "1" : "";
      });
    }

    function addRow(focus) {
      // A number not used by any row yet, so the input names don't clash
      var index = list.children.length;
      while (list.querySelector('[name="lines[' + index + '][quantity]"]')) index++;

      list.insertAdjacentHTML("beforeend", template.innerHTML.replace(/__INDEX__/g, index));
      var row = list.lastElementChild;
      applyUnit(row);
      if (focus) row.querySelector("[data-line-item]").focus();
      return row;
    }

    document.querySelector("[data-add-line]").addEventListener("click", function() {
      addRow(true);
      showStock();
    });

    list.addEventListener("click", function(e) {
      if (!e.target.closest("[data-remove-line]")) return;
      e.target.closest("[data-line-row]").remove();
      if (!list.children.length) addRow(false);
      showStock();
    });

    list.addEventListener("change", function(e) {
      if (e.target.matches("[data-line-item]")) applyUnit(e.target.closest("[data-line-row]"));
      showStock();
    });

    list.addEventListener("input", showStock);

    // Page load too (Edit page, back with an error, a reloaded draft)
    list.querySelectorAll("[data-line-row]").forEach(applyUnit);
    showStock();
  })();

  // Financial Year from the date: April to March, e.g. 09-Oct-2026 -> 26-27
  (function() {
    var dateInput = document.getElementById("date");
    var yearBox = document.getElementById("financial_year");

    function fillYear() {
      if (!dateInput.value) {
        yearBox.value = "";
        return;
      }

      var parts = dateInput.value.split("-");
      var year = Number(parts[0]);
      var start = Number(parts[1]) >= 4 ? year : year - 1;
      yearBox.value = String(start).slice(-2) + "-" + String(start + 1).slice(-2);
    }

    dateInput.addEventListener("change", fillYear);
    fillYear();
  })();

  // Submit: check the form on screen first (the controller checks it all again)
  (function() {
    var form = document.getElementById("stock-voucher-form");
    var message = document.getElementById("transfer-message");

    form.addEventListener("submit", function(e) {
      var problem = "";
      var filled = 0;

      if (!document.getElementById("date").value) problem = "Please enter the Godown Transfer Date.";

      form.querySelectorAll("[data-line-row]").forEach(function(row, index) {
        var item = row.querySelector("[data-line-item]").value;
        var from = row.querySelector("[data-line-from]").value;
        var to = row.querySelector("[data-line-to]").value;
        var quantity = parseFloat(row.querySelector("[data-line-quantity]").value) || 0;

        if (!item && !quantity && !to) return;
        filled++;

        if (problem) return;
        if (!item) problem = "Row " + (index + 1) + ": pick the item.";
        else if (!from) problem = "Row " + (index + 1) + ": pick the godown it goes from.";
        else if (!to) problem = "Row " + (index + 1) + ": pick the godown it goes to.";
        else if (row.dataset.same) problem = "Row " + (index + 1) + ": From and To godown can't be the same.";
        else if (quantity <= 0) problem = "Row " + (index + 1) + ": enter the quantity.";
        else if (row.dataset.short) problem = "Row " + (index + 1) + ": the From godown doesn't have that much stock.";
      });

      if (!problem && !filled) problem = "Add at least one item.";

      if (problem) {
        e.preventDefault();
        message.textContent = problem;
        message.hidden = false;
        return;
      }

      // Once only: a double click doesn't save it twice
      document.getElementById("stock-voucher-submit").disabled = true;
    });
  })();
</script>
@endpush
