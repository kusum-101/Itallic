@extends('layouts.app')

@section('title', 'RFQ - ' . $rateRequest->label())

@php
  $qty = fn ($value) => rtrim(rtrim(number_format($value, 3, '.', ''), '0'), '.');
  $money = fn ($value) => '₹' . number_format($value, 2);
  $canEdit = \App\Support\Access::allowsRoute('rate-cards.update');
  $open = $rateRequest->isOpen();
  $input = 'h-10 rounded-lg border border-input bg-background px-3 text-sm outline-none focus:border-ring focus:ring-1 focus:ring-ring/20';

  // Final Rate per line: the vendor fixed for it (picked from L1 / L2 ...), else the lowest (L1)
  $finals = $rateRequest->finals($levels);
  $finalTotal = $rateRequest->finalTotal($levels);
  $unquoted = $rateRequest->lines->filter(fn ($line) => $levels[$line->id]->isEmpty())->count();
  $notFixed = collect($finals)->filter(fn ($final) => $final['rate'] && !$final['fixed'])->count();
  $canPo = \App\Support\Access::allowsRoute('purchase-orders.create');

  // The Final Rates split by vendor: which items to buy from whom (one PO each)
  $split = [];
  foreach ($rateRequest->lines as $line) {
      $final = $finals[$line->id]['rate'];
      if ($final) {
          $split[$final->rate_request_vendor_id]['vendor'] = $final->vendor;
          $split[$final->rate_request_vendor_id]['items'][] = $line->name;
          $split[$final->rate_request_vendor_id]['amount'] = ($split[$final->rate_request_vendor_id]['amount'] ?? 0) + round($final->rate * $line->qty, 2);
      }
  }
  uasort($split, fn ($a, $b) => $b['amount'] <=> $a['amount']);

  $lineCount = $rateRequest->lines->count();
@endphp

