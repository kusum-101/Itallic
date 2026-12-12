{{-- Script of voucher/material-inward-box, inside entry-voucher's <script> (only when the box is on the page).
     The box shows while a row on its side (data-side, Payment: Cr) has one of its ledgers (data-ledger-ids:
     Cash and the Wallets): the Dr / Cr rows script fires "entry-rows-change" on #accounting-entry each time
     the rows change. The "add the material" Party starts with that Cash / Wallet ledger.
     Yes shows the Material Inward No list (picking one shows its items), No the material form.
     Which part (Yes / No) shows is done by CSS in the box, straight from the checked radio; the script
     refreshes the summary and totals, also after the browser puts a radio back on reload (no event fired). --}}
(function() {
  var box = document.getElementById("material-inward-box");
  if (!box) return;

  var card = document.getElementById("accounting-entry");
  var form = document.getElementById("voucher-form");
  var ledgerIds = (box.dataset.ledgerIds || "").split(",").filter(Boolean);
  var boxSide = box.dataset.side || "Cr";
  var partySelect = document.getElementById("inward_ledger_id");
  // The Party the script filled in itself (changed by hand: left alone)
  var autoParty = "";
  var error = box.querySelector("[data-inward-error]");
  var compare = box.querySelector("[data-inward-compare]");
  var picker = document.getElementById("material_inward_no");
  var summary = box.querySelector("[data-inward-summary]");
  var dataTag = document.getElementById("material-inward-data");
  var pickable = dataTag ? JSON.parse(dataTag.textContent || "[]") : [];
  var list = box.querySelector("[data-inward-lines]");
  var from = box.dataset.from || "Cash / a Wallet / a Bank";
  // Purchase (data-same-party): the list shows only the Material Inwards of the supplier picked on Credit
  var sameParty = box.hasAttribute("data-same-party");
  var countText = box.querySelector("[data-inward-count]");
  var template = document.getElementById("inward-line-template");

  function money(value) {
    return (value || 0).toLocaleString("en-IN", { minimumFractionDigits: 2, maximumFractionDigits: 2 });
  }

  function show(el, visible) {
    if (!el) return;
    el.hidden = !visible;
    el.style.display = visible ? "" : "none";
  }

  function mode() {
    var checked = box.querySelector("[data-inward-mode]:checked");
    return checked ? checked.value : "";
  }

  // The rows on the box's side with its ledgers (Credit rows of Cash / a Wallet): [{ledger, amount}]
  function boxRows() {
    var found = [];
    card.querySelectorAll('[data-entry-inputs] input[name$="[ledger_id]"]').forEach(function(input) {
      var prefix = input.name.replace("[ledger_id]", "");
      var side = form.querySelector('[name="' + prefix + '[side]"]');
      var amount = form.querySelector('[name="' + prefix + '[amount]"]');
      if (side && side.value === boxSide && ledgerIds.indexOf(input.value) !== -1) {
        found.push({ ledger: input.value, amount: parseFloat(amount.value) || 0 });
      }
    });
    return found;
  }

  // What is paid from Cash / the Wallets on this voucher
  function purchaseTotal() {
    var total = boxRows().reduce(function(sum, row) { return sum + row.amount; }, 0);
    return Math.round(total * 100) / 100;
  }

  // "Add the material": the Party starts with the Cash / Wallet the payment is made from
  function fillParty() {
    if (!partySelect) return;
    var rows = boxRows();
    var ledger = rows.length ? rows[0].ledger : barLedger();
    if (partySelect.value && partySelect.value !== autoParty) return;
    if (ledger && partySelect.querySelector('option[value="' + ledger + '"]')) {
      partySelect.value = ledger;
      autoParty = ledger;
    }
  }

  // The voucher's Challan / Bill No takes the material's: the picked Material Inward's (Yes) or the one typed
  // in the box (No). Typed by hand in Challan / Bill No: left alone
  var billInput = document.getElementById("bill_no");
  var challanInput = document.getElementById("inward_reference_no");
  var autoBill = null;
  function fillBill() {
    if (!billInput) return;
    var challan = mode() === "existing" ? (picked() || {}).reference || ""
      : mode() === "new" && challanInput ? challanInput.value.trim() : "";
    if (billInput.value && billInput.value !== autoBill) return;
    billInput.value = challan;
    autoBill = challan;
  }

  // Same party only (Purchase): the list is made again with just the Material Inwards of the supplier(s) on a
  // Credit row or picked in the Credit Account box; other suppliers' are not in it at all. The picked one stays
  // if it is still in the list. Then the count under the list.
  var listKey = null;
  function filterList() {
    if (!picker) return;
    var parties = boxRows().map(function(row) { return String(row.ledger); });
    if (barLedger()) parties.push(String(barLedger()));

    var shown = pickable.filter(function(min) {
      return !sameParty || parties.indexOf(min.partyId) !== -1;
    });

    // Same list as now: leave the dropdown alone (keeps the browser's keyboard / focus state)
    var key = shown.map(function(min) { return min.no; }).join("|");
    if (key !== listKey) {
      listKey = key;
      var keep = picker.value;
      picker.innerHTML = "";
      picker.appendChild(new Option("Select Material Inward No", ""));
      shown.forEach(function(min) {
        picker.appendChild(new Option(min.no + " · " + min.date + " · " + min.party + " · ₹" + money(min.value), min.no));
      });
      picker.value = shown.some(function(min) { return min.no === keep; }) ? keep : "";
    }

    if (countText) {
      countText.textContent = shown.length
        ? shown.length + " Material Inward(s) of " + from + " not booked yet. Pick one: its items show below."
        : "No Material Inward of " + (sameParty ? "this supplier" : from) + " is waiting to be booked. Choose \"No\".";
    }
  }

  // The Material Inward picked in the list (null: none)
  function picked() {
    if (!picker || !picker.value) return null;
    return pickable.find(function(min) { return min.no === picker.value; }) || null;
  }

  function cell(text, className) {
    var td = document.createElement("td");
    td.className = "px-3 py-2 " + (className || "");
    td.textContent = text;
    return td;
  }

  // Under the list: the picked Material Inward's details and every item row
  function showSummary() {
    if (!summary) return;
    var min = picked();
    show(summary, !!min);
    if (!min) return;

    var head = summary.querySelector("[data-inward-summary-head]");
    head.innerHTML = "";
    var strong = document.createElement("strong");
    strong.textContent = min.no;
    head.append(strong, " · " + min.date + " · Party: " + min.party
      + (min.reference ? " · Challan / Bill No: " + min.reference : "")
      + (min.vehicle ? " · Vehicle: " + min.vehicle : "") + " ");
    var link = document.createElement("a");
    link.href = min.url;
    link.target = "_blank";
    link.className = "text-primary-text underline";
    link.textContent = "View";
    head.appendChild(link);

    var rows = summary.querySelector("[data-inward-summary-rows]");
    rows.innerHTML = "";
    min.lines.forEach(function(line) {
      var tr = document.createElement("tr");
      tr.append(
        cell(line.item, "font-medium text-foreground"),
        cell(line.spec || "-", "text-muted-foreground"),
        cell(line.godown, "text-muted-foreground"),
        cell(line.quantity, "whitespace-nowrap text-end"),
        cell(money(line.rate), "text-end text-muted-foreground"),
        cell(money(line.value), "text-end")
      );
      rows.appendChild(tr);
    });
    summary.querySelector("[data-inward-summary-total]").textContent = money(min.value);
  }

  function materialTotal() {
    if (mode() === "existing") {
      var min = picked();
      return min ? min.value : null;
    }
    if (mode() === "new" && list) {
      var total = 0;
      list.querySelectorAll("[data-line-row]").forEach(function(row) {
        total += Math.round((parseFloat(row.querySelector("[data-line-quantity]").value) || 0) * (parseFloat(row.querySelector("[data-line-rate]").value) || 0) * 100) / 100;
      });
      return Math.round(total * 100) / 100;
    }
    return null;
  }

  function showCompare() {
    var material = materialTotal();
    var purchase = purchaseTotal();
    // Only once there is material to compare (a Material Inward picked, or an item with a value typed)
    if (!material) {
      compare.textContent = "";
      return;
    }
    compare.textContent = "Material value ₹" + money(material) + " · " + from + " (Credit) ₹" + money(purchase)
      + (material !== purchase ? " (not the same: check the amounts)" : "");
    compare.style.color = material !== purchase ? "#d97706" : "";
  }

  // The Cash / Wallet picked in the side's Account box above the rows (before + Add), "" if none
  var barSelect = document.getElementById("entry_" + boxSide.toLowerCase() + "_ledger");
  function barLedger() {
    return barSelect && ledgerIds.indexOf(barSelect.value) !== -1 ? barSelect.value : "";
  }

  // Everything the box shows, from the rows, the radios and the list as they are now:
  // shown as soon as Cash / a Wallet is picked in the Credit Account box, or is on a Credit row
  function refresh() {
    show(box, purchaseTotal() > 0 || !!barLedger());
    // Yes / No part of the checked radio (the box's CSS does the same; this also covers a browser where it doesn't)
    box.querySelectorAll("[data-inward-part]").forEach(function(part) {
      part.style.display = part.dataset.inwardPart === mode() ? "block" : "none";
    });
    filterList();
    fillParty();
    showSummary();
    showCompare();
    if (!box.hidden) fillBill();
  }

  // ----- Item rows (No: add the material now) -----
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

  function updateTotals() {
    var total = 0;
    list.querySelectorAll("[data-line-row]").forEach(function(row) {
      var value = Math.round((parseFloat(row.querySelector("[data-line-quantity]").value) || 0) * (parseFloat(row.querySelector("[data-line-rate]").value) || 0) * 100) / 100;
      row.querySelector("[data-line-value]").textContent = money(value);
      total += value;
    });
    box.querySelector("[data-inward-total]").textContent = money(total);
    showCompare();
  }

  if (list) {
    box.querySelector("[data-inward-add-line]").addEventListener("click", function() {
      var index = list.children.length;
      while (form.querySelector('[name="lines[' + index + '][quantity]"]')) index++;
      list.insertAdjacentHTML("beforeend", template.innerHTML.replace(/__INDEX__/g, index));
      applyUnit(list.lastElementChild);
      list.lastElementChild.querySelector("[data-line-item]").focus();
    });

    list.addEventListener("click", function(e) {
      if (!e.target.closest("[data-remove-line]")) return;
      e.target.closest("[data-line-row]").remove();
      updateTotals();
    });

    list.addEventListener("change", function(e) {
      if (e.target.matches("[data-line-item]")) applyUnit(e.target.closest("[data-line-row]"));
    });

    list.addEventListener("input", updateTotals);
    list.querySelectorAll("[data-line-row]").forEach(applyUnit);
    updateTotals();
  }

  // Yes / No: on change and on click (a radio put back by the browser fires no change)
  box.querySelectorAll("[data-inward-mode]").forEach(function(radio) {
    ["change", "click", "input"].forEach(function(type) {
      radio.addEventListener(type, function() {
        error.hidden = true;
        refresh();
      });
    });
  });

  if (picker) {
    picker.addEventListener("change", function() {
      error.hidden = true;
      refresh();
    });
  }

  if (challanInput) challanInput.addEventListener("input", fillBill);
  card.addEventListener("entry-rows-change", refresh);
  if (barSelect) barSelect.addEventListener("change", refresh);
  // Back / reload: the browser may put the radios and the list back after this script ran
  window.addEventListener("pageshow", refresh);
  window.addEventListener("load", refresh);

  // Before saving: with a Purchase row, Yes / No has to be answered (and a Material Inward picked for Yes)
  form.addEventListener("submit", function(e) {
    refresh();
    // Asked only when a saved Credit row is Cash / a Wallet (as on the server)
    if (!(purchaseTotal() > 0)) return;

    var problem = "";
    if (!mode()) {
      problem = "Say whether the material came in on a Material Inward.";
    } else if (mode() === "existing" && !picked()) {
      problem = "Pick the Material Inward No.";
    } else if (mode() === "new" && !document.getElementById("inward_ledger_id").value) {
      problem = "Pick the party the material came from.";
    }

    if (problem) {
      e.preventDefault();
      // The other submit handler (form-scripts) would lock the Submit button
      e.stopImmediatePropagation();
      error.textContent = problem;
      error.hidden = false;
      error.style.display = "";
      box.scrollIntoView({ behavior: "smooth", block: "center" });
    }
  });

  refresh();
})();
