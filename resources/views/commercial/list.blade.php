@extends('layouts.app')

@section('title', $doc['plural'])

@section('content')

  {{-- List page of Quotations, Sales Orders, Purchase Orders or Work Orders (CommercialController::index; $doc says which one).
       Quotations: each one's Sales Order, or "Make Sales Order". Sales Orders: the quotation each was made from, and its sale. --}}
  @php
    $isQuotation = $doc['route'] == 'quotations';
    $isSalesOrder = $doc['route'] == 'sales-orders';
    // Status badge colours (qt-status, public/css/custom.css)
    $statusColor = [
        'Approval Awaited' => '#d89b2b',
        'Approved'         => 'var(--success)',
        'Open'             => 'var(--primary)',
        'In Progress'      => '#d89b2b',
        'Completed'        => 'var(--success)',
        'Rejected'         => 'var(--destructive)',
        'Cancelled'        => 'var(--muted-foreground)',
        // Purchase Order
        'Draft'              => 'var(--muted-foreground)',
        'Sent to Supplier'   => 'var(--primary)',
        'Partially Received' => '#d89b2b',
        'Received'           => 'var(--success)',
        // Work Order
        'Issued'             => 'var(--primary)',
    ];
    $closedQuotation = \App\Http\Controllers\Voucher\SalesOrderController::CLOSED_QUOTATION;
  @endphp

  <!-- Page heading -->
  <div class="flex flex-wrap items-center justify-between gap-3">
    <div>
      <div class="flex items-center gap-2">
        @include('components.back', ['url' => route('dashboardUser')])
        <h1 class="text-xl font-bold tracking-tight text-foreground">{{ $doc['plural'] }}</h1>
      </div>
      <p class="mt-0.5 text-sm text-muted-foreground">Total : {{ $records->count() }}</p>
    </div>
    <div class="flex flex-wrap gap-2">
      {{-- Quotations <-> Sales Orders --}}
      @if($isQuotation)
        <a href="{{ route('sales-orders.index') }}" class="flex h-9 items-center gap-1.5 rounded-lg border border-input px-3 text-sm font-medium text-foreground transition-colors hover:bg-accent">
          <i data-lucide="file-spreadsheet" class="size-4"></i> Sales Orders
        </a>
      @elseif($isSalesOrder)
        <a href="{{ route('quotations.index') }}" class="flex h-9 items-center gap-1.5 rounded-lg border border-input px-3 text-sm font-medium text-foreground transition-colors hover:bg-accent">
          <i data-lucide="scroll-text" class="size-4"></i> Quotations
        </a>
      @endif
    </div>
  </div>

  <!-- Success / error message (after saving, updating or deleting) -->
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

  {{-- Saved, but something to check (e.g. a Purchase Order line not in its item's unit) --}}
  @if(session('warning'))
  <div class="mt-4 flex items-start gap-2 rounded-lg border border-border px-4 py-3" style="background: color-mix(in oklch, #f59e0b 12%, transparent)">
    <i data-lucide="triangle-alert" class="mt-0.5 size-4 shrink-0" style="color: #d97706"></i>
    <p class="text-sm text-foreground">{{ session('warning') }}</p>
  </div>
  @endif

  <!-- Filters: everything in a single line (scrolls sideways on narrow screens instead of wrapping) -->
  <form action="{{ route($doc['route'] . '.index') }}" method="GET" class="mt-4 flex flex-nowrap items-center gap-2 overflow-x-auto list-toolbar">
    <input
      type="text"
      name="search"
      value="{{ request('search') }}"
      placeholder="{{ $doc['noLabel'] }}, {{ $doc['partyShort'] }} or {{ $doc['refLabel'] }}"
      class="h-10 w-56 shrink-0 rounded-lg border border-input bg-background px-3 text-sm outline-none focus:border-ring focus:ring-1 focus:ring-ring/20">

    <select name="status" aria-label="Status" class="h-10 w-44 shrink-0 rounded-lg border border-input bg-background px-3 text-sm">
      <option value="">All Status</option>
      @foreach($doc['statuses'] as $status)
        <option @selected(request('status') == $status)>{{ $status }}</option>
      @endforeach
    </select>

    {{-- The label sits inside the box, so it is clear which date is which (filter-date in public/css/custom.css) --}}
    <label class="filter-date shrink-0" title="Entries on or after this date">
      <span>From</span>
      <input type="date" name="from" value="{{ request('from') }}" aria-label="From date">
    </label>
    <label class="filter-date shrink-0" title="Entries up to this date">
      <span>To</span>
      <input type="date" name="to" value="{{ request('to') }}" aria-label="To date">
    </label>

    <button type="submit" class="h-10 shrink-0 rounded-lg bg-primary px-4 text-sm font-medium text-primary-foreground transition-colors hover:bg-primary/90">
      Search
    </button>
    <a href="{{ route($doc['route'] . '.index') }}" class="flex h-10 shrink-0 items-center rounded-lg border border-input px-4 text-sm font-medium text-foreground transition-colors hover:bg-accent">
      Reset
    </a>
    <a href="{{ route($doc['route'] . '.create') }}" class="flex h-10 shrink-0 items-center gap-1.5 rounded-lg bg-primary px-4 text-sm font-medium text-primary-foreground transition-colors hover:bg-primary/90">
      <i data-lucide="plus" class="size-4"></i> Add
    </a>
  </form>

  <!-- The table -->
  <div class="list-table overflow-x-auto">
    <table class="chart-table w-full text-sm">

      <thead class="border-b border-border bg-muted/40 text-xs uppercase text-muted-foreground">
        <tr>
          <th class="px-4 py-3 text-start font-semibold">S.No.</th>
          <th class="px-4 py-3 text-start font-semibold">{{ $doc['noLabel'] }}</th>
          <th class="px-4 py-3 text-start font-semibold">Date</th>
          <th class="px-4 py-3 text-start font-semibold">{{ $doc['party'] }}</th>
          <th class="px-4 py-3 text-start font-semibold">{{ $doc['refLabel'] }}</th>
          <th class="px-4 py-3 text-start font-semibold">{{ $doc['secondDateLabel'] }}</th>
          <th class="px-4 py-3 text-start font-semibold">Status</th>
          <th class="px-4 py-3 text-end font-semibold">Total (₹)</th>
          @if($isQuotation || $isSalesOrder)
            <th class="px-4 py-3 text-start font-semibold">{{ $isQuotation ? 'Sales Order' : 'Quotation' }}</th>
          @endif
          @if($isSalesOrder)
            <th class="px-4 py-3 text-start font-semibold">Sale</th>
          @endif
          <th class="px-4 py-3 text-start font-semibold">Created By</th>
          <th class="px-4 py-3 text-end font-semibold">Actions</th>
        </tr>
      </thead>

      <tbody class="divide-y divide-border">

        {{-- One row for each. If there is none, the @empty part runs --}}
        @forelse($records as $record)
        @php
          $order = $isQuotation ? $record->salesOrder : null;
          $canMakeOrder = $isQuotation && !$order && !in_array($record->status, $closedQuotation);
          // Sales Order: its sale, or "Make Sale" (not for a Cancelled order)
          $sale = $isSalesOrder ? $record->sale : null;
          $canMakeSale = $isSalesOrder && !$sale && $record->status != 'Cancelled';
        @endphp
        <tr>
          <td class="px-4 py-3 text-muted-foreground">{{ $loop->iteration }}</td>
          <td class="px-4 py-3 font-mono font-medium">
            <a href="{{ route($doc['route'] . '.show', $record->id) }}" class="text-primary-text hover:underline">{{ $record->docNo() }}</a>
          </td>
          <td class="px-4 py-3 text-muted-foreground">{{ $record->docDate()->format('d-m-Y') }}</td>
          <td class="px-4 py-3 font-medium text-foreground">{{ $record->client->name ?? '-' }}</td>
          <td class="px-4 py-3 text-muted-foreground">{{ $record->po_no ?: '-' }}</td>
          <td class="px-4 py-3 text-muted-foreground">{{ $record->secondDate()->format('d-m-Y') }}</td>
          <td class="px-4 py-3">
            <span class="qt-status" style="--status: {{ $statusColor[$record->status] ?? 'var(--muted-foreground)' }}">{{ $record->status }}</span>
          </td>
          <td class="px-4 py-3 text-end font-medium text-foreground">{{ number_format($record->total_amount, 2) }}</td>

          {{-- Quotation: its Sales Order, or the button to make one. Sales Order: its quotation --}}
          @if($isQuotation || $isSalesOrder)
          <td class="px-4 py-3">
            @if($isQuotation)
              @if($order)
                <a href="{{ route('sales-orders.show', $order->id) }}" class="font-mono text-primary-text hover:underline">{{ $order->docNo() }}</a>
              @elseif($canMakeOrder)
                <a href="{{ route('sales-orders.create', ['quotation' => $record->id]) }}" class="qt-make-order">
                  <i data-lucide="arrow-right-circle" class="size-4"></i> Make Sales Order
                </a>
              @else
                <span class="text-muted-foreground">-</span>
              @endif
            @else
              @if($record->quotation)
                <a href="{{ route('quotations.show', $record->quotation->id) }}" class="font-mono text-primary-text hover:underline">{{ $record->quotation->docNo() }}</a>
              @else
                <span class="text-muted-foreground">-</span>
              @endif
            @endif
          </td>
          @endif

          @if($isSalesOrder)
          <td class="px-4 py-3">
            @if($sale)
              <a href="{{ route('sales.show', $sale->id) }}" class="font-mono text-primary-text hover:underline">{{ $sale->voucher_no }}</a>
            @elseif($canMakeSale)
              <a href="{{ route('sales', ['sales_order' => $record->id]) }}" class="qt-make-order">
                <i data-lucide="arrow-right-circle" class="size-4"></i> Make Sale
              </a>
            @else
              <span class="text-muted-foreground">-</span>
            @endif
          </td>
          @endif

          <td class="px-4 py-3 text-muted-foreground">{{ $record->creator->name ?? '-' }}</td>

          <!-- Options: options button opens a small menu -->
          <td class="px-4 py-3">
            <div class="flex justify-end" data-action-menu>
              <button type="button" data-action-menu-toggle aria-haspopup="menu" aria-expanded="false" aria-label="Actions" class="action-menu-toggle">
                <i data-lucide="sliders-horizontal" class="size-4"></i>
              </button>
              <div data-action-menu-panel role="menu" class="fixed z-50 hidden min-w-48 rounded-lg border border-border bg-popover p-1 text-popover-foreground shadow-lg">
                <a role="menuitem" href="{{ route($doc['route'] . '.show', $record->id) }}" class="flex items-center gap-2 rounded-md px-3 py-2 text-sm transition-colors hover:bg-accent">
                  <i data-lucide="eye" class="size-4"></i> View / Print
                </a>
                <a role="menuitem" href="{{ route($doc['route'] . '.edit', $record->id) }}" class="flex items-center gap-2 rounded-md px-3 py-2 text-sm transition-colors hover:bg-accent">
                  <i data-lucide="pencil" class="size-4"></i> Edit
                </a>
                @if($canMakeOrder)
                <a role="menuitem" href="{{ route('sales-orders.create', ['quotation' => $record->id]) }}" class="flex items-center gap-2 rounded-md px-3 py-2 text-sm transition-colors hover:bg-accent">
                  <i data-lucide="file-spreadsheet" class="size-4"></i> Make Sales Order
                </a>
                @endif
                @if($canMakeSale)
                <a role="menuitem" href="{{ route('sales', ['sales_order' => $record->id]) }}" class="flex items-center gap-2 rounded-md px-3 py-2 text-sm transition-colors hover:bg-accent">
                  <i data-lucide="receipt" class="size-4"></i> Make Sale
                </a>
                @endif
                <button type="button" role="menuitem"
                  data-delete-record
                  data-url="{{ route($doc['route'] . '.destroy', $record->id) }}"
                  data-name="{{ $record->docNo() }}"
                  class="flex w-full items-center gap-2 rounded-md px-3 py-2 text-left text-sm text-destructive-text transition-colors hover:bg-accent">
                  <i data-lucide="trash-2" class="size-4"></i> Delete
                </button>
              </div>
            </div>
          </td>
        </tr>
        @empty
        <tr>
          <td colspan="{{ $isSalesOrder ? 12 : ($isQuotation ? 11 : 10) }}" class="px-4 py-8 text-center text-muted-foreground">No {{ strtolower($doc['plural']) }} found.</td>
        </tr>
        @endforelse

      </tbody>
    </table>
  </div>

  <!-- Delete warning popup: opened by a row's "Delete" option, asks before deleting -->
  <div id="delete-record-modal" class="fixed inset-0 z-50 hidden items-center justify-center bg-black/50 p-4" role="dialog" aria-modal="true" aria-labelledby="delete-record-title">
    <form id="delete-record-form" method="POST" class="w-full max-w-md rounded-xl border border-border bg-card p-6 text-foreground shadow-lg">
      @csrf
      @method('DELETE')

      <div class="flex items-start gap-3">
        <div class="flex size-10 shrink-0 items-center justify-center rounded-full text-destructive-text" style="background: color-mix(in oklch, var(--destructive) 12%, transparent)">
          <i data-lucide="triangle-alert" class="size-5"></i>
        </div>
        <div>
          <h2 id="delete-record-title" class="text-lg font-semibold">Delete {{ $doc['label'] }}?</h2>
          <p class="mt-1 text-sm text-muted-foreground">
            Are you sure you want to delete <span id="delete-record-name" class="font-medium text-foreground"></span>?
            Its lines, terms and documents are deleted too. This cannot be undone.
          </p>
        </div>
      </div>

      <div class="mt-6 flex justify-end gap-2">
        <button type="button" data-delete-record-cancel class="h-10 rounded-lg border border-input bg-background px-4 text-sm font-medium transition-colors hover:bg-accent">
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
    var modal = document.getElementById("delete-record-modal");
    var form = document.getElementById("delete-record-form");
    var nameEl = document.getElementById("delete-record-name");

    function openModal(url, name) {
      form.action = url;
      nameEl.textContent = '"' + name + '"';
      modal.classList.remove("hidden");
      modal.classList.add("flex");
    }

    function closeModal() {
      modal.classList.add("hidden");
      modal.classList.remove("flex");
    }

    document.addEventListener("click", function(e) {
      var btn = e.target.closest("[data-delete-record]");
      if (btn) {
        // Close the row's options menu first (the layout's menu script closes on Esc)
        document.dispatchEvent(new KeyboardEvent("keydown", { key: "Escape" }));
        openModal(btn.dataset.url, btn.dataset.name);
        return;
      }
      // Cancel button, or a click on the dark area outside the box, closes it
      if (e.target.closest("[data-delete-record-cancel]") || e.target === modal) closeModal();
    });

    document.addEventListener("keydown", function(e) {
      if (e.key === "Escape") closeModal();
    });
  })();
</script>
@endpush
