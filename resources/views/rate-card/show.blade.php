@extends('layouts.app')

@section('title', 'Rate Card - ' . ($rateRequest->quotation?->docNo() ?? ''))

@php
  $qty = fn ($value) => rtrim(rtrim(number_format($value, 3, '.', ''), '0'), '.');
  $money = fn ($value) => '₹' . number_format($value, 2);
  $canEdit = \App\Support\Access::allowsRoute('rate-cards.update');
  $open = $rateRequest->isOpen();
  $input = 'h-10 rounded-lg border border-input bg-background px-3 text-sm outline-none focus:border-ring focus:ring-1 focus:ring-ring/20';

  // Offer: each line at its lowest rate (L1), whichever vendor gave it
  $offerTotal = $rateRequest->offerTotal($levels);
  $unquoted = $rateRequest->lines->filter(fn ($line) => $levels[$line->id]->isEmpty())->count();

  // The offer split by vendor: which items to buy from whom
  $split = [];
  foreach ($rateRequest->lines as $line) {
      $best = $levels[$line->id]->first();
      if ($best) {
          $split[$best->rate_request_vendor_id]['vendor'] = $best->vendor;
          $split[$best->rate_request_vendor_id]['items'][] = $line->name;
          $split[$best->rate_request_vendor_id]['amount'] = ($split[$best->rate_request_vendor_id]['amount'] ?? 0) + round($best->rate * $line->qty, 2);
      }
  }
  uasort($split, fn ($a, $b) => $b['amount'] <=> $a['amount']);

  $lineCount = $rateRequest->lines->count();
@endphp

