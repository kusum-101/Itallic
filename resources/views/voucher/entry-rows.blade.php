{{-- Dr / Cr rows of an account voucher (voucher.blade.php: Journal, Receipt, Payment, Contra; also an incoming sale
     saved as one of them). Laid out like Tally: From Account | Dr/Cr | Amount, To Account | Dr/Cr | Amount, then +.
     Dr / Cr is picked on each side (From starts on Cr, To on Dr), so any row can be added: an expense, its GST,
     a TDS, the bank ... The rows go as entries[i][ledger_id|side|amount] (VoucherController::entryRows), and the
     voucher is saved only when the Dr total = the Cr total.

     Needs $voucher, $drLedgers, $crLedgers, $allLedgers (every ledger, with ->balance), and $startRows:
     the rows the form starts with, [['ledger_id' => .., 'side' => 'Dr', 'amount' => ..], ...]. --}}
@php
  // One list for both sides: the type's own groups first (e.g. Payment: Bank / Cash, then creditors /
  // expenses), then every other ledger. A ledger is listed once.
  $listed = collect();
  $optionGroups = [];
  foreach ([['groups' => $voucher['cr'], 'ledgers' => $crLedgers], ['groups' => $voucher['dr'], 'ledgers' => $drLedgers]] as $own) {
    if (!$own['groups']) continue;
    $ledgers = $own['ledgers']->reject(fn ($ledger) => $listed->contains((string) $ledger->id));
    if ($ledgers->isNotEmpty()) {
      $optionGroups[] = ['label' => implode(' / ', $own['groups']), 'ledgers' => $ledgers];
      $listed = $listed->merge($ledgers->map(fn ($ledger) => (string) $ledger->id));
    }
  }
  $others = $allLedgers->reject(fn ($ledger) => $listed->contains((string) $ledger->id));
  if ($others->isNotEmpty()) {
    $optionGroups[] = ['label' => $optionGroups ? 'Other ledgers' : null, 'ledgers' => $others];
  }

  // Which side each list is for, so the form can tell whether the main Debit / Credit ledger is there
  $sideIds = ['Dr' => $drLedgers->pluck('id')->map(fn ($id) => (string) $id)->values(), 'Cr' => $crLedgers->pluck('id')->map(fn ($id) => (string) $id)->values()];
@endphp

