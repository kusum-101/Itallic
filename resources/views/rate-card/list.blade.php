@extends('layouts.app')

@section('title', 'RFQ')

@section('content')

  {{-- RFQ (RateCardController): every rate request (a quotation's lines sent to vendors), newest first.
       View opens the comparison: per line L1 / L2 / L3 ... and the Final Rate (picked, else the lowest). --}}
  @php
    $canAdd = \App\Support\Access::allowsRoute('rate-cards.create');
    $canDelete = \App\Support\Access::allowsRoute('rate-cards.destroy');
  @endphp

  <!-- Page heading -->
  <div class="flex flex-wrap items-center justify-between gap-3">
    <div>
      <div class="flex items-center gap-2">
        @include('components.back', ['url' => route('dashboardUser')])
        <h1 class="text-xl font-bold tracking-tight text-foreground">RFQ</h1>
      </div>
      <p class="mt-0.5 text-sm text-muted-foreground">A quotation's items sent to vendors for their rates. Per item the lowest rate is L1; the Final Rate is the one you fix (L1 until you pick one). &nbsp;|&nbsp; Total : {{ $rateRequests->total() }}</p>
    </div>
  </div>

  <!-- Success / error message -->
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

  <!-- Filters (filter-bar in public/css/custom.css) -->
  <form action="{{ route('rate-cards.index') }}" method="GET" class="filter-bar mt-4 list-toolbar">
    <input
      type="text"
      name="search"
      value="{{ request('search') }}"
      placeholder="Quotation No. or client"
      class="h-10 w-full rounded-lg border border-input bg-background px-3 text-sm outline-none focus:border-ring focus:ring-1 focus:ring-ring/20">

    <select name="status" class="h-10 w-full rounded-lg border border-input bg-background px-3 text-sm">
      <option value="">All</option>
      <option value="open" @selected(request('status') == 'open')>Open (vendors can fill)</option>
      <option value="closed" @selected(request('status') == 'closed')>Closed</option>
      <option value="not_sent" @selected(request('status') == 'not_sent')>Not sent yet</option>
      <option value="declined" @selected(request('status') == 'declined')>Declined (no RFQ needed)</option>
    </select>

    <div class="filter-buttons">
      <button type="submit" class="h-10 rounded-lg bg-primary px-4 text-sm font-medium text-primary-foreground transition-colors hover:bg-primary/90">
        Search
      </button>
      <a href="{{ route('rate-cards.index') }}" class="flex h-10 items-center rounded-lg border border-input px-4 text-sm font-medium text-foreground transition-colors hover:bg-accent">
        Reset
      </a>
      @if($canAdd)
      <a href="{{ route('rate-cards.create') }}" class="flex h-10 items-center gap-1.5 rounded-lg bg-primary px-4 text-sm font-medium text-primary-foreground transition-colors hover:bg-primary/90">
        <i data-lucide="send" class="size-4"></i> Send RFQ
      </a>
      @endif
    </div>
  </form>

  <!-- Quotations not sent for rates yet (not rejected / cancelled / declined for RFQ) -->
  @if($notSent->isNotEmpty() || request('status') == 'not_sent')
  <h2 class="mt-4 flex items-center gap-2 text-base font-semibold text-foreground">
    Not sent for rates yet
    <span class="status-badge not-verified">{{ $notSent->count() }}</span>
  </h2>
  <div class="list-table mt-2 overflow-x-auto">
    <table class="chart-table w-full text-sm">
      <thead class="border-b border-border bg-muted/40 text-xs uppercase text-muted-foreground">
        <tr>
          <th class="px-4 py-3 text-start font-semibold">S.No.</th>
          <th class="px-4 py-3 text-start font-semibold">Quotation / Title</th>
          <th class="px-4 py-3 text-start font-semibold">Date</th>
          <th class="px-4 py-3 text-start font-semibold">Client</th>
          <th class="px-4 py-3 text-start font-semibold">Status</th>
          <th class="px-4 py-3 text-end font-semibold">Items</th>
          <th class="px-4 py-3 text-end font-semibold">Amount</th>
          <th class="px-4 py-3 text-end font-semibold">RFQ</th>
        </tr>
      </thead>
      <tbody class="divide-y divide-border">
        @forelse($notSent as $quotation)
        <tr>
          <td class="px-4 py-3 text-muted-foreground">{{ $loop->iteration }}</td>
          <td class="whitespace-nowrap px-4 py-3 font-medium text-foreground">
            <a href="{{ route('quotations.show', $quotation->id) }}" class="hover:underline">{{ $quotation->docNo() }}</a>
          </td>
          <td class="whitespace-nowrap px-4 py-3 text-muted-foreground">{{ $quotation->quotation_date?->format('d-m-Y') }}</td>
          <td class="px-4 py-3 text-foreground">{{ $quotation->client?->name ?? '-' }}</td>
          <td class="whitespace-nowrap px-4 py-3 text-muted-foreground">{{ $quotation->status }}</td>
          <td class="px-4 py-3 text-end text-foreground">{{ $quotation->lines_count }}</td>
          <td class="whitespace-nowrap px-4 py-3 text-end text-foreground">₹{{ number_format($quotation->total_amount, 2) }}</td>
          <td class="px-4 py-3 text-end">
            @if($canAdd)
              <div class="inline-flex items-center gap-2">
                <a href="{{ route('rate-cards.create', ['quotation' => $quotation->id]) }}" class="inline-flex h-8 items-center gap-1.5 rounded-lg bg-primary px-3 text-sm font-medium text-primary-foreground transition-colors hover:bg-primary/90">
                  <i data-lucide="send" class="size-4"></i> Send RFQ
                </a>
                <form action="{{ route('rate-cards.decline', $quotation->id) }}" method="POST" class="inline"
                  onsubmit="return confirm('Decline RFQ for {{ $quotation->docNo() }}? It will move to Declined for RFQ at the bottom (Undo there).')">
                  @csrf
                  <button type="submit" class="inline-flex h-8 items-center gap-1.5 rounded-lg border border-input px-3 text-sm font-medium text-destructive-text transition-colors hover:bg-accent">
                    <i data-lucide="x" class="size-4"></i> Decline
                  </button>
                </form>
              </div>
            @else
              <span class="status-badge not-verified">Not sent</span>
            @endif
          </td>
        </tr>
        @empty
        <tr>
          <td colspan="8" class="px-4 py-8 text-center text-muted-foreground">Every quotation has been sent for rates.</td>
        </tr>
        @endforelse
      </tbody>
    </table>
  </div>
  @endif

  <!-- Rate requests table (hidden when only "Not sent yet" is asked for) -->
  @if(!in_array(request('status'), ['not_sent', 'declined']))
  <h2 class="mt-6 flex items-center gap-2 text-base font-semibold text-foreground">
    Sent for rates
    <span class="status-badge verified">{{ $rateRequests->total() }}</span>
  </h2>
  <div class="list-table mt-2 overflow-x-auto">
    <table class="chart-table w-full text-sm">

      <thead class="border-b border-border bg-muted/40 text-xs uppercase text-muted-foreground">
        <tr>
          <th class="px-4 py-3 text-start font-semibold">S.No.</th>
          <th class="px-4 py-3 text-start font-semibold">Quotation / Title</th>
          <th class="px-4 py-3 text-start font-semibold">Client</th>
          <th class="px-4 py-3 text-start font-semibold">Sent On</th>
          <th class="px-4 py-3 text-start font-semibold">Last Date</th>
          <th class="px-4 py-3 text-end font-semibold">Items</th>
          <th class="px-4 py-3 text-end font-semibold">Vendors Replied</th>
          <th class="px-4 py-3 text-end font-semibold">Final Total</th>
          <th class="px-4 py-3 text-end font-semibold">Actions</th>
        </tr>
      </thead>

      <tbody class="divide-y divide-border">
        @forelse($rateRequests as $row)
        <tr>
          <td class="px-4 py-3 text-muted-foreground">{{ $rateRequests->firstItem() + $loop->index }}</td>
          <td class="whitespace-nowrap px-4 py-3 font-medium text-foreground">
            <a href="{{ route('rate-cards.show', $row->id) }}" class="hover:underline">{{ $row->label() }}</a>
          </td>
          <td class="px-4 py-3 text-foreground">{{ $row->quotation ? ($row->quotation->client?->name ?? '-') : 'Without quotation' }}</td>
          <td class="whitespace-nowrap px-4 py-3 text-muted-foreground">{{ $row->created_at->format('d-m-Y h:i A') }}</td>
          <td class="whitespace-nowrap px-4 py-3">
            <p class="text-foreground">{{ $row->deadline_at->format('d-m-Y h:i A') }}</p>
            <span class="status-badge {{ $row->isOpen() ? 'verified' : 'not-verified' }}">{{ $row->isOpen() ? $row->timeLeft() : 'Closed' }}</span>
          </td>
          <td class="px-4 py-3 text-end text-foreground">{{ $row->lines->count() }}</td>
          <td class="px-4 py-3 text-end text-foreground">{{ $row->replied_count }} / {{ $row->vendors_count }}</td>
          <td class="whitespace-nowrap px-4 py-3 text-end font-medium text-success-text">
            @php $offer = $row->finalTotal(); @endphp
            {{ $offer > 0 ? '₹' . number_format($offer, 2) : '-' }}
          </td>

          <td class="px-4 py-3">
            <div class="flex justify-end" data-action-menu>
              <button type="button" data-action-menu-toggle aria-haspopup="menu" aria-expanded="false" aria-label="Actions" class="action-menu-toggle">
                <i data-lucide="sliders-horizontal" class="size-4"></i>
              </button>
              <div data-action-menu-panel role="menu" class="fixed z-50 hidden min-w-48 rounded-lg border border-border bg-popover p-1 text-popover-foreground shadow-lg">
                <a role="menuitem" href="{{ route('rate-cards.show', $row->id) }}" class="flex items-center gap-2 rounded-md px-3 py-2 text-sm transition-colors hover:bg-accent">
                  <i data-lucide="eye" class="size-4"></i> View Rates
                </a>
                @if($canDelete)
                <button type="button" role="menuitem"
                  data-delete-rate
                  data-url="{{ route('rate-cards.destroy', $row->id) }}"
                  data-name="{{ $row->label() }}"
                  class="flex w-full items-center gap-2 rounded-md px-3 py-2 text-left text-sm text-destructive-text transition-colors hover:bg-accent">
                  <i data-lucide="trash-2" class="size-4"></i> Delete
                </button>
                @endif
              </div>
            </div>
          </td>
        </tr>
        @empty
        <tr>
          <td colspan="9" class="px-4 py-8 text-center text-muted-foreground">
            Nothing sent for rates yet.
            @if($canAdd)
              <a href="{{ route('rate-cards.create') }}" class="font-medium text-primary-text hover:underline">Send items to vendors</a>.
            @endif
          </td>
        </tr>
        @endforelse
      </tbody>
    </table>

    <!-- Pages: shown only when the rows don't fit on one page -->
    @if($rateRequests->hasPages())
    <div class="flex flex-wrap items-center justify-between gap-2 border-t border-border px-4 py-3 text-sm text-muted-foreground">
      <p>Showing {{ $rateRequests->firstItem() }} to {{ $rateRequests->lastItem() }} of {{ $rateRequests->total() }}</p>

      <div class="flex items-center gap-2">
        @if(!$rateRequests->onFirstPage())
        <a href="{{ $rateRequests->previousPageUrl() }}" class="flex h-10 items-center rounded-lg border border-input px-4 text-sm font-medium text-foreground transition-colors hover:bg-accent">
          Previous
        </a>
        @endif

        <span>Page {{ $rateRequests->currentPage() }} of {{ $rateRequests->lastPage() }}</span>

        @if($rateRequests->hasMorePages())
        <a href="{{ $rateRequests->nextPageUrl() }}" class="flex h-10 items-center rounded-lg border border-input px-4 text-sm font-medium text-foreground transition-colors hover:bg-accent">
          Next
        </a>
        @endif
      </div>
    </div>
    @endif
  </div>
  @endif

  <!-- Quotations declined for RFQ (no rates needed), at the bottom; Undo puts one back in "Not sent for rates yet" -->
  @if($declinedQuotations->isNotEmpty() || request('status') == 'declined')
  <h2 class="mt-6 flex items-center gap-2 text-base font-semibold text-foreground">
    Declined for RFQ
    <span class="status-badge not-verified">{{ $declinedQuotations->count() }}</span>
  </h2>
  <div class="list-table mt-2 overflow-x-auto">
    <table class="chart-table w-full text-sm">
      <thead class="border-b border-border bg-muted/40 text-xs uppercase text-muted-foreground">
        <tr>
          <th class="px-4 py-3 text-start font-semibold">S.No.</th>
          <th class="px-4 py-3 text-start font-semibold">Quotation / Title</th>
          <th class="px-4 py-3 text-start font-semibold">Date</th>
          <th class="px-4 py-3 text-start font-semibold">Client</th>
          <th class="px-4 py-3 text-start font-semibold">Declined On</th>
          <th class="px-4 py-3 text-end font-semibold">Items</th>
          <th class="px-4 py-3 text-end font-semibold">Amount</th>
          <th class="px-4 py-3 text-end font-semibold">RFQ</th>
        </tr>
      </thead>
      <tbody class="divide-y divide-border">
        @forelse($declinedQuotations as $quotation)
        <tr>
          <td class="px-4 py-3 text-muted-foreground">{{ $loop->iteration }}</td>
          <td class="whitespace-nowrap px-4 py-3 font-medium text-foreground">
            <a href="{{ route('quotations.show', $quotation->id) }}" class="hover:underline">{{ $quotation->docNo() }}</a>
          </td>
          <td class="whitespace-nowrap px-4 py-3 text-muted-foreground">{{ $quotation->quotation_date?->format('d-m-Y') }}</td>
          <td class="px-4 py-3 text-foreground">{{ $quotation->client?->name ?? '-' }}</td>
          <td class="whitespace-nowrap px-4 py-3 text-muted-foreground">{{ $quotation->rfq_declined_at?->format('d-m-Y h:i A') }}</td>
          <td class="px-4 py-3 text-end text-foreground">{{ $quotation->lines_count }}</td>
          <td class="whitespace-nowrap px-4 py-3 text-end text-foreground">₹{{ number_format($quotation->total_amount, 2) }}</td>
          <td class="px-4 py-3 text-end">
            @if($canAdd)
              <form action="{{ route('rate-cards.undecline', $quotation->id) }}" method="POST" class="inline">
                @csrf
                <button type="submit" class="inline-flex h-8 items-center gap-1.5 rounded-lg border border-input px-3 text-sm font-medium text-foreground transition-colors hover:bg-accent">
                  <i data-lucide="undo-2" class="size-4"></i> Undo
                </button>
              </form>
            @else
              <span class="status-badge not-verified">Declined</span>
            @endif
          </td>
        </tr>
        @empty
        <tr>
          <td colspan="8" class="px-4 py-8 text-center text-muted-foreground">No quotation declined for RFQ.</td>
        </tr>
        @endforelse
      </tbody>
    </table>
  </div>
  @endif

  <!-- Delete warning popup -->
  <div id="delete-rate-modal" class="fixed inset-0 z-50 hidden items-center justify-center bg-black/50 p-4" role="dialog" aria-modal="true" aria-labelledby="delete-rate-title">
    <form id="delete-rate-form" method="POST" class="w-full max-w-md rounded-xl border border-border bg-card p-6 text-foreground shadow-lg">
      @csrf
      @method('DELETE')

      <div class="flex items-start gap-3">
        <div class="flex size-10 shrink-0 items-center justify-center rounded-full text-destructive-text" style="background: color-mix(in oklch, var(--destructive) 12%, transparent)">
          <i data-lucide="triangle-alert" class="size-5"></i>
        </div>
        <div>
          <h2 id="delete-rate-title" class="text-lg font-semibold">Delete Rate Request?</h2>
          <p class="mt-1 text-sm text-muted-foreground">
            The rates vendors filled for <span id="delete-rate-name" class="font-medium text-foreground"></span> will be deleted,
            and their links will stop working. This cannot be undone.
          </p>
        </div>
      </div>

      <div class="mt-6 flex justify-end gap-2">
        <button type="button" data-delete-rate-cancel class="h-10 rounded-lg border border-input bg-background px-4 text-sm font-medium transition-colors hover:bg-accent">
          Cancel
        </button>
        <button type="submit" class="h-10 rounded-lg bg-destructive px-4 text-sm font-medium text-white">
          Delete
        </button>
      </div>
    </form>
  </div>

@endsection

@push('scripts')
<script>
  (function() {
    var modal = document.getElementById("delete-rate-modal");
    var form = document.getElementById("delete-rate-form");
    var nameEl = document.getElementById("delete-rate-name");

    function closeModal() {
      modal.classList.add("hidden");
      modal.classList.remove("flex");
    }

    document.addEventListener("click", function(e) {
      var btn = e.target.closest("[data-delete-rate]");
      if (btn) {
        // Close the row's options menu first (the layout's menu script closes on Esc)
        document.dispatchEvent(new KeyboardEvent("keydown", { key: "Escape" }));
        form.action = btn.dataset.url;
        nameEl.textContent = btn.dataset.name;
        modal.classList.remove("hidden");
        modal.classList.add("flex");
        return;
      }
      if (e.target.closest("[data-delete-rate-cancel]") || e.target === modal) closeModal();
    });

    document.addEventListener("keydown", function(e) {
      if (e.key === "Escape") closeModal();
    });
  })();
</script>
@endpush
