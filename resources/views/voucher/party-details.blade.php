{{--
  Customer / supplier section of the voucher form (types with a 'party' side in VoucherController::TYPES: Sales, Purchase).
  Shown once the party is picked: Billing Address + GSTIN | Place of Supply | Shipping Address.
  Purchase (party on the Credit side) works like a purchase register: the supplier's address,
  "Dispatch From" (the supplier's address the goods come from), and Place of Supply = this company's
  state unless another one is picked. Tax: CGST + SGST when the supplier is in the place of supply's state, else IGST.
  Needs: $voucher, $entry, $partyDetails, $states, $companyStateId (VoucherController::partyView).
  The addresses are only shown here; on save the controller reads them again from the
  party's ledger (partyFields) and keeps them on the voucher as text.
--}}
@php
  $partyColumn = $voucher['party'] . '_ledger_id';
  // customer (Sales, Quotation) / supplier (Purchase)
  $partyWord = strtolower($voucher['party_label'] ?? 'Customer');
  $isPurchase = $voucher['party'] == 'cr';
@endphp

<div
  id="party-details"
  class="col-full party-details hidden"
  data-party-select="{{ $partyColumn }}"
  data-company-state="{{ $companyStateId }}"
  data-mode="{{ $isPurchase ? 'purchase' : 'sales' }}"
  {{-- Edit page: what is saved on the voucher, for when it isn't one of the ledger's addresses any more --}}
  data-saved-party="{{ $entry?->$partyColumn }}"
  data-saved-shipping="{{ $entry?->shipping_address }}"
  data-saved-state="{{ $entry?->place_of_supply_id }}"
  data-edit-url="{{ route('ledgers.edit', '__ID__') }}">

  <!-- Billing Address and GSTIN of the customer / supplier -->
  <div>
    <p class="block text-sm font-medium text-foreground">{{ $isPurchase ? 'Supplier Address' : 'Billing Address' }}</p>
    <div class="party-card mt-1.5">
      <p data-billing-text class="text-sm text-muted-foreground"></p>
      <p class="mt-1 text-sm font-medium text-foreground">GSTIN: <span data-gst-text></span></p>
    </div>
  </div>

  <!-- Place of Supply: Sales = the shipping address's state, Purchase = this company's state, unless another one is picked -->
  <div>
    <label for="place_of_supply_id" class="block text-sm font-medium text-foreground">Place of Supply</label>
    <select id="place_of_supply_id" name="place_of_supply_id" class="mt-1.5 h-10 w-full rounded-lg border border-input bg-background px-3 text-sm">
      <option value="" data-auto-option>{{ $isPurchase ? "Your company's state" : 'As per shipping address' }}</option>
      @foreach($states as $state)
        <option value="{{ $state->id }}" @selected(old('place_of_supply_id', $entry?->place_of_supply_id) == $state->id)>{{ $state->name }}</option>
      @endforeach
    </select>
    {{-- Same state as the company: CGST + SGST, another state: IGST --}}
    <p data-tax-note class="mt-1 text-xs text-muted-foreground"></p>
    @error('place_of_supply_id')
      <p class="mt-1 text-sm text-destructive-text">{{ $message }}</p>
    @enderror
  </div>

  <!-- Shipping Address: one of the party's shipping addresses (the dropdown shows only when there are more) -->
  <div>
    <div class="flex items-center justify-between gap-2">
      <label for="shipping_address_id" class="block text-sm font-medium text-foreground">{{ $isPurchase ? 'Dispatch From' : 'Shipping Address' }}</label>
      {{-- Opens the party's ledger in a new tab to add / change addresses --}}
      <a data-edit-ledger href="#" target="_blank" title="Change addresses in the {{ $partyWord }}'s ledger" aria-label="Change addresses in the {{ $partyWord }}'s ledger" class="text-muted-foreground hover:text-foreground">
        <svg xmlns="http://www.w3.org/2000/svg" class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21.174 6.812a1 1 0 0 0-3.986-3.987L3.842 16.174a2 2 0 0 0-.5.83l-1.321 4.352a.5.5 0 0 0 .623.622l4.353-1.32a2 2 0 0 0 .83-.497z"/><path d="m15 5 4 4"/></svg>
      </a>
    </div>
    {{-- data-value: the one to pick once the options are made (form back with an error) --}}
    <select id="shipping_address_id" name="shipping_address_id" data-value="{{ old('shipping_address_id') }}" class="mt-1.5 hidden h-10 w-full rounded-lg border border-input bg-background px-3 text-sm"></select>
    <div class="party-card mt-1.5">
      <p data-shipping-text class="text-sm text-muted-foreground"></p>
    </div>
    @error('shipping_address_id')
      <p class="mt-1 text-sm text-destructive-text">{{ $message }}</p>
    @enderror
  </div>
</div>

@push('scripts')
<script>
  // Customer section: fill Billing Address, GSTIN, Shipping Address and Place of Supply
  // from the picked customer (VoucherController::partyView)
  (function() {
    var panel = document.getElementById("party-details");
    var details = @json($partyDetails);
    var partySelect = document.getElementById(panel.dataset.partySelect);
    var placeSelect = document.getElementById("place_of_supply_id");
    var shippingSelect = document.getElementById("shipping_address_id");
    var autoOption = placeSelect.querySelector("[data-auto-option]");
    var billingText = panel.querySelector("[data-billing-text]");
    var gstText = panel.querySelector("[data-gst-text]");
    var shippingText = panel.querySelector("[data-shipping-text]");
    var taxNote = panel.querySelector("[data-tax-note]");
    var editLink = panel.querySelector("[data-edit-ledger]");
    var companyState = panel.dataset.companyState;
    var partyWord = @json($partyWord);
    var isPurchase = panel.dataset.mode === "purchase";

    // State names by id, from the Place of Supply options
    var stateNames = {};
    Array.prototype.forEach.call(placeSelect.options, function(option) {
      if (option.value) stateNames[option.value] = option.text;
    });

    function party() {
      return details[partySelect.value];
    }

    // Edit page, same customer as saved, and the saved shipping address isn't in the ledger any more
    function keepsSaved(current) {
      var saved = panel.dataset.savedShipping;
      return saved && partySelect.value === panel.dataset.savedParty && !current.shipping.some(function(address) {
        return address.text === saved;
      });
    }

    // The shipping address picked now: saved one, picked one, first one, or the billing address
    function shipping(current) {
      if (shippingSelect.value === "saved") {
        return { text: panel.dataset.savedShipping, state_id: panel.dataset.savedState };
      }

      var picked = current.shipping.filter(function(address) {
        return String(address.id) === shippingSelect.value;
      })[0];

      return picked || current.shipping[0] || current.billing;
    }

    // Shipping dropdown: the customer's shipping addresses, value = picked one (if it is there)
    function fillShipping(current, value) {
      shippingSelect.innerHTML = "";

      if (keepsSaved(current)) {
        shippingSelect.add(new Option("Saved on this voucher", "saved"));
      }

      current.shipping.forEach(function(address) {
        shippingSelect.add(new Option(address.text, address.id));
      });

      if (!shippingSelect.options.length) {
        shippingSelect.add(new Option("Same as billing address", ""));
      }

      // The given value, else (edit page) the address that is saved on the voucher
      var saved = panel.dataset.savedShipping;
      var match = current.shipping.filter(function(address) {
        return address.text === saved;
      })[0];

      if (value && Array.prototype.some.call(shippingSelect.options, function(option) { return option.value === value; })) {
        shippingSelect.value = value;
      } else if (match && partySelect.value === panel.dataset.savedParty) {
        shippingSelect.value = String(match.id);
      }

      // A dropdown only when there is something to choose
      shippingSelect.classList.toggle("hidden", shippingSelect.options.length < 2);
    }

    // Shipping address box, and the Place of Supply that goes with it
    function showShipping() {
      var current = party();
      var address = shipping(current);

      shippingText.textContent = address ? address.text : "No address in this " + partyWord + "'s ledger.";

      var addressState = address && address.state_id ? String(address.state_id) : "";

      // Sales: goods go to the customer's shipping address. Purchase: they come to this company
      var autoState = isPurchase ? (companyState || "") : addressState;
      if (isPurchase) {
        autoOption.textContent = autoState ? "Your company's state (" + stateNames[autoState] + ")" : "Select state";
      } else {
        autoOption.textContent = autoState ? "As per shipping address (" + stateNames[autoState] + ")" : "Select state";
      }

      showTax(autoState, addressState);
    }

    // Sales: place of supply in the company's state = CGST + SGST, another state = IGST.
    // Purchase: supplier (dispatch address) in the place of supply's state = CGST + SGST, another state = IGST.
    // data-tax ("intra" / "inter" / "") and the "taxchange" event tell the form's Summary.
    function showTax(autoState, addressState) {
      var place = placeSelect.value || autoState;
      var from = isPurchase ? addressState : companyState;
      var tax = "";

      if (!place || !from) {
        taxNote.textContent = "";
      } else if (place === from) {
        taxNote.textContent = isPurchase ? "Supplier in the same state: CGST + SGST." : "Same state as your company: CGST + SGST.";
        tax = "intra";
      } else {
        taxNote.textContent = isPurchase ? "Supplier in another state: IGST." : "Other state: IGST.";
        tax = "inter";
      }

      panel.dataset.tax = tax;
      panel.dispatchEvent(new Event("taxchange"));
    }

    function show() {
      var current = party();
      panel.classList.toggle("hidden", !current);

      if (!current) {
        panel.dataset.tax = "";
        panel.dispatchEvent(new Event("taxchange"));
        return;
      }

      billingText.textContent = current.billing ? current.billing.text : "No billing address in this " + partyWord + "'s ledger.";
      gstText.textContent = current.gst_no || "Not given (unregistered)";
      editLink.href = panel.dataset.editUrl.replace("__ID__", partySelect.value);
      showShipping();
    }

    // Another customer: their own addresses, and the place of supply follows them again
    partySelect.addEventListener("change", function() {
      if (party()) fillShipping(party(), "");
      placeSelect.value = "";
      show();
    });

    shippingSelect.addEventListener("change", showShipping);

    placeSelect.addEventListener("change", function() {
      showShipping();
    });

    // Page load (edit page, or form back with an error): the customer may already be picked
    if (party()) {
      fillShipping(party(), shippingSelect.dataset.value);

      // A saved place of supply that is just the automatic one shows as the automatic option
      // (Sales: the shipping address's state, Purchase: the company's state)
      var address = shipping(party());
      var autoState = isPurchase ? companyState : (address ? String(address.state_id) : "");
      if (autoState && autoState === placeSelect.value) {
        placeSelect.value = "";
      }
    }

    show();
  })();
</script>
@endpush
