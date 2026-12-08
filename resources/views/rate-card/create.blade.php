@extends('layouts.app')

@section('title', 'Send RFQ')

@php
  // Quantity without trailing zeros: 5.000 -> 5, 2.500 -> 2.5
  $qty = fn ($value) => rtrim(rtrim(number_format($value, 3, '.', ''), '0'), '.');

  // Lines ticked: all of them at first, or what was sent back with an error
  $tickedLines = array_map('intval', old('lines', $quotation ? $quotation->lines->pluck('id')->all() : []));
  $tickedVendors = array_map('intval', old('vendors', []));
  $newVendors = array_values(old('new_vendors', ['']));
  $input = 'h-10 w-full rounded-lg border border-input bg-background px-3 text-sm outline-none focus:border-ring focus:ring-1 focus:ring-ring/20';
@endphp

@section('content')

  {{-- RFQ > Send for Rates (RateCardController::create / store): a quotation's items for the ticked
       vendors and new ones (by name); each vendor gets its own link (copied on the next page, sent on
       WhatsApp etc.) and fills its rates there until the last date. --}}
  <div>
    <div class="flex items-center gap-2">
      @include('components.back', ['url' => route('rate-cards.index')])
      <h1 class="text-xl font-bold tracking-tight text-foreground">Send RFQ</h1>
    </div>
    <p class="mt-0.5 text-sm text-muted-foreground">Pick a quotation (or, without one, type the items you need, e.g. raw material), the items and the vendors. On the next page each vendor gets its own link: copy it and send it (WhatsApp etc.). A vendor can leave an item blank if it doesn't have it.</p>
  </div>

  @if(session('error'))
  <div class="mt-4 rounded-lg border border-border px-4 py-3" style="background: color-mix(in oklch, var(--destructive) 10%, transparent)">
    <p class="text-sm text-destructive-text">{{ session('error') }}</p>
  </div>
  @endif

  <!-- From a quotation, or without one (items typed in, e.g. raw material) -->
  <div class="mt-4 inline-flex rounded-lg border border-input p-1 text-sm font-medium" role="tablist">
    <a href="{{ route('rate-cards.create') }}" role="tab" aria-selected="{{ $manual ? 'false' : 'true' }}"
      class="rounded-md px-4 py-1.5 transition-colors {{ $manual ? 'text-muted-foreground hover:bg-accent' : 'bg-primary text-primary-foreground' }}">
      From Quotation
    </a>
    <a href="{{ route('rate-cards.create', ['manual' => 1]) }}" role="tab" aria-selected="{{ $manual ? 'true' : 'false' }}"
      class="rounded-md px-4 py-1.5 transition-colors {{ $manual ? 'bg-primary text-primary-foreground' : 'text-muted-foreground hover:bg-accent' }}">
      Without Quotation
    </a>
  </div>

  @unless($manual)
  <!-- 1. Quotation: picking one reloads the page with its items -->
  <form action="{{ route('rate-cards.create') }}" method="GET" class="mt-4 form-card">
    <div class="form-card-head">1. Quotation</div>
    <label for="quotation" class="block text-sm font-medium text-foreground">Quotation <span class="text-destructive-text">*</span></label>
    <select id="quotation" name="quotation" onchange="this.form.submit()" class="mt-1.5 {{ $input }}">
      <option value="">Select quotation</option>
      @foreach($quotations as $option)
        <option value="{{ $option->id }}" @selected($quotation?->id == $option->id)>{{ $option->docNo() }} · {{ $option->client->name ?? '' }} · {{ $option->quotation_date?->format('d-m-Y') }}</option>
      @endforeach
    </select>
    @if($quotations->isEmpty())
      <p class="mt-2 text-sm text-muted-foreground">No quotations yet. <a href="{{ route('quotations.create') }}" class="font-medium text-primary-text hover:underline">Add a quotation</a> first.</p>
    @endif
  </form>
  @endunless

  @if($quotation || $manual)
  {{-- data-enter-next (layouts/app): Enter moves to the next field instead of sending --}}
  <form action="{{ route('rate-cards.store') }}" method="POST" data-enter-next>
    @csrf

    @if($manual)
    <!-- 1-2. Without a quotation: a title and the items typed in -->
    <div class="mt-4 form-card">
      <div class="form-card-head">1. Title</div>
      <label for="title" class="block text-sm font-medium text-foreground">What is it for? <span class="text-destructive-text">*</span></label>
      <input type="text" id="title" name="title" value="{{ old('title') }}" maxlength="255" required placeholder="e.g. Raw material - December" class="mt-1.5 {{ $input }}">
      @error('title')
        <p class="mt-1 text-sm text-destructive-text">{{ $message }}</p>
      @enderror
    </div>

    <div class="mt-4 form-card">
      <div class="form-card-head flex items-center gap-2">
        2. Items to send
        @include('components.add-new', ['route' => 'items.create', 'title' => 'Add new item'])
      </div>
      <div class="overflow-x-auto">
        <table class="form-table w-full text-sm">
          <thead>
            <tr>
              <th class="px-2 py-2 text-start font-semibold">S.No.</th>
              <th class="px-2 py-2 text-start font-semibold">Item <span class="text-destructive-text">*</span></th>
              <th class="px-2 py-2 text-end font-semibold">Qty <span class="text-destructive-text">*</span></th>
              <th class="px-2 py-2 text-start font-semibold">Unit <span class="text-destructive-text">*</span></th>
              <th class="w-10 px-2 py-2"></th>
            </tr>
          </thead>
          <tbody data-typed-items>
            @foreach(array_values(old('items', [['name' => '', 'qty' => '', 'unit' => '']])) as $i => $row)
            <tr data-typed-item>
              <td class="px-2 py-2 text-muted-foreground" data-sno>{{ $i + 1 }}</td>
              <td class="px-2 py-2" style="min-width: 16rem">
                <input type="text" name="items[{{ $i }}][name]" value="{{ $row['name'] ?? '' }}" list="item-options" maxlength="255" required placeholder="Pick from Item master or type" aria-label="Item" data-item-name class="{{ $input }}">
                @error("items.$i.name")<p class="mt-1 text-sm text-destructive-text">{{ $message }}</p>@enderror
              </td>
              <td class="px-2 py-2" style="width: 9rem">
                <input type="number" name="items[{{ $i }}][qty]" value="{{ $row['qty'] ?? '' }}" min="0.001" step="0.001" required aria-label="Quantity" class="{{ $input }} text-end">
                @error("items.$i.qty")<p class="mt-1 text-sm text-destructive-text">{{ $message }}</p>@enderror
              </td>
              <td class="px-2 py-2" style="width: 9rem">
                <input type="text" name="items[{{ $i }}][unit]" value="{{ $row['unit'] ?? '' }}" list="unit-options" maxlength="70" required placeholder="Kg, Nos..." aria-label="Unit" data-item-unit class="{{ $input }}">
                @error("items.$i.unit")<p class="mt-1 text-sm text-destructive-text">{{ $message }}</p>@enderror
              </td>
              <td class="px-2 py-2">
                <button type="button" data-remove-item title="Remove" aria-label="Remove item" class="flex size-10 items-center justify-center rounded-lg border border-input text-destructive-text transition-colors hover:bg-accent">
                  <i data-lucide="x" class="size-4"></i>
                </button>
              </td>
            </tr>
            @endforeach
          </tbody>
        </table>
      </div>
      <button type="button" data-add-item class="mt-2 flex h-9 items-center gap-1.5 rounded-lg border border-input px-3 text-sm font-medium text-foreground transition-colors hover:bg-accent">
        <i data-lucide="plus" class="size-4"></i> Add item
      </button>
      @error('items')
        <p class="mt-1 text-sm text-destructive-text">{{ $message }}</p>
      @enderror
      <p class="mt-2 text-xs text-muted-foreground">Pick an item from the Item master (its unit fills in), or type one that is not in the system. Vendors see only the item, quantity and unit.</p>

      <!-- Suggestions: items of the Item master (with their unit) and the units -->
      <datalist id="item-options">
        @foreach($items as $item)
          <option value="{{ $item->name }}" data-unit="{{ $item->unit?->quantityUnit()?->symbol }}"></option>
        @endforeach
      </datalist>
      <datalist id="unit-options">
        @foreach($items->map(fn ($item) => $item->unit?->quantityUnit()?->symbol)->merge(array_keys(\App\Models\Unit::DEFAULTS))->filter()->unique()->sort() as $unit)
          <option value="{{ $unit }}"></option>
        @endforeach
      </datalist>
    </div>

    <!-- A new item row, copied by "Add item" (__i__ = its number) -->
    <template id="typed-item-template">
      <tr data-typed-item>
        <td class="px-2 py-2 text-muted-foreground" data-sno></td>
        <td class="px-2 py-2" style="min-width: 16rem">
          <input type="text" name="items[__i__][name]" list="item-options" maxlength="255" required placeholder="Pick from Item master or type" aria-label="Item" data-item-name class="{{ $input }}">
        </td>
        <td class="px-2 py-2" style="width: 9rem">
          <input type="number" name="items[__i__][qty]" min="0.001" step="0.001" required aria-label="Quantity" class="{{ $input }} text-end">
        </td>
        <td class="px-2 py-2" style="width: 9rem">
          <input type="text" name="items[__i__][unit]" list="unit-options" maxlength="70" required placeholder="Kg, Nos..." aria-label="Unit" data-item-unit class="{{ $input }}">
        </td>
        <td class="px-2 py-2">
          <button type="button" data-remove-item title="Remove" aria-label="Remove item" class="flex size-10 items-center justify-center rounded-lg border border-input text-destructive-text transition-colors hover:bg-accent">
            <i data-lucide="x" class="size-4"></i>
          </button>
        </td>
      </tr>
    </template>
    @else
    <input type="hidden" name="quotation_id" value="{{ $quotation->id }}">

    <!-- 2. Items of the quotation -->
    <div class="mt-4 form-card">
      <div class="form-card-head">2. Items to send</div>
      <div class="overflow-x-auto">
        <table class="form-table w-full text-sm">
          <thead>
            <tr>
              <th class="w-10 px-2 py-2 text-start">
                <input type="checkbox" data-check-all="lines" checked aria-label="Tick all items" class="size-4">
              </th>
              <th class="px-2 py-2 text-start font-semibold">S.No.</th>
              <th class="px-2 py-2 text-start font-semibold">Item</th>
              <th class="px-2 py-2 text-end font-semibold">Qty</th>
              <th class="px-2 py-2 text-start font-semibold">Unit</th>
            </tr>
          </thead>
          <tbody>
            @foreach($quotation->lines as $line)
            <tr>
              <td class="px-2 py-2">
                <input type="checkbox" name="lines[]" value="{{ $line->id }}" data-check="lines" @checked(in_array($line->id, $tickedLines)) aria-label="Send {{ $line->name }}" class="size-4">
              </td>
              <td class="px-2 py-2 text-muted-foreground">{{ $loop->iteration }}</td>
              <td class="px-2 py-2 font-medium text-foreground">{{ $line->name }}</td>
              <td class="px-2 py-2 text-end text-foreground">{{ $qty($line->qty) }}</td>
              <td class="px-2 py-2 text-muted-foreground">{{ $line->unit_name }}</td>
            </tr>
            @endforeach
          </tbody>
        </table>
      </div>
      @error('lines')
        <p class="mt-1 text-sm text-destructive-text">{{ $message }}</p>
      @enderror
      <p class="mt-2 text-xs text-muted-foreground">Vendors see only the item, quantity and unit, not the client or the quotation's prices.</p>
    </div>
    @endif

    <!-- 3. Vendors in the system (Sundry Creditors) -->
    <div class="mt-4 form-card">
      <div class="form-card-head flex items-center gap-2">
        3. Vendors
        @include('components.add-new', ['route' => 'ledgers.create', 'title' => 'Add new ledger'])
      </div>

      @if($vendors->isEmpty())
        <p class="text-sm text-muted-foreground">No vendors (Sundry Creditors ledgers) yet. Add new vendors by name below.</p>
      @else
        <input type="text" data-vendor-search placeholder="Search vendor" aria-label="Search vendor" class="mb-2 {{ $input }}" style="max-width: 18rem">
        <div class="max-h-80 overflow-y-auto">
          <table class="form-table w-full text-sm">
            <tbody>
              @foreach($vendors as $vendor)
              <tr data-vendor-row data-name="{{ strtolower($vendor->name) }}">
                <td class="px-2 py-2">
                  <label class="flex cursor-pointer items-center gap-3">
                    <input type="checkbox" name="vendors[]" value="{{ $vendor->id }}" data-vendor-check @checked(in_array($vendor->id, $tickedVendors)) class="size-4">
                    <span class="font-medium text-foreground">{{ $vendor->name }}</span>
                  </label>
                </td>
              </tr>
              @endforeach
            </tbody>
          </table>
        </div>
      @endif

      <!-- New vendors: not in the system, only a name -->
      <p class="mt-4 text-sm font-medium text-foreground">Other vendors (not in the system)</p>
      <div data-new-vendors class="mt-2 space-y-2">
        @foreach($newVendors as $i => $name)
        <div data-new-vendor class="flex flex-wrap items-start gap-2">
          <div class="min-w-48 flex-1">
            <input type="text" name="new_vendors[{{ $i }}]" value="{{ is_string($name) ? $name : '' }}" maxlength="255" placeholder="Vendor name" aria-label="Vendor name" class="{{ $input }}">
            @error("new_vendors.$i")
              <p class="mt-1 text-sm text-destructive-text">{{ $message }}</p>
            @enderror
          </div>
          <button type="button" data-remove-vendor title="Remove" aria-label="Remove vendor" class="flex size-10 items-center justify-center rounded-lg border border-input text-destructive-text transition-colors hover:bg-accent">
            <i data-lucide="x" class="size-4"></i>
          </button>
        </div>
        @endforeach
      </div>
      <button type="button" data-add-vendor class="mt-2 flex h-9 items-center gap-1.5 rounded-lg border border-input px-3 text-sm font-medium text-foreground transition-colors hover:bg-accent">
        <i data-lucide="plus" class="size-4"></i> Add another
      </button>

      @error('vendors')
        <p class="mt-2 text-sm text-destructive-text">{{ $message }}</p>
      @enderror
    </div>

    <!-- 4. How long the vendors have -->
    <div class="mt-4 form-card">
      <div class="form-card-head">4. Time to fill rates</div>
      <div class="flex flex-wrap items-end gap-3">
        @foreach(['days' => ['Days', 365, 2], 'hours' => ['Hours', 23, 0], 'minutes' => ['Minutes', 59, 0]] as $field => [$label, $max, $default])
        <div>
          <label for="{{ $field }}" class="block text-sm font-medium text-foreground">{{ $label }}</label>
          <input type="number" id="{{ $field }}" name="{{ $field }}" value="{{ old($field, $default) }}" min="0" max="{{ $max }}" step="1" data-deadline class="mt-1.5 {{ $input }}" style="width: 7rem">
        </div>
        @endforeach
        <p class="pb-2 text-sm text-muted-foreground">Last date: <span data-deadline-preview class="font-medium text-foreground"></span></p>
      </div>
      @error('days')
        <p class="mt-1 text-sm text-destructive-text">{{ $message }}</p>
      @enderror

      <label for="note" class="mt-4 block text-sm font-medium text-foreground">Note to vendors</label>
      <textarea id="note" name="note" rows="3" maxlength="1000" placeholder="e.g. Rates with delivery to our site. Mention the brand." class="mt-1.5 w-full rounded-lg border border-input bg-background px-3 py-2 text-sm outline-none focus:border-ring focus:ring-1 focus:ring-ring/20">{{ old('note') }}</textarea>
      @error('note')
        <p class="mt-1 text-sm text-destructive-text">{{ $message }}</p>
      @enderror

      <div class="form-card-foot">
        <button type="submit" class="flex items-center gap-1.5 rounded-lg bg-primary px-4 py-2 text-sm font-medium text-primary-foreground transition-colors hover:bg-primary/90">
          <i data-lucide="send" class="size-4"></i> Save &amp; Get Links
        </button>
        <a href="{{ route('rate-cards.index') }}" class="rounded-lg border border-input px-4 py-2 text-sm font-medium text-foreground transition-colors hover:bg-accent">
          Cancel
        </a>
      </div>
    </div>
  </form>

  <!-- A new vendor row, copied by "Add another" (__i__ = its number) -->
  <template id="new-vendor-template">
    <div data-new-vendor class="flex flex-wrap items-start gap-2">
      <div class="min-w-48 flex-1">
        <input type="text" name="new_vendors[__i__]" maxlength="255" placeholder="Vendor name" aria-label="Vendor name" class="{{ $input }}">
      </div>
      <button type="button" data-remove-vendor title="Remove" aria-label="Remove vendor" class="flex size-10 items-center justify-center rounded-lg border border-input text-destructive-text transition-colors hover:bg-accent">
        <i data-lucide="x" class="size-4"></i>
      </button>
    </div>
  </template>
  @endif

