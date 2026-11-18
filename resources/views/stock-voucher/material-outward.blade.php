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

  $selectedOrder = old('sales_order_id', $entry?->sales_order_id);
@endphp

@section('content')

  <div>
    <div class="flex items-center gap-2">
      @include('components.back', ['url' => route($type . '-register')])
      <h1 class="text-xl font-bold tracking-tight text-foreground">{{ $entry ? 'Edit' : 'Add' }} {{ $voucher['label'] }}</h1>
    </div>
    <p class="mt-0.5 text-sm text-muted-foreground">{{ $entry ? 'Change the details of ' . $entry->voucher_no . '.' : 'Record material that went out of a godown.' }}</p>
  </div>

  {{-- Material Outward (StockVoucherController, type material-outward): the Add page ($entry is null)
       and the Edit page. Same layout as Material Inward (stock-voucher.blade.php) and the same item row
       (stock-voucher/line-row). Saving checks that each godown has the stock (checkStock).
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
      <label for="reference_no" class="block text-sm font-medium text-foreground">Challan / Bill No</label>
      <input
        type="text"
        id="reference_no"
        name="reference_no"
        value="{{ old('reference_no', $entry?->reference_no) }}"
        maxlength="100"
        placeholder="e.g. DC-101"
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

    <div class="col-2">
      <div class="flex items-center gap-1.5">
        <label for="ledger_id" class="text-sm font-medium text-foreground">Party <span class="text-destructive-text">*</span></label>
        @include('components.add-new', ['route' => 'ledgers.create', 'title' => 'Add new ledger'])
      </div>
      <select id="ledger_id" name="ledger_id" required class="mt-1.5 h-10 w-full rounded-lg border border-input bg-background px-3 text-sm">
      <option value="">Select Party</option>
        @foreach($parties as $option)
          <option value="{{ $option->id }}" @selected(old('ledger_id', $entry?->ledger_id) == $option->id)>{{ $option->name }}</option>
        @endforeach
      </select>
      <p class="mt-1 text-xs text-muted-foreground">Who the material goes to. Ledgers under {{ implode(' / ', $voucher['party']) }}.</p>
      @error('ledger_id')
        <p class="mt-1 text-sm text-destructive-text">{{ $message }}</p>
      @enderror
    </div>

    {{-- Optional. Filled by the script once a Party is picked: the party's open Sales Orders with material
         left to send (openSalesOrders in the controller). Picking one fills the Items with what is left
         of each line; a party with just one order gets it picked straight away, like Material Inward's PO.
         data-value: the saved / sent back order, picked again once the list is made --}}
    <div>
      <label for="sales_order_id" class="block text-sm font-medium text-foreground">Sales Order</label>
      <select id="sales_order_id" name="sales_order_id" data-value="{{ $selectedOrder }}" class="mt-1.5 h-10 w-full rounded-lg border border-input bg-background px-3 text-sm">
        <option value="">None (without SO)</option>
      </select>
      <p id="sales_order_note" class="mt-1 text-xs text-muted-foreground">Pick the party to see its pending sales orders.</p>
      @error('sales_order_id')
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

    <!-- Items: one row per item -->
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
              <th class="px-2 py-2 text-start font-semibold">Specification</th>
              <th class="px-2 py-2 text-start font-semibold">Remark</th>
              <th class="px-2 py-2 text-start font-semibold">
                <span class="flex items-center gap-1.5">
                  From Godown <span class="text-destructive-text">*</span>
                  @include('components.add-new', ['route' => 'godowns.create', 'title' => 'Add new godown'])
                </span>
              </th>
              <th class="px-2 py-2 text-start font-semibold">Quantity <span class="text-destructive-text">*</span></th>
              <th class="px-2 py-2 text-start font-semibold">Rate</th>
              <th class="px-2 py-2 text-end font-semibold">Value</th>
              <th class="px-2 py-2"></th>
            </tr>
          </thead>

          {{-- data-draft-list / data-draft-template (layouts/app): rows added here come back after a page reload --}}
          <tbody data-line-list data-draft-list="lines" data-draft-template="line-template">
            @foreach($lines as $i => $row)
              @include('stock-voucher.line-row', ['i' => $i, 'row' => $row, 'so' => true])
            @endforeach
          </tbody>

          <!-- Total value of all rows (quantities are in different units, so they are not added up) -->
          <tfoot class="border-t border-border font-medium text-foreground">
            <tr>
              <td class="px-2 py-3" colspan="5"></td>
              <td class="px-2 py-3 text-end">Total</td>
              <td class="px-2 py-3 text-end" data-total-value>0.00</td>
              <td class="px-2 py-3"></td>
            </tr>
          </tfoot>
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
        @include('stock-voucher.line-row', ['i' => '__INDEX__', 'row' => [], 'so' => true])
      </template>
    </div>

    <div class="col-2">
      <label for="narration" class="block text-sm font-medium text-foreground">Narration</label>
      <textarea
        id="narration"
        name="narration"
        rows="2"
        maxlength="1000"
        placeholder="e.g. Sent against SO-12"
        class="mt-1.5 w-full rounded-lg border border-input bg-background px-3 py-2 text-sm outline-none focus:border-ring focus:ring-1 focus:ring-ring/20">{{ old('narration', $entry?->narration) }}</textarea>
      @error('narration')
        <p class="mt-1 text-sm text-destructive-text">{{ $message }}</p>
      @enderror
    </div>

    @include('components.documents-field', ['documents' => $entry?->documents, 'route' => $type . '.document'])

    <!-- Shown on Submit when something is missing (checked on screen before sending) -->
    <p id="outward-message" class="col-full text-sm text-destructive-text" hidden></p>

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

  // Item rows: + Add / Remove a row, each row's unit, stock and Value, the Total, and the Sales Order
  (function() {
    var list = document.querySelector("[data-line-list]");
    var template = document.getElementById("line-template");

    // Number with exactly 2 digits after the point, e.g. 1500 -> "1,500.00"
    function money(number) {
      return number.toLocaleString("en-IN", { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }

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

    function stockOf(row) {
      var item = row.querySelector("[data-line-item]").value;
      var godown = row.querySelector('select[name$="[godown_id]"]').value;
      if (!item || !godown) return null;
      return Number((stock[item] || {})[godown] || 0);
    }

    // Under the godown: "In stock: 25 Pcs", red when the rows take out more than that.
    // Rows of the same item and godown are added up.
    function showStock() {
      var used = {};
      var rows = list.querySelectorAll("[data-line-row]");

      rows.forEach(function(row) {
        var item = row.querySelector("[data-line-item]").value;
        var godown = row.querySelector('select[name$="[godown_id]"]').value;
        var key = item + "-" + godown;
        used[key] = (used[key] || 0) + (parseFloat(row.querySelector("[data-line-quantity]").value) || 0);
      });

      rows.forEach(function(row) {
        var godownSelect = row.querySelector('select[name$="[godown_id]"]');
        var note = row.querySelector("[data-line-stock]");

        // line-row is shared with Material Inward, so the note is added here
        if (!note) {
          note = document.createElement("p");
          note.setAttribute("data-line-stock", "");
          note.className = "mt-1 text-xs";
          godownSelect.insertAdjacentElement("afterend", note);
        }

        var available = stockOf(row);
        if (available === null) {
          note.textContent = "";
          row.dataset.short = "";
          return;
        }

        var itemOption = row.querySelector("[data-line-item]").selectedOptions[0];
        var decimals = Number(itemOption.dataset.decimals || 0);
        var short = used[row.querySelector("[data-line-item]").value + "-" + godownSelect.value] > available + 0.00001;

        note.textContent = "In stock: " + available.toLocaleString("en-IN", { maximumFractionDigits: decimals }) + " " + itemOption.dataset.symbol;
        note.className = "mt-1 text-xs " + (short || available <= 0 ? "text-destructive-text" : "text-muted-foreground");
        row.dataset.short = short ? "1" : "";
      });
    }

    function updateTotals() {
      var total = 0;
      showStock();

      list.querySelectorAll("[data-line-row]").forEach(function(row) {
        var quantity = parseFloat(row.querySelector("[data-line-quantity]").value) || 0;
        var rate = parseFloat(row.querySelector("[data-line-rate]").value) || 0;
        var value = Math.round(quantity * rate * 100) / 100;

        row.querySelector("[data-line-value]").textContent = money(value);
        total += value;
      });

      document.querySelector("[data-total-value]").textContent = money(total);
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
      updateTotals();
    });

    list.addEventListener("click", function(e) {
      if (!e.target.closest("[data-remove-line]")) return;
      e.target.closest("[data-line-row]").remove();
      updateTotals();
    });

    // ===== Sales Order: the Party and one row per line with what is left to send =====
    var salesOrders = @json($salesOrders);
    var orderSelect = document.getElementById("sales_order_id");
    var partySelect = document.getElementById("ledger_id");

    function pickedOrder() {
      return salesOrders.filter(function(o) { return String(o.id) === orderSelect.value; })[0] || null;
    }

    function orderLine(id) {
      var order = pickedOrder();
      if (!order || !id) return null;
      return order.lines.filter(function(l) { return String(l.line_id) === String(id); })[0] || null;
    }

    // Under the item: "SO: 40 Box left of 100" for a row from the order
    function showOrderNote(row) {
      var link = row.querySelector("[data-line-so]");
      var note = row.querySelector("[data-line-po-note]");
      var line = orderLine(link.value);

      // Not on the picked order (or none picked): the row is not linked
      if (!line) link.value = "";
      note.textContent = line ? "SO: " + line.pending.toLocaleString("en-IN") + " " + line.unit + " left of " + line.ordered.toLocaleString("en-IN") : "";

      // A row from the order keeps the SO rate: its Rate box can't be typed in (the controller saves the SO rate too)
      var rate = row.querySelector("[data-line-rate]");
      if (line) rate.value = line.rate.toFixed(2);
      rate.readOnly = !!line;
      rate.tabIndex = line ? -1 : 0;
      rate.title = line ? "Rate from the sales order" : "";
      rate.classList.toggle("bg-muted", !!line);
      rate.classList.toggle("cursor-not-allowed", !!line);
      rate.classList.toggle("bg-background", !line);
    }

    var orderNote = document.getElementById("sales_order_note");

    function isEmptyRow(row) {
      return !row.querySelector("[data-line-item]").value
        && !row.querySelector("[data-line-quantity]").value
        && !row.querySelector("[data-line-rate]").value
        && !row.querySelector("[data-line-spec]").value.trim()
        && !row.querySelector("[data-line-remark]").value.trim();
    }

    // Take out the rows that came from an order (and empty ones); keep the rows typed by hand
    function removeOrderRows() {
      list.querySelectorAll("[data-line-row]").forEach(function(row) {
        if (row.querySelector("[data-line-so]").value || isEmptyRow(row)) row.remove();
      });
    }

    // One row per line of the order: item, specification, the quantity left to send, the SO rate
    function fillFromOrder(order) {
      removeOrderRows();

      order.lines.forEach(function(line) {
        var row = addRow(false);
        row.querySelector("[data-line-so]").value = line.line_id;
        row.querySelector("[data-line-item]").value = String(line.item_id);
        row.querySelector("[data-line-spec]").value = line.specification || "";
        applyUnit(row);
        row.querySelector("[data-line-quantity]").value = line.pending;
        showOrderNote(row);
      });
      updateTotals();

      // The quantity is what changes most (less is sent than is left)
      var firstRow = list.querySelector("[data-line-row]");
      if (firstRow) firstRow.querySelector("[data-line-quantity]").focus();
    }

    // The party's orders in the dropdown. selectedId: the one to keep picked (its rows are already there).
    // autoPick: a party with just one order gets it picked and its rows filled
    function loadOrders(selectedId, autoPick) {
      var partyOrders = salesOrders.filter(function(o) { return partySelect.value && String(o.party_id) === partySelect.value; });

      orderSelect.innerHTML = '<option value="">None (without SO)</option>';
      partyOrders.forEach(function(order) {
        orderSelect.add(new Option(order.no + " (" + order.date + ")", order.id));
      });

      if (selectedId && partyOrders.some(function(o) { return String(o.id) === String(selectedId); })) {
        orderSelect.value = String(selectedId);
      }

      orderNote.textContent = !partySelect.value
        ? "Pick the party to see its pending sales orders."
        : partyOrders.length
          ? partyOrders.length + " sales order(s) with material still to send."
          : "No pending sales orders for this party.";

      if (autoPick && partyOrders.length === 1) {
        orderSelect.value = String(partyOrders[0].id);
        fillFromOrder(partyOrders[0]);
      }
    }

    partySelect.addEventListener("change", function() {
      // The old party's order doesn't go with the new party: its rows go too
      if (orderSelect.value) {
        removeOrderRows();
        if (!list.children.length) addRow(false);
        updateTotals();
      }

      loadOrders(null, true);
    });

    orderSelect.addEventListener("change", function() {
      var order = pickedOrder();

      if (order) {
        fillFromOrder(order);
        return;
      }

      // "None": the order's rows go, the rows typed by hand stay
      removeOrderRows();
      if (!list.children.length) addRow(false);
      updateTotals();
    });

    list.addEventListener("change", function(e) {
      var row = e.target.closest("[data-line-row]");

      if (e.target.matches("[data-line-item]")) {
        applyUnit(row);
        // Another item than the order line's: the row is not from the order any more
        var line = orderLine(row.querySelector("[data-line-so]").value);
        if (line && String(line.item_id) !== e.target.value) row.querySelector("[data-line-so]").value = "";
        showOrderNote(row);
      }
      // Item or godown changed: its stock
      updateTotals();
    });

    list.addEventListener("input", updateTotals);

    // Run once on page load too (Edit page, back with an error, a reloaded draft): the order picked
    // before goes back in the dropdown, its rows are already there
    loadOrders(orderSelect.dataset.value || orderSelect.value, false);
    list.querySelectorAll("[data-line-row]").forEach(function(row) {
      applyUnit(row);
      showOrderNote(row);
    });
    updateTotals();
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
    var message = document.getElementById("outward-message");

    form.addEventListener("submit", function(e) {
      var problem = "";
      var filled = 0;

      if (!document.getElementById("date").value) problem = "Please enter the Material Outward Date.";

      form.querySelectorAll("[data-line-row]").forEach(function(row, index) {
        var item = row.querySelector("[data-line-item]").value;
        var godown = row.querySelector('select[name$="[godown_id]"]').value;
        var quantity = parseFloat(row.querySelector("[data-line-quantity]").value) || 0;

        if (!item && !quantity) return;
        filled++;

        if (problem) return;
        if (!item) problem = "Row " + (index + 1) + ": pick the item.";
        else if (!godown) problem = "Row " + (index + 1) + ": pick the godown it goes out from.";
        else if (quantity <= 0) problem = "Row " + (index + 1) + ": enter the quantity.";
        else if (row.dataset.short) problem = "Row " + (index + 1) + ": the godown doesn't have that much stock.";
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
