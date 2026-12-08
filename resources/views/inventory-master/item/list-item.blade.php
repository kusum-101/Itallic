@extends('layouts.app')

@section('title', 'List Items')

@section('content')

  <!-- Page heading -->
  <div class="flex flex-wrap items-center justify-between gap-3">
    <div>
      <div class="flex items-center gap-2">
        @include('components.back', ['url' => route('dashboardUser')])
        <h1 class="text-xl font-bold tracking-tight text-foreground">List Items</h1>
      </div>
      <p class="mt-0.5 text-sm text-muted-foreground">
        Total : {{ $items->count() }}
        · Opening Stock Value : {{ number_format($items->sum('openings_sum_value'), 2) }}
      </p>
    </div>
  </div>

  <!-- Success / error message (e.g. after adding, editing or deleting an item) -->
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

  <!-- Filters: everything in a single line (scrolls sideways on narrow screens instead of wrapping) -->
  <form action="{{ route('items.index') }}" method="GET" class="mt-4 flex flex-nowrap items-center gap-2 overflow-x-auto list-toolbar">

    <input
      type="text"
      name="name"
      value="{{ request('name') }}"
      placeholder="Item Name"
      class="h-10 w-44 shrink-0 rounded-lg border border-input bg-background px-3 text-sm outline-none focus:border-ring focus:ring-1 focus:ring-ring/20">

    <select name="stock_group" class="h-10 w-44 shrink-0 rounded-lg border border-input bg-background px-3 text-sm">
      <option value="">Stock Group</option>
      <option value="primary" @selected(request('stock_group') == 'primary')>Primary</option>
      @foreach($stockGroupOptions as $option)
        <option value="{{ $option->id }}" @selected(request('stock_group') == $option->id)>{{ $option->name }}</option>
      @endforeach
    </select>

    <select name="stock_category" class="h-10 w-44 shrink-0 rounded-lg border border-input bg-background px-3 text-sm">
      <option value="">Stock Category</option>
      @foreach($stockCategoryOptions as $option)
        <option value="{{ $option->id }}" @selected(request('stock_category') == $option->id)>{{ $option->name }}</option>
      @endforeach
    </select>

    <button type="submit" class="h-10 shrink-0 rounded-lg bg-primary px-4 text-sm font-medium text-primary-foreground transition-colors hover:bg-primary/90">
      Search
    </button>
    <a href="{{ route('items.index') }}" class="flex h-10 shrink-0 items-center rounded-lg border border-input px-4 text-sm font-medium text-foreground transition-colors hover:bg-accent">
      Reset
    </a>
    <a href="{{ route('items.create') }}" class="flex h-10 shrink-0 items-center gap-1.5 rounded-lg bg-primary px-4 text-sm font-medium text-primary-foreground transition-colors hover:bg-primary/90">
      <i data-lucide="plus" class="size-4"></i> Add
    </a>

  </form>

  <!-- Items table -->
  <div class="list-table overflow-x-auto">
    <table class="chart-table w-full text-sm">

      <thead class="border-b border-border bg-muted/40 text-xs uppercase text-muted-foreground">
        <tr>
          <th class="px-4 py-3 text-start font-semibold">S.No.</th>
          <th class="px-4 py-3 text-start font-semibold">Item</th>
          <th class="px-4 py-3 text-start font-semibold">Stock Group</th>
          <th class="px-4 py-3 text-start font-semibold">Stock Category</th>
          <th class="px-4 py-3 text-start font-semibold">HSN Code</th>
          <th class="px-4 py-3 text-start font-semibold">GST %</th>
          <th class="px-4 py-3 text-end font-semibold">Sales Rate</th>
          <th class="px-4 py-3 text-end font-semibold">Purchase Rate</th>
          <th class="px-4 py-3 text-end font-semibold">Opening Qty</th>
          <th class="px-4 py-3 text-end font-semibold">Opening Value</th>
          <th class="px-4 py-3 text-start font-semibold">Created Date</th>
          <th class="px-4 py-3 text-end font-semibold">Actions</th>
        </tr>
      </thead>

      <tbody class="divide-y divide-border">

        {{-- One row for each item. If there is none, the @empty part runs --}}
        @forelse($items as $item)
        <tr>
          <td class="px-4 py-3 text-muted-foreground">{{ $loop->iteration }}</td>
          <td class="px-4 py-3 font-medium text-foreground">{{ $item->name }}</td>
          <td class="px-4 py-3 text-muted-foreground">{{ $item->stockGroup->name ?? 'Primary' }}</td>
          <td class="px-4 py-3 text-muted-foreground">{{ $item->stockCategory->name ?? '-' }}</td>
          <td class="px-4 py-3 text-muted-foreground">{{ $item->hsn_code ?? '-' }}</td>
          <td class="px-4 py-3 text-muted-foreground">{{ isset($item->gst_percent) ? (float) $item->gst_percent . '%' : '-' }}</td>
          <td class="px-4 py-3 text-end text-muted-foreground whitespace-nowrap">{{ isset($item->sales_rate) ? '₹' . number_format($item->sales_rate, 2) : '-' }}</td>
          <td class="px-4 py-3 text-end text-muted-foreground whitespace-nowrap">{{ isset($item->purchase_rate) ? '₹' . number_format($item->purchase_rate, 2) : '-' }}</td>
          {{-- Quantity with the unit's decimal places (12.500 Kg), or split for a compound unit (1 Box 6 Pcs) --}}
          <td class="px-4 py-3 text-end text-muted-foreground whitespace-nowrap">{{ $item->unit->formatQuantity($item->openings_sum_quantity ?? 0) }}</td>
          <td class="px-4 py-3 text-end text-muted-foreground">{{ number_format($item->openings_sum_value ?? 0, 2) }}</td>
          <td class="px-4 py-3 text-muted-foreground">{{ $item->created_at->format('d-m-Y h:i A') }}</td>

          <!-- Options for this item: options button opens a small menu -->
          <td class="px-4 py-3">
            <div class="flex justify-end" data-action-menu>
              <button type="button" data-action-menu-toggle aria-haspopup="menu" aria-expanded="false" aria-label="Actions" class="action-menu-toggle">
                <i data-lucide="sliders-horizontal" class="size-4"></i>
              </button>
              <div data-action-menu-panel role="menu" class="fixed z-50 hidden min-w-48 rounded-lg border border-border bg-popover p-1 text-popover-foreground shadow-lg">
                  <a role="menuitem" href="{{ route('items.edit', $item->id) }}" class="flex items-center gap-2 rounded-md px-3 py-2 text-sm transition-colors hover:bg-accent">
                    <i data-lucide="pencil" class="size-4"></i> Edit
                  </a>
                  {{-- Opens Add Item filled with this item's details and opening stock --}}
                  <a role="menuitem" href="{{ route('items.create', ['copy' => $item->id]) }}" class="flex items-center gap-2 rounded-md px-3 py-2 text-sm transition-colors hover:bg-accent">
                    <i data-lucide="copy" class="size-4"></i> Copy
                  </a>
                  <button type="button" role="menuitem"
                    data-delete-item
                    data-url="{{ route('items.destroy', $item->id) }}"
                    data-name="{{ $item->name }}"
                    class="flex w-full items-center gap-2 rounded-md px-3 py-2 text-left text-sm text-destructive-text transition-colors hover:bg-accent">
                    <i data-lucide="trash-2" class="size-4"></i> Delete
                  </button>
              </div>
            </div>
          </td>
        </tr>
        @empty
        <tr>
          <td colspan="12" class="px-4 py-8 text-center text-muted-foreground">No items found.</td>
        </tr>
        @endforelse

      </tbody>
    </table>
  </div>

  <!-- Delete warning popup: opened by a row's "Delete" option, asks before deleting -->
  <div id="delete-item-modal" class="fixed inset-0 z-50 hidden items-center justify-center bg-black/50 p-4" role="dialog" aria-modal="true" aria-labelledby="delete-item-title">
    <form id="delete-item-form" method="POST" class="w-full max-w-md rounded-xl border border-border bg-card p-6 text-foreground shadow-lg">
      @csrf
      @method('DELETE')

      <div class="flex items-start gap-3">
        <div class="flex size-10 shrink-0 items-center justify-center rounded-full text-destructive-text" style="background: color-mix(in oklch, var(--destructive) 12%, transparent)">
          <i data-lucide="triangle-alert" class="size-5"></i>
        </div>
        <div>
          <h2 id="delete-item-title" class="text-lg font-semibold">Delete Item?</h2>
          <p class="mt-1 text-sm text-muted-foreground">
            Are you sure you want to delete <span id="delete-item-name" class="font-medium text-foreground"></span>?
            Its opening stock is deleted too. This cannot be undone.
          </p>
        </div>
      </div>

      <div class="mt-6 flex justify-end gap-2">
        <button type="button" data-delete-item-cancel class="h-10 rounded-lg border border-input bg-background px-4 text-sm font-medium transition-colors hover:bg-accent">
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
    var modal = document.getElementById("delete-item-modal");
    var form = document.getElementById("delete-item-form");
    var nameEl = document.getElementById("delete-item-name");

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
      var btn = e.target.closest("[data-delete-item]");
      if (btn) {
        // Close the row's options menu first (the layout's menu script closes on Esc)
        document.dispatchEvent(new KeyboardEvent("keydown", { key: "Escape" }));
        openModal(btn.dataset.url, btn.dataset.name);
        return;
      }
      // Cancel button, or a click on the dark area outside the box, closes it
      if (e.target.closest("[data-delete-item-cancel]") || e.target === modal) closeModal();
    });

    document.addEventListener("keydown", function(e) {
      if (e.key === "Escape") closeModal();
    });
  })();
</script>
@endpush