@section('content')

  {{-- RFQ comparison (RateCardController::show): per item the vendors' rates from lowest (L1) up; one of
       them is picked as the Final Rate (L1 until picked). Below: the Final Rates split by vendor with a
       Purchase Order button each, each vendor's status and link, and the deadline. --}}
  <div class="flex flex-wrap items-start justify-between gap-3">
    <div>
      <div class="flex items-center gap-2">
        @include('components.back', ['url' => route('rate-cards.index')])
        <h1 class="text-xl font-bold tracking-tight text-foreground">RFQ: {{ $rateRequest->label() }}</h1>
        <span class="status-badge {{ $open ? 'verified' : 'not-verified' }}">{{ $open ? 'Open · ' . $rateRequest->timeLeft() : 'Closed' }}</span>
      </div>
      <p class="mt-0.5 text-sm text-muted-foreground">
        {{ $rateRequest->quotation ? 'Client: ' . ($rateRequest->quotation->client?->name ?? '-') : 'Without quotation' }}
        &nbsp;|&nbsp; Sent {{ $rateRequest->created_at->format('d-m-Y h:i A') }}{{ $rateRequest->creator ? ' by ' . $rateRequest->creator->name : '' }}
        &nbsp;|&nbsp; Last date {{ $rateRequest->deadline_at->format('d-m-Y h:i A') }}
      </p>
    </div>
    @if($rateRequest->quotation)
      <a href="{{ route('quotations.show', $rateRequest->quotation->id) }}" class="flex h-10 items-center gap-1.5 rounded-lg border border-input px-4 text-sm font-medium text-foreground transition-colors hover:bg-accent">
        <i data-lucide="scroll-text" class="size-4"></i> Quotation
      </a>
    @endif
  </div>

  @if(session('success'))
  <div class="mt-4 rounded-lg border border-border px-4 py-3" style="background: color-mix(in oklch, var(--success) 10%, transparent)">
    <p class="text-sm text-success-text">{{ session('success') }}</p>
  </div>
  @endif

  @if(session('error'))
  <div class="mt-4 rounded-lg border border-border px-4 py-3" style="background: color-mix(in oklch, var(--destructive) 10%, transparent)">
    <p class="text-sm text-destructive-text">{{ session('error') }}</p>
  </div>
  @endif

  @if($rateRequest->note)
  <p class="mt-4 rounded-lg border border-border bg-muted/40 px-4 py-3 text-sm text-foreground" style="white-space: pre-line"><span class="font-medium">Note to vendors:</span> {{ $rateRequest->note }}</p>
  @endif

  <!-- Comparison: L1 (lowest) ... per item; one is picked as the Final Rate -->
  <div class="mt-6 flex flex-wrap items-end justify-between gap-3">
    <div>
      <h2 class="text-base font-semibold text-foreground">Rates per item</h2>
      @if($canEdit)
        <p class="text-sm text-muted-foreground">Pick the rate to go with in each row (L1, L2, L3 ...) and press Save Final Rates. Until you pick one, the lowest (L1) is used.</p>
      @endif
    </div>
    @if($canEdit && $levelCount && $split)
      <button type="submit" form="final-form" class="flex h-9 items-center gap-1.5 rounded-lg bg-primary px-3 text-sm font-medium text-primary-foreground transition-colors hover:bg-primary/90">
        <i data-lucide="check" class="size-4"></i> Save Final Rates
      </button>
    @endif
  </div>
  @error('final')
    <p class="mt-1 text-sm text-destructive-text">{{ $message }}</p>
  @enderror

  @if($canEdit)
  <form id="final-form" action="{{ route('rate-cards.update', $rateRequest->id) }}" method="POST">
    @csrf
    @method('PUT')
    <input type="hidden" name="action" value="fix">
  </form>
  @endif

  {{-- Compact (rfq-compare, public/css/custom.css): small text, tight cells, Qty under the item and
       Final Rate + Amount in one column, so the whole row fits without much scrolling --}}
  <div class="list-table mt-2 overflow-x-auto">
    <table class="chart-table rfq-compare w-full">
      <thead>
        <tr>
          <th>#</th>
          <th>Item / Qty</th>
          @for($level = 1; $level <= $levelCount; $level++)
            <th>L{{ $level }}{{ $level == 1 ? ' (Lowest)' : '' }}</th>
          @endfor
          <th class="text-end" style="background: color-mix(in oklch, var(--success) 10%, transparent)">Final Rate / Amount</th>
          <th>Remark</th>
        </tr>
      </thead>

      <tbody>
        @foreach($rateRequest->lines as $line)
        @php
          $rates = $levels[$line->id];
          $final = $finals[$line->id]['rate'];
          $fixed = $finals[$line->id]['fixed'];
        @endphp
        <tr>
          <td class="text-muted-foreground">{{ $loop->iteration }}</td>
          <td class="rfq-item">
            <span class="block font-medium text-foreground" title="{{ $line->name }}">{{ $line->name }}</span>
            <span class="block text-muted-foreground">{{ $qty($line->qty) }} {{ $line->unit_name }}</span>
          </td>

          {{-- Rate and vendor (its remark on hover); L1 in green; the radio picks it as the Final Rate --}}
          @for($level = 0; $level < $levelCount; $level++)
            @php $rate = $rates[$level] ?? null; $isFinal = $rate && $final && $rate->id == $final->id; @endphp
            <td data-final-cell @if($isFinal) style="background: color-mix(in oklch, var(--primary) 8%, transparent)" @endif>
              @if($rate)
                <label class="flex items-start gap-1.5 {{ $canEdit ? 'cursor-pointer' : '' }}" title="{{ $rate->vendor->name }}{{ $rate->remark ? ' · ' . $rate->remark : '' }}">
                  @if($canEdit)
                    <input type="radio" form="final-form" name="final[{{ $line->id }}]" value="{{ $rate->rate_request_vendor_id }}" @checked($isFinal) data-final-pick aria-label="Pick L{{ $level + 1 }} for {{ $line->name }}" class="mt-0.5 size-3.5 shrink-0">
                  @endif
                  <span class="min-w-0">
                    <span class="block font-semibold {{ $level == 0 ? 'text-success-text' : 'text-foreground' }}">{{ $money($rate->rate) }}</span>
                    <span class="rfq-vendor block truncate text-muted-foreground">{{ $rate->vendor->name }}</span>
                  </span>
                </label>
              @else
                <span class="text-muted-foreground">-</span>
              @endif
            </td>
          @endfor

          <td class="text-end" style="background: color-mix(in oklch, var(--success) 6%, transparent)">
            @if($final)
              <span class="block font-semibold text-success-text">
                {{ $money($final->rate) }}
                <span class="font-normal {{ $fixed ? 'text-success-text' : 'text-muted-foreground' }}">· {{ $fixed ? 'L' . ($rates->search(fn ($rate) => $rate->id == $final->id) + 1) : 'L1 auto' }}</span>
              </span>
              <span class="rfq-vendor ms-auto block truncate text-muted-foreground" title="{{ $final->vendor->name }}">{{ $final->vendor->name }}</span>
              <span class="block font-semibold text-foreground">{{ $money(round($final->rate * $line->qty, 2)) }}</span>
            @else
              <span class="text-muted-foreground">No rate yet</span>
            @endif
          </td>

          {{-- Our own remark on the Final Rate (saved with Save Final Rates, not shown to vendors) --}}
          <td>
            @if($canEdit)
              <input type="text" form="final-form" name="remark[{{ $line->id }}]" value="{{ old("remark.{$line->id}", $line->final_remark) }}" maxlength="255" placeholder="Remark" aria-label="Remark for {{ $line->name }}" title="{{ $line->final_remark }}" class="rfq-remark h-8 rounded-md border border-input bg-background px-2 outline-none focus:border-ring focus:ring-1 focus:ring-ring/20">
              @error("remark.{$line->id}")
                <span class="mt-1 block text-destructive-text">{{ $message }}</span>
              @enderror
            @else
              <span class="text-muted-foreground">{{ $line->final_remark ?: '-' }}</span>
            @endif
          </td>
        </tr>
        @endforeach
      </tbody>

      <tfoot class="border-t-2 border-border">
        <tr>
          <td colspan="{{ 2 + $levelCount }}" class="text-end font-semibold text-foreground">
            Final Total
            @if($notFixed)
              <span class="font-normal text-muted-foreground"> · {{ $notFixed }} item(s) not fixed yet (L1 counted)</span>
            @endif
            @if($unquoted)
              <span class="font-normal text-muted-foreground"> · {{ $unquoted }} of {{ $lineCount }} item(s) have no rate yet</span>
            @endif
          </td>
          <td class="whitespace-nowrap text-end text-sm font-bold text-success-text" style="background: color-mix(in oklch, var(--success) 10%, transparent)">{{ $money($finalTotal) }}</td>
          <td></td>
        </tr>
      </tfoot>
    </table>
  </div>

  <!-- The Final Rates split by vendor, a Purchase Order for each -->
  @if($split)
  <h2 class="mt-6 text-base font-semibold text-foreground">Final by vendor</h2>
  <p class="text-sm text-muted-foreground">Which items to buy from whom at the Final Rates. Make PO opens a new Purchase Order for that vendor with its items and rates filled in.</p>
  <div class="list-table mt-2 overflow-x-auto">
    <table class="chart-table w-full text-sm">
      <thead class="border-b border-border bg-muted/40 text-xs uppercase text-muted-foreground">
        <tr>
          <th class="px-4 py-3 text-start font-semibold">Vendor</th>
          <th class="px-4 py-3 text-start font-semibold">Items</th>
          <th class="px-4 py-3 text-end font-semibold">Amount</th>
          @if($canPo && $canEdit)
            <th class="px-4 py-3 text-end font-semibold">Purchase Order</th>
          @endif
        </tr>
      </thead>
      <tbody class="divide-y divide-border">
        @foreach($split as $vendorId => $part)
        <tr>
          <td class="whitespace-nowrap px-4 py-3 align-top font-medium text-foreground">
            {{ $part['vendor']->name }}
            @if(!$part['vendor']->ledger_id)
              <span class="block text-xs font-normal text-muted-foreground">Not in the system</span>
            @endif
          </td>
          <td class="px-4 py-3 align-top text-foreground">{{ implode(', ', $part['items']) }} <span class="text-xs text-muted-foreground">({{ count($part['items']) }})</span></td>
          <td class="whitespace-nowrap px-4 py-3 text-end align-top font-medium text-foreground">{{ $money($part['amount']) }}</td>
          @if($canPo && $canEdit)
          <td class="px-4 py-3 text-end align-top">
            @php $madePo = $rateRequest->vendors->firstWhere('id', $vendorId)?->purchaseOrder; @endphp
            @if($madePo)
              <a href="{{ route('purchase-orders.show', $madePo->id) }}" class="inline-flex h-8 items-center gap-1.5 rounded-lg border border-input px-3 text-sm font-medium text-foreground transition-colors hover:bg-accent">
                <i data-lucide="check" class="size-4 text-success-text"></i> {{ $madePo->docNo() }}
              </a>
            @else
            <form action="{{ route('rate-cards.update', $rateRequest->id) }}" method="POST" class="inline">
              @csrf
              @method('PUT')
              <input type="hidden" name="action" value="purchase_order">
              <input type="hidden" name="vendor" value="{{ $vendorId }}">
              <button type="submit" class="inline-flex h-8 items-center gap-1.5 rounded-lg bg-primary px-3 text-sm font-medium text-primary-foreground transition-colors hover:bg-primary/90">
                <i data-lucide="shopping-cart" class="size-4"></i> Make PO
              </button>
            </form>
            @endif
          </td>
          @endif
        </tr>
        @endforeach
      </tbody>
    </table>
  </div>
  @if($notFixed)
    <p class="mt-1 text-xs text-muted-foreground">Fix the Final Rates (Save Final Rates) before making the POs, so the split doesn't change if a vendor lowers a rate later.</p>
  @endif
  @endif


  <!-- Vendors: filled or not, and their links -->
  <div class="mt-6 flex flex-wrap items-center justify-between gap-3">
    <h2 class="text-base font-semibold text-foreground">Vendors</h2>
    @if($canEdit && $open)
      <a href="#more-vendors" class="flex h-9 items-center gap-1.5 rounded-lg border border-input px-3 text-sm font-medium text-foreground transition-colors hover:bg-accent">
        <i data-lucide="user-plus" class="size-4"></i> Send to more vendors
      </a>
    @endif
  </div>
  <div class="list-table mt-2 overflow-x-auto">
    <table class="chart-table w-full text-sm">
      <thead class="border-b border-border bg-muted/40 text-xs uppercase text-muted-foreground">
        <tr>
          <th class="px-4 py-3 text-start font-semibold">Vendor</th>
          <th class="px-4 py-3 text-start font-semibold">Filled</th>
          <th class="px-4 py-3 text-end font-semibold">Items Quoted</th>
          <th class="px-4 py-3 text-end font-semibold">Their Total</th>
          <th class="px-4 py-3 text-start font-semibold">Link</th>
        </tr>
      </thead>
      <tbody class="divide-y divide-border">
        @foreach($rateRequest->vendors as $vendor)
        @php
          // The vendor's total for the items it quoted (a rate of 0 = doesn't have the item)
          $quotedRates = $vendor->rates->filter(fn ($rate) => (float) $rate->rate > 0);
          $vendorTotal = 0;
          foreach ($quotedRates as $rate) {
              $line = $rateRequest->lines->firstWhere('id', $rate->rate_request_line_id);
              $vendorTotal += $line ? round($rate->rate * $line->qty, 2) : 0;
          }
        @endphp
        <tr>
          <td class="px-4 py-3 align-top">
            <p class="font-medium text-foreground">{{ $vendor->name }}</p>
            @if(!$vendor->ledger_id)
              <p class="text-xs text-muted-foreground">Not in the system</p>
            @endif
          </td>
          <td class="whitespace-nowrap px-4 py-3 align-top">
            @if($vendor->submitted_at)
              <span class="status-badge verified">Filled</span>
              <p class="mt-1 text-xs text-muted-foreground">{{ $vendor->submitted_at->format('d-m-Y h:i A') }}</p>
            @else
              <span class="status-badge not-verified">Waiting</span>
            @endif
          </td>
          <td class="px-4 py-3 text-end align-top text-foreground">{{ $quotedRates->count() }} / {{ $lineCount }}</td>
          <td class="whitespace-nowrap px-4 py-3 text-end align-top text-foreground">{{ $quotedRates->isNotEmpty() ? $money($vendorTotal) : '-' }}</td>
          <td class="px-4 py-3 align-top">
            <div class="flex flex-wrap gap-2">
              {{-- The vendor's own link: copy it, or open WhatsApp with a message (pick the contact there) --}}
              <button type="button" data-copy-link="{{ $vendor->link() }}" class="flex h-8 items-center gap-1.5 rounded-lg border border-input px-3 text-sm font-medium text-foreground transition-colors hover:bg-accent">
                <i data-lucide="copy" class="size-4"></i> <span>Copy Link</span>
              </button>
              @php
                $message = 'Dear ' . $vendor->name . ', please fill your rates for ' . $lineCount . ' item(s) by '
                  . $rateRequest->deadline_at->format('d-m-Y h:i A') . ': ' . $vendor->link();
              @endphp
              <a href="https://wa.me/?text={{ rawurlencode($message) }}" target="_blank" rel="noopener" class="flex h-8 items-center gap-1.5 rounded-lg border border-input px-3 text-sm font-medium text-foreground transition-colors hover:bg-accent">
                <i data-lucide="message-circle" class="size-4"></i> WhatsApp
              </a>
            </div>
          </td>
        </tr>
        @endforeach
      </tbody>
    </table>
  </div>

  <!-- Send to more vendors: ticked vendors of the company not on it yet, and new ones by name -->
  @if($canEdit && $open)
  @php
    $tickedVendors = array_map('intval', (array) old('vendors', []));
    $newVendors = array_values((array) old('new_vendors', ['']));
  @endphp
  <form id="more-vendors" action="{{ route('rate-cards.update', $rateRequest->id) }}" method="POST" class="mt-6 form-card">
    @csrf
    @method('PUT')
    <input type="hidden" name="action" value="add_vendors">
    <div class="form-card-head">Send to more vendors</div>
    <p class="text-sm text-muted-foreground">Each new vendor gets its own link for the same items, until {{ $rateRequest->deadline_at->format('d-m-Y h:i A') }}.</p>

    @if($moreVendors->isNotEmpty())
      <input type="text" data-vendor-search placeholder="Search vendor" aria-label="Search vendor" class="mt-3 mb-2 {{ $input }}" style="max-width: 18rem">
      <div class="max-h-80 overflow-y-auto">
        <table class="form-table w-full text-sm">
          <tbody>
            @foreach($moreVendors as $vendor)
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

    <p class="mt-4 text-sm font-medium text-foreground">Other vendors (not in the system)</p>
    <div data-new-vendors class="mt-2 space-y-2">
      @foreach($newVendors as $i => $name)
      <div data-new-vendor class="flex flex-wrap items-start gap-2">
        <div class="min-w-48 flex-1">
          <input type="text" name="new_vendors[{{ $i }}]" value="{{ is_string($name) ? $name : '' }}" maxlength="255" placeholder="Vendor name" aria-label="Vendor name" class="{{ $input }} w-full">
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

    @error('vendors')
      <p class="mt-2 text-sm text-destructive-text">{{ $message }}</p>
    @enderror

    <div class="mt-3 flex flex-wrap gap-2">
      <button type="button" data-add-vendor class="flex h-10 items-center gap-1.5 rounded-lg border border-input px-3 text-sm font-medium text-foreground transition-colors hover:bg-accent">
        <i data-lucide="plus" class="size-4"></i> Add another
      </button>
      <button type="submit" class="h-10 rounded-lg bg-primary px-4 text-sm font-medium text-primary-foreground transition-colors hover:bg-primary/90">
        Add & Get Links
      </button>
    </div>
  </form>

  <!-- A new vendor row, copied by "Add another" (__i__ = its number) -->
  <template id="new-vendor-template">
    <div data-new-vendor class="flex flex-wrap items-start gap-2">
      <div class="min-w-48 flex-1">
        <input type="text" name="new_vendors[__i__]" maxlength="255" placeholder="Vendor name" aria-label="Vendor name" class="{{ $input }} w-full">
      </div>
      <button type="button" data-remove-vendor title="Remove" aria-label="Remove vendor" class="flex size-10 items-center justify-center rounded-lg border border-input text-destructive-text transition-colors hover:bg-accent">
        <i data-lucide="x" class="size-4"></i>
      </button>
    </div>
  </template>
  @endif

  <!-- Deadline: more time or close now -->
  @if($canEdit)
  <div class="mt-6 form-card">
    <div class="form-card-head">Last date to fill rates</div>
    <p class="text-sm text-foreground">
      {{ $open ? 'Vendors can fill / change rates until' : 'Closed on' }}
      <span class="font-medium">{{ $rateRequest->deadline_at->format('d-m-Y h:i A') }}</span>.
    </p>

    <form action="{{ route('rate-cards.update', $rateRequest->id) }}" method="POST" class="mt-3 flex flex-wrap items-end gap-3">
      @csrf
      @method('PUT')
      @foreach(['days' => ['Days', 365], 'hours' => ['Hours', 23], 'minutes' => ['Minutes', 59]] as $field => [$label, $max])
      <div>
        <label for="deadline_{{ $field }}" class="block text-sm font-medium text-foreground">{{ $label }}</label>
        <input type="number" id="deadline_{{ $field }}" name="{{ $field }}" value="{{ $field == 'days' ? 1 : 0 }}" min="0" max="{{ $max }}" step="1" class="mt-1.5 {{ $input }}" style="width: 6rem">
      </div>
      @endforeach
      <button type="submit" class="h-10 rounded-lg bg-primary px-4 text-sm font-medium text-primary-foreground transition-colors hover:bg-primary/90">
        Set from now
      </button>
    </form>

    @if($open)
    <form action="{{ route('rate-cards.update', $rateRequest->id) }}" method="POST" class="mt-3" onsubmit="return confirm('Close now? Vendors will no longer be able to fill or change rates.')">
      @csrf
      @method('PUT')
      <input type="hidden" name="action" value="close">
      <button type="submit" class="h-10 rounded-lg border border-input px-4 text-sm font-medium text-destructive-text transition-colors hover:bg-accent">
        Close Now
      </button>
    </form>
    @endif
  </div>
  @endif

@endsection

@push('scripts')
<script>
  // Final Rate pick: shade the picked cell of the row (saved with Save Final Rates)
  document.addEventListener("change", function(e) {
    if (!e.target.matches("[data-final-pick]")) return;
    e.target.closest("tr").querySelectorAll("[data-final-cell]").forEach(function(cell) {
      cell.style.background = cell.contains(e.target) ? "color-mix(in oklch, var(--primary) 8%, transparent)" : "";
    });
  });

  // Copy a vendor's link
  document.addEventListener("click", function(e) {
    var btn = e.target.closest("[data-copy-link]");
    if (!btn) return;

    var label = btn.querySelector("span");
    var done = function() {
      label.textContent = "Copied";
      setTimeout(function() { label.textContent = "Copy Link"; }, 1500);
    };

    if (navigator.clipboard && window.isSecureContext) {
      navigator.clipboard.writeText(btn.dataset.copyLink).then(done);
    } else {
      // http (not https): the old way
      var box = document.createElement("textarea");
      box.value = btn.dataset.copyLink;
      document.body.appendChild(box);
      box.select();
      document.execCommand("copy");
      box.remove();
      done();
    }
  });

  // Send to more vendors: vendor search (ticked ones stay) and new vendor rows (one empty row always stays)
  (function() {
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

    var list = document.querySelector("[data-new-vendors]");
    var template = document.getElementById("new-vendor-template");
    if (!list || !template) return;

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
        row.querySelector("input").value = "";
      }
    });
  })();
</script>
@endpush