@section('content')

  {{-- Rate Card comparison (RateCardController::show): per item the vendors' rates from lowest (L1) up, and the
       Offer Price = the lowest. Below: the offer split by vendor, each vendor's status and link, and the deadline. --}}
  <div class="flex flex-wrap items-start justify-between gap-3">
    <div>
      <div class="flex items-center gap-2">
        @include('components.back', ['url' => route('rate-cards.index')])
        <h1 class="text-xl font-bold tracking-tight text-foreground">Rate Card: {{ $rateRequest->quotation?->docNo() }}</h1>
        <span class="status-badge {{ $open ? 'verified' : 'not-verified' }}">{{ $open ? 'Open · ' . $rateRequest->timeLeft() : 'Closed' }}</span>
      </div>
      <p class="mt-0.5 text-sm text-muted-foreground">
        Client: {{ $rateRequest->quotation?->client?->name ?? '-' }}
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

  <!-- Comparison: L1 (lowest) ... per item, and the Offer Price -->
  <h2 class="mt-6 text-base font-semibold text-foreground">Rates per item</h2>
  <div class="list-table mt-2 overflow-x-auto">
    <table class="chart-table w-full text-sm">
      <thead class="border-b border-border bg-muted/40 text-xs uppercase text-muted-foreground">
        <tr>
          <th class="px-4 py-3 text-start font-semibold">S.No.</th>
          <th class="px-4 py-3 text-start font-semibold">Item</th>
          <th class="px-4 py-3 text-end font-semibold">Qty</th>
          @for($level = 1; $level <= $levelCount; $level++)
            <th class="whitespace-nowrap px-4 py-3 text-start font-semibold">L{{ $level }}{{ $level == 1 ? ' (Lowest)' : '' }}</th>
          @endfor
          <th class="whitespace-nowrap px-4 py-3 text-end font-semibold" style="background: color-mix(in oklch, var(--success) 10%, transparent)">Offer Price</th>
          <th class="whitespace-nowrap px-4 py-3 text-end font-semibold" style="background: color-mix(in oklch, var(--success) 10%, transparent)">Offer Amount</th>
        </tr>
      </thead>

      <tbody class="divide-y divide-border">
        @foreach($rateRequest->lines as $line)
        @php $rates = $levels[$line->id]; $best = $rates->first(); @endphp
        <tr>
          <td class="px-4 py-3 align-top text-muted-foreground">{{ $loop->iteration }}</td>
          <td class="px-4 py-3 align-top font-medium text-foreground">{{ $line->name }}</td>
          <td class="whitespace-nowrap px-4 py-3 text-end align-top text-foreground">{{ $qty($line->qty) }} {{ $line->unit_name }}</td>

          {{-- Rate, vendor and remark; L1 in green --}}
          @for($level = 0; $level < $levelCount; $level++)
            @php $rate = $rates[$level] ?? null; @endphp
            <td class="px-4 py-3 align-top">
              @if($rate)
                <p class="font-medium {{ $level == 0 ? 'text-success-text' : 'text-foreground' }}">{{ $money($rate->rate) }}</p>
                <p class="max-w-xs truncate text-xs text-foreground" title="{{ $rate->vendor->name }}">{{ $rate->vendor->name }}</p>
                @if($rate->remark)
                  <p class="max-w-xs truncate text-xs text-muted-foreground" title="{{ $rate->remark }}">{{ $rate->remark }}</p>
                @endif
              @else
                <span class="text-muted-foreground">-</span>
              @endif
            </td>
          @endfor

          <td class="whitespace-nowrap px-4 py-3 text-end align-top" style="background: color-mix(in oklch, var(--success) 6%, transparent)">
            @if($best)
              <p class="font-semibold text-success-text">{{ $money($best->rate) }}</p>
              <p class="text-xs text-foreground">{{ $best->vendor->name }}</p>
            @else
              <span class="text-xs text-muted-foreground">No rate yet</span>
            @endif
          </td>
          <td class="whitespace-nowrap px-4 py-3 text-end align-top font-medium text-foreground" style="background: color-mix(in oklch, var(--success) 6%, transparent)">
            {{ $best ? $money(round($best->rate * $line->qty, 2)) : '-' }}
          </td>
        </tr>
        @endforeach
      </tbody>

      <tfoot class="border-t-2 border-border">
        <tr>
          <td colspan="{{ 3 + $levelCount }}" class="px-4 py-3 text-end font-semibold text-foreground">
            Offer Total (each item at its lowest rate)
            @if($unquoted)
              <span class="block text-xs font-normal text-muted-foreground">{{ $unquoted }} of {{ $lineCount }} item(s) have no rate yet and are not counted.</span>
            @endif
          </td>
          <td colspan="2" class="whitespace-nowrap px-4 py-3 text-end text-base font-bold text-success-text" style="background: color-mix(in oklch, var(--success) 10%, transparent)">{{ $money($offerTotal) }}</td>
        </tr>
      </tfoot>
    </table>
  </div>

  <!-- The offer split by vendor -->
  @if($split)
  <h2 class="mt-6 text-base font-semibold text-foreground">Offer by vendor</h2>
  <p class="text-sm text-muted-foreground">Which items to take from whom to get the Offer Total.</p>
  <div class="list-table mt-2 overflow-x-auto">
    <table class="chart-table w-full text-sm">
      <thead class="border-b border-border bg-muted/40 text-xs uppercase text-muted-foreground">
        <tr>
          <th class="px-4 py-3 text-start font-semibold">Vendor</th>
          <th class="px-4 py-3 text-start font-semibold">Items (L1)</th>
          <th class="px-4 py-3 text-end font-semibold">Amount</th>
        </tr>
      </thead>
      <tbody class="divide-y divide-border">
        @foreach($split as $part)
        <tr>
          <td class="whitespace-nowrap px-4 py-3 align-top font-medium text-foreground">{{ $part['vendor']->name }}</td>
          <td class="px-4 py-3 align-top text-foreground">{{ implode(', ', $part['items']) }} <span class="text-xs text-muted-foreground">({{ count($part['items']) }})</span></td>
          <td class="whitespace-nowrap px-4 py-3 text-end align-top font-medium text-foreground">{{ $money($part['amount']) }}</td>
        </tr>
        @endforeach
      </tbody>
    </table>
  </div>
  @endif

  <!-- Vendors: filled or not, and their links -->
  <h2 class="mt-6 text-base font-semibold text-foreground">Vendors</h2>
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
          // The vendor's total for the items it quoted
          $vendorTotal = 0;
          foreach ($vendor->rates as $rate) {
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
          <td class="px-4 py-3 text-end align-top text-foreground">{{ $vendor->rates->count() }} / {{ $lineCount }}</td>
          <td class="whitespace-nowrap px-4 py-3 text-end align-top text-foreground">{{ $vendor->rates->isNotEmpty() ? $money($vendorTotal) : '-' }}</td>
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
</script>
@endpush