<div id="entry-rows" class="col-full pv-entry"
  data-side-ids='@json($sideIds)'
  data-dr-groups="{{ implode(' / ', $voucher['dr']) }}"
  data-cr-groups="{{ implode(' / ', $voucher['cr']) }}"
  data-start='@json(array_values($startRows))'>

  <div class="pv-entry-bar">
    @foreach(['from' => ['label' => 'From Account', 'side' => 'Cr'], 'to' => ['label' => 'To Account', 'side' => 'Dr']] as $half => $info)
    <div>
      <div class="flex items-center gap-1.5">
        <label for="entry_{{ $half }}_ledger" class="block text-sm font-medium text-foreground">{{ $info['label'] }} <span class="text-destructive-text">*</span></label>
        {{-- Opens Add Ledger in a new tab, so this half-filled voucher is not lost --}}
        @include('components.add-new', ['route' => 'ledgers.create', 'title' => 'Add new ledger'])
      </div>
      <div class="mt-1.5 flex gap-2">
        <select id="entry_{{ $half }}_ledger" data-half-ledger="{{ $half }}" class="h-10 min-w-0 flex-1 rounded-lg border border-input bg-background px-3 text-sm">
          <option value="">Select ledger</option>
          @foreach($optionGroups as $group)
            @if($group['label'])<optgroup label="{{ $group['label'] }}">@endif
            @foreach($group['ledgers'] as $option)
              <option value="{{ $option->id }}" data-balance="{{ $option->balance ?? '' }}">{{ $option->name }}</option>
            @endforeach
            @if($group['label'])</optgroup>@endif
          @endforeach
        </select>
        <select data-half-side="{{ $half }}" aria-label="{{ $info['label'] }} Dr / Cr" class="h-10 w-20 shrink-0 rounded-lg border border-input bg-background px-2 text-sm font-medium">
          <option value="Dr" @selected($info['side'] == 'Dr')>DR</option>
          <option value="Cr" @selected($info['side'] == 'Cr')>CR</option>
        </select>
        <input type="number" data-half-amount="{{ $half }}" min="0" step="0.01" placeholder="Amount" aria-label="{{ $info['label'] }} amount" class="h-10 w-36 shrink-0 rounded-lg border border-input bg-background px-3 text-end text-sm outline-none focus:border-ring focus:ring-1 focus:ring-ring/20">
        {{-- At the end of To Account: adds the row(s) (a tick while a row is being changed) --}}
        @if($half == 'to')
          <button type="button" data-entry-add class="pv-add" title="Add row" aria-label="Add row">
            <svg data-icon-add xmlns="http://www.w3.org/2000/svg" class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14"/><path d="M12 5v14"/></svg>
            <svg data-icon-update hidden xmlns="http://www.w3.org/2000/svg" class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6 9 17l-5-5"/></svg>
          </button>
        @endif
      </div>
      {{-- The picked ledger's current balance --}}
      <p class="mt-1 text-xs text-muted-foreground" data-half-balance="{{ $half }}"></p>
    </div>
    @endforeach
  </div>

  <div class="pv-entry-actions">
    <p data-entry-error class="text-sm text-destructive-text" hidden></p>
    <button type="button" data-entry-cancel class="rounded-lg border border-input px-4 py-2 text-sm font-medium text-foreground transition-colors hover:bg-accent" hidden>Cancel edit</button>
  </div>
  @error('entries')
    <p class="mt-1 text-sm text-destructive-text">{{ $message }}</p>
  @enderror
  @error('entries.*')
    <p class="mt-1 text-sm text-destructive-text">{{ $message }}</p>
  @enderror

  <!-- The rows: one ledger each, its amount under Debit or Credit -->
  <div class="pv-table-wrap">
    <table class="pv-table pv-table-rows">
      <thead>
        <tr>
          <th class="pv-col-no">#</th>
          <th>Account</th>
          <th class="pv-col-type">Dr / Cr</th>
          <th class="pv-col-amount">Debit</th>
          <th class="pv-col-amount">Credit</th>
          <th class="pv-col-act">Action</th>
        </tr>
      </thead>
      <tbody data-entry-body></tbody>
      <tfoot>
        <tr>
          <td colspan="3" class="pv-col-amount">Total</td>
          <td class="pv-col-amount" data-entry-total="Dr">0.00</td>
          <td class="pv-col-amount" data-entry-total="Cr">0.00</td>
          <td></td>
        </tr>
      </tfoot>
    </table>
  </div>

  {{-- Sent: one set of hidden fields per row (filled by the script), and the main Debit / Credit ledger --}}
  <div data-entry-inputs></div>
  <input type="hidden" id="dr_ledger_id" name="dr_ledger_id" value="">
  <input type="hidden" id="cr_ledger_id" name="cr_ledger_id" value="">
</div>

@push('scripts')
<script>
  // Dr / Cr rows: pick a ledger, Dr / Cr and an amount on either side (or both), Enter or + adds them as rows.
  // Edit loads a row back into From Account, the bin removes it. The rows go as entries[i][...], the first
  // Dr / Cr row of the type's own groups is the main Debit / Credit ledger, and the Dr total is the Amount.
  (function() {
    var card = document.getElementById("entry-rows");
    var form = card.closest("form");
    var amountInput = document.getElementById("amount");
    var body = card.querySelector("[data-entry-body]");
    var inputs = card.querySelector("[data-entry-inputs]");
    var error = card.querySelector("[data-entry-error]");
    var addButton = card.querySelector("[data-entry-add]");
    var cancelButton = card.querySelector("[data-entry-cancel]");
    var sideIds = JSON.parse(card.dataset.sideIds);
    var halves = ["from", "to"];
    var defaults = { from: "Cr", to: "Dr" };
    var bar = {};
    var rows = [];
    var editing = -1;

    // Kept in this tab, so a reload (F5) keeps the rows too (the rest of the form has its own draft)
    var draftKey = "rows-" + location.pathname + location.search + "-{{ session('company_id') }}";

    halves.forEach(function(half) {
      bar[half] = {
        ledger: card.querySelector('[data-half-ledger="' + half + '"]'),
        side: card.querySelector('[data-half-side="' + half + '"]'),
        amount: card.querySelector('[data-half-amount="' + half + '"]'),
        balance: card.querySelector('[data-half-balance="' + half + '"]'),
      };
    });

    function money(value) {
      return (value || 0).toLocaleString("en-IN", { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }

    function round(value) {
      return Math.round(value * 100) / 100;
    }

    function ledgerName(id) {
      var option = bar.from.ledger.querySelector('option[value="' + id + '"]');
      return option ? option.text : "";
    }

    function total(side) {
      return round(rows.reduce(function(sum, row) { return sum + (row.side === side ? row.amount : 0); }, 0));
    }

    function showError(text) {
      error.textContent = text || "";
      error.hidden = !text;
    }

    function showBalance(half) {
      var select = bar[half].ledger;
      var option = select.value ? select.options[select.selectedIndex] : null;
      bar[half].balance.textContent = option && option.dataset.balance ? "Balance: " + option.dataset.balance : "";
    }

    // Empty amount boxes: what is still needed so Dr = Cr, on the box whose side is short
    function suggest() {
      if (editing !== -1) return;
      var dr = total("Dr"), cr = total("Cr");

      halves.forEach(function(half) {
        var input = bar[half].amount;
        if (input.value && input.dataset.suggested !== "1") return;
        var side = bar[half].side.value;
        var need = side === "Dr" ? cr - dr : dr - cr;
        input.value = need > 0 ? round(need).toFixed(2) : "";
        input.dataset.suggested = "1";
      });
    }

    function setAddMode(updating) {
      var label = updating ? "Update row" : "Add row";
      addButton.title = label;
      addButton.setAttribute("aria-label", label);
      // SVG elements have no .hidden property, so the attribute is set
      addButton.querySelector("[data-icon-add]").toggleAttribute("hidden", updating);
      addButton.querySelector("[data-icon-update]").toggleAttribute("hidden", !updating);
    }

    function clearBar() {
      halves.forEach(function(half) {
        bar[half].ledger.value = "";
        bar[half].side.value = defaults[half];
        bar[half].amount.value = "";
        bar[half].amount.dataset.suggested = "1";
        showBalance(half);
      });
      bar.to.ledger.disabled = bar.to.side.disabled = bar.to.amount.disabled = false;
      editing = -1;
      setAddMode(false);
      cancelButton.hidden = true;
    }

    function add() {
      var picked = [];
      var problem = "";

      halves.forEach(function(half) {
        var id = bar[half].ledger.value;
        var amount = round(parseFloat(bar[half].amount.value) || 0);

        if (id && amount > 0) {
          picked.push({ ledger_id: id, name: ledgerName(id), side: bar[half].side.value, amount: amount });
        } else if (id && !problem) {
          problem = "Enter the amount of " + ledgerName(id) + ".";
        } else if (!id && amount > 0 && bar[half].amount.dataset.suggested !== "1" && !problem) {
          problem = "Pick the " + (half === "from" ? "From" : "To") + " Account.";
        }
      });

      if (!problem && !picked.length) problem = "Pick a ledger and enter its amount.";
      if (!problem && picked.length === 2 && picked[0].ledger_id === picked[1].ledger_id) problem = "From and To Account can't be the same ledger.";

      // One ledger can't be on both sides of the voucher
      if (!problem) {
        picked.some(function(row) {
          var clash = rows.some(function(old, index) {
            return index !== editing && old.ledger_id === row.ledger_id && old.side !== row.side;
          });
          if (clash) problem = row.name + " is already on the other side.";
          return clash;
        });
      }

      if (problem) {
        showError(problem);
        return;
      }

      showError("");
      if (editing === -1) {
        rows.push.apply(rows, picked);
      } else {
        rows[editing] = picked[0];
      }

      clearBar();
      render();
      bar.from.ledger.focus();
    }

    // A row back in From Account (To Account waits until it is updated)
    function edit(index) {
      var row = rows[index];
      clearBar();
      editing = index;
      bar.from.ledger.value = row.ledger_id;
      bar.from.side.value = row.side;
      bar.from.amount.value = row.amount.toFixed(2);
      bar.from.amount.dataset.suggested = "0";
      bar.to.ledger.disabled = bar.to.side.disabled = bar.to.amount.disabled = true;
      bar.to.amount.value = "";
      showBalance("from");
      setAddMode(true);
      cancelButton.hidden = false;
      showError("");
      render();
      bar.from.ledger.focus();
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

    function hidden(name, value) {
      var input = document.createElement("input");
      input.type = "hidden";
      input.name = name;
      input.value = value;
      inputs.appendChild(input);
    }

    // The first row of a side whose ledger is in the type's own groups ("" when there is none)
    function mainLedger(side) {
      var found = rows.filter(function(row) { return row.side === side && sideIds[side].indexOf(String(row.ledger_id)) !== -1; })[0];
      return found ? found.ledger_id : "";
    }

    function render() {
      body.innerHTML = "";

      if (!rows.length) {
        var empty = document.createElement("tr");
        var td = cell("No rows yet. Pick the From / To Account, Dr / Cr and amount above, then press Enter or +.", "pv-empty");
        td.colSpan = 6;
        empty.appendChild(td);
        body.appendChild(empty);
      }

      rows.forEach(function(row, index) {
        var tr = document.createElement("tr");
        if (index === editing) tr.className = "pv-editing";
        tr.appendChild(cell(String(index + 1), "pv-col-no"));
        tr.appendChild(cell(row.name));
        tr.appendChild(cell(row.side.toUpperCase(), "pv-col-type"));
        tr.appendChild(cell(row.side === "Dr" ? money(row.amount) : "", "pv-col-amount"));
        tr.appendChild(cell(row.side === "Cr" ? money(row.amount) : "", "pv-col-amount"));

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

      var dr = total("Dr"), cr = total("Cr");
      card.querySelector('[data-entry-total="Dr"]').textContent = money(dr);
      card.querySelector('[data-entry-total="Cr"]').textContent = money(cr);
      card.classList.toggle("pv-unbalanced", rows.length > 0 && dr !== cr);

      sync();
      suggest();
    }

    // The fields sent: every row, the main Debit / Credit ledger, and the Dr total as the Amount
    function sync() {
      inputs.innerHTML = "";
      rows.forEach(function(row, index) {
        hidden("entries[" + index + "][ledger_id]", row.ledger_id);
        hidden("entries[" + index + "][side]", row.side);
        hidden("entries[" + index + "][amount]", row.amount.toFixed(2));
      });

      document.getElementById("dr_ledger_id").value = mainLedger("Dr");
      document.getElementById("cr_ledger_id").value = mainLedger("Cr");

      var dr = total("Dr");
      amountInput.value = dr ? dr.toFixed(2) : "";
      amountInput.dispatchEvent(new Event("input"));

      try {
        sessionStorage.setItem(draftKey, JSON.stringify(rows));
      } catch (e) {}
    }

    // Before saving: a balanced voucher with a Debit and a Credit ledger of the type's own groups
    form.addEventListener("submit", function(e) {
      var dr = total("Dr"), cr = total("Cr");
      var problem = "";

      if (!dr || !cr) {
        problem = "Add at least one Debit and one Credit row.";
      } else if (dr !== cr) {
        problem = "Debit total (" + money(dr) + ") and Credit total (" + money(cr) + ") must be the same.";
      } else if (!mainLedger("Dr")) {
        problem = "Add a Debit row with a ledger under " + card.dataset.drGroups + ".";
      } else if (!mainLedger("Cr")) {
        problem = "Add a Credit row with a ledger under " + card.dataset.crGroups + ".";
      }

      if (problem) {
        e.preventDefault();
        // The other submit handlers would lock the Submit button
        e.stopImmediatePropagation();
        showError(problem);
        card.scrollIntoView({ behavior: "smooth", block: "center" });
        return;
      }

      try {
        sessionStorage.removeItem(draftKey);
      } catch (e) {}
    });

    halves.forEach(function(half) {
      bar[half].ledger.addEventListener("change", function() {
        showBalance(half);
        showError("");
      });
      bar[half].side.addEventListener("change", function() {
        bar[half].amount.dataset.suggested = bar[half].amount.value ? bar[half].amount.dataset.suggested : "1";
        suggest();
      });
      bar[half].amount.addEventListener("input", function() {
        this.dataset.suggested = "0";
        showError("");
        // Typed in one box: the other (not typed in) gets the same amount, so one + makes a balanced pair
        var other = bar[half === "from" ? "to" : "from"].amount;
        if (editing === -1 && other.dataset.suggested === "1" && bar.from.side.value !== bar.to.side.value) {
          other.value = this.value;
        }
      });
      // Enter in an amount box adds the row(s)
      bar[half].amount.addEventListener("keydown", function(e) {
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

    // Starting rows: after a reload this tab's own, else the saved voucher's (Edit), the form sent back
    // with an error, or an incoming sale's
    var start = JSON.parse(card.dataset.start || "[]");
    try {
      var reloaded = performance.getEntriesByType("navigation")[0];
      var kept = reloaded && reloaded.type === "reload" ? JSON.parse(sessionStorage.getItem(draftKey) || "null") : null;
      if (kept) start = kept;
    } catch (e) {}

    start.forEach(function(row) {
      var amount = round(parseFloat(row.amount) || 0);
      if (!row.ledger_id || !amount || (row.side !== "Dr" && row.side !== "Cr")) return;
      rows.push({ ledger_id: String(row.ledger_id), name: ledgerName(row.ledger_id) || row.name || "", side: row.side, amount: amount });
    });

    clearBar();
    render();
  })();
</script>
@endpush