@endsection

@push('scripts')
<script>
  (function() {
    // Tick / untick all items
    var all = document.querySelector('[data-check-all="lines"]');
    var checks = Array.prototype.slice.call(document.querySelectorAll('[data-check="lines"]'));
    if (all) {
      var syncAll = function() { all.checked = checks.every(function(c) { return c.checked; }); };
      all.addEventListener("change", function() { checks.forEach(function(c) { c.checked = all.checked; }); });
      checks.forEach(function(c) { c.addEventListener("change", syncAll); });
      syncAll();
    }

    // Vendor search: hides the rows whose name does not match (ticked ones stay)
    var search = document.querySelector("[data-vendor-search]");
    if (search) {
      search.addEventListener("input", function() {
        var term = search.value.trim().toLowerCase();
        document.querySelectorAll("[data-vendor-row]").forEach(function(row) {
          var ticked = row.querySelector("[data-vendor-check]").checked;
          row.hidden = term !== "" && !ticked && row.dataset.name.indexOf(term) === -1;
        });
      });
    }

    // New vendor rows: add / remove (one empty row always stays)
    var list = document.querySelector("[data-new-vendors]");
    var template = document.getElementById("new-vendor-template");
    if (list && template) {
      var next = list.querySelectorAll("[data-new-vendor]").length;

      document.querySelector("[data-add-vendor]").addEventListener("click", function() {
        list.insertAdjacentHTML("beforeend", template.innerHTML.replace(/__i__/g, next++));
        if (window.lucide) window.lucide.createIcons();
        list.lastElementChild.querySelector("input").focus();
      });

      list.addEventListener("click", function(e) {
        var remove = e.target.closest("[data-remove-vendor]");
        if (!remove) return;
        var row = remove.closest("[data-new-vendor]");
        if (list.querySelectorAll("[data-new-vendor]").length > 1) {
          row.remove();
        } else {
          row.querySelectorAll("input").forEach(function(box) { box.value = ""; });
        }
      });
    }

    // Without a quotation: item rows add / remove (one always stays), and picking an Item master
    // item fills its unit
    var itemBody = document.querySelector("[data-typed-items]");
    var itemTemplate = document.getElementById("typed-item-template");
    if (itemBody && itemTemplate) {
      var nextItem = itemBody.querySelectorAll("[data-typed-item]").length;
      var renumber = function() {
        itemBody.querySelectorAll("[data-sno]").forEach(function(cell, i) { cell.textContent = i + 1; });
      };

      document.querySelector("[data-add-item]").addEventListener("click", function() {
        itemBody.insertAdjacentHTML("beforeend", itemTemplate.innerHTML.replace(/__i__/g, nextItem++));
        if (window.lucide) window.lucide.createIcons();
        renumber();
        itemBody.lastElementChild.querySelector("[data-item-name]").focus();
      });

      itemBody.addEventListener("click", function(e) {
        var remove = e.target.closest("[data-remove-item]");
        if (!remove) return;
        var row = remove.closest("[data-typed-item]");
        if (itemBody.querySelectorAll("[data-typed-item]").length > 1) {
          row.remove();
          renumber();
        } else {
          row.querySelectorAll("input").forEach(function(box) { box.value = ""; });
        }
      });

      itemBody.addEventListener("change", function(e) {
        if (!e.target.matches("[data-item-name]")) return;
        var name = e.target.value.trim().toLowerCase();
        var match = Array.prototype.find.call(document.querySelectorAll("#item-options option"), function(option) {
          return option.value.toLowerCase() === name;
        });
        if (match && match.dataset.unit) {
          e.target.closest("[data-typed-item]").querySelector("[data-item-unit]").value = match.dataset.unit;
        }
      });
    }

    // Last date preview: now + days / hours / minutes
    var boxes = document.querySelectorAll("[data-deadline]");
    var preview = document.querySelector("[data-deadline-preview]");
    if (preview) {
      var show = function() {
        var get = function(name) { return parseInt(document.getElementById(name).value, 10) || 0; };
        var minutes = get("days") * 1440 + get("hours") * 60 + get("minutes");
        if (minutes < 1) {
          preview.textContent = "give some time";
          return;
        }
        var at = new Date(Date.now() + minutes * 60000);
        preview.textContent = at.toLocaleString("en-IN", { day: "2-digit", month: "2-digit", year: "numeric", hour: "2-digit", minute: "2-digit", hour12: true });
      };
      boxes.forEach(function(box) { box.addEventListener("input", show); });
      show();
    }
  })();
</script>
@endpush
