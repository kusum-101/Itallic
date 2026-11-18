@extends('layouts.app')

@section('title', 'Physical Stock')

@section('content')

  {{-- Physical Stock (StockVoucherController::physicalStock): one row per item / godown with
       Opening + In (Material Inward) - Out (Material Outward) = Book Stock, all dates.
       Physical Count: what was really counted in the godown; Difference = Count - Book Stock.
       FRONTEND ONLY for now: the counts are not saved, and filters work on this page only. --}}
  <div class="flex flex-wrap items-center justify-between gap-3">
    <div>
      <div class="flex items-center gap-2">
        @include('components.back', ['url' => route('dashboardUser')])
        <h1 class="text-xl font-bold tracking-tight text-foreground">Physical Stock</h1>
      </div>
      <p class="mt-0.5 text-sm text-muted-foreground">Stock in each godown: Opening + Inward - Outward. Count the godown and type what is really there.</p>
    </div>
  </div>

  <!-- Filters (on this page, no reload): all in one row, like the registers (filter-bar in public/css/custom.css) -->
  <div class="filter-bar mt-4 list-toolbar">
    <input
      type="search"
      id="filter-item"
      placeholder="Search item"
      aria-label="Search item"
      class="h-10 w-full rounded-lg border border-input bg-background px-3 text-sm outline-none focus:border-ring focus:ring-1 focus:ring-ring/20">

    <select id="filter-godown" aria-label="Godown" class="h-10 w-full rounded-lg border border-input bg-background px-3 text-sm">
      <option value="">All godowns</option>
      @foreach($godowns as $godown)
        <option value="{{ $godown->id }}">{{ $godown->name }}</option>
      @endforeach
    </select>

    <select id="filter-group" aria-label="Stock group" class="h-10 w-full rounded-lg border border-input bg-background px-3 text-sm">
      <option value="">All stock groups</option>
      @foreach($groups as $group)
        <option value="{{ $group }}">{{ $group }}</option>
      @endforeach
    </select>

    <label class="flex h-10 shrink-0 items-center gap-2 whitespace-nowrap text-sm text-foreground">
      <input type="checkbox" id="filter-difference" class="accent-primary">
      Only rows with a difference
    </label>
  </div>
  

  <!-- Stock table (scrolls sideways when the columns don't fit) -->
  <div class="list-table overflow-x-auto">
    <table class="chart-table w-full text-sm">
      <thead class="border-b border-border bg-muted/40 text-xs uppercase text-muted-foreground">
        <tr>
          <th class="px-4 py-3 text-start font-semibold">S.No.</th>
          <th class="px-4 py-3 text-start font-semibold">Item</th>
          <th class="whitespace-nowrap px-4 py-3 text-start font-semibold">Stock Group</th>
          <th class="px-4 py-3 text-start font-semibold">Godown</th>
          <th class="px-4 py-3 text-end font-semibold">Opening</th>
          <th class="px-4 py-3 text-end font-semibold">In</th>
          <th class="px-4 py-3 text-end font-semibold">Out</th>
          <th class="whitespace-nowrap px-4 py-3 text-end font-semibold">Book Stock</th>
          <th class="whitespace-nowrap px-4 py-3 text-start font-semibold">Physical Count</th>
          <th class="px-4 py-3 text-end font-semibold">Difference</th>
        </tr>
      </thead>

      <tbody id="stock-rows" class="divide-y divide-border">
        @forelse($rows as $row)
          @php
            $unit = $row['item']->unit;
            // The unit quantities are counted in (Pcs for "Box of 12 Pcs"): the count box and Difference use it
            $countUnit = $unit->quantityUnit();
          @endphp
          <tr data-stock-row
            data-item="{{ mb_strtolower($row['item']->name) }}"
            data-godown="{{ $row['godown_id'] }}"
            data-group="{{ $row['group'] }}"
            data-book="{{ $row['closing'] }}"
            data-symbol="{{ $countUnit->symbol }}"
            data-decimals="{{ $countUnit->decimals }}">
            <td class="px-4 py-3 text-muted-foreground" data-serial>{{ $loop->iteration }}</td>
            <td class="px-4 py-3 font-medium text-foreground">{{ $row['item']->name }}</td>
            <td class="px-4 py-3 text-muted-foreground">{{ $row['group'] }}</td>
            <td class="whitespace-nowrap px-4 py-3 text-foreground">{{ $row['godown'] }}</td>
            <td class="whitespace-nowrap px-4 py-3 text-end text-muted-foreground">{{ $unit->formatQuantity($row['opening']) }}</td>
            <td class="whitespace-nowrap px-4 py-3 text-end text-success-text">{{ $row['in'] > 0 ? '+ ' . $unit->formatQuantity($row['in']) : '-' }}</td>
            <td class="whitespace-nowrap px-4 py-3 text-end text-destructive-text">{{ $row['out'] > 0 ? '- ' . $unit->formatQuantity($row['out']) : '-' }}</td>
            <td class="whitespace-nowrap px-4 py-3 text-end font-semibold {{ $row['closing'] < 0 ? 'text-destructive-text' : 'text-foreground' }}">{{ $unit->formatQuantity($row['closing']) }}</td>
            <td class="px-4 py-3">
              <div class="flex items-center gap-2">
                <input
                  type="number"
                  data-count
                  min="0"
                  step="{{ $countUnit->decimals ? number_format(1 / pow(10, $countUnit->decimals), $countUnit->decimals) : 1 }}"
                  placeholder="Count"
                  aria-label="Physical count of {{ $row['item']->name }} in {{ $row['godown'] }}"
                  class="h-9 w-28 rounded-lg border border-input bg-background px-3 text-end text-sm outline-none focus:border-ring focus:ring-1 focus:ring-ring/20">
                <span class="text-xs text-muted-foreground">{{ $countUnit->symbol }}</span>
              </div>
            </td>
            <td class="whitespace-nowrap px-4 py-3 text-end font-medium text-muted-foreground" data-difference>-</td>
          </tr>
        @empty
          <tr>
            <td colspan="10" class="px-4 py-10 text-center text-muted-foreground">
              No stock yet. Add opening stock on an item, or a Material Inward.
            </td>
          </tr>
        @endforelse

        @if($rows->isNotEmpty())
          {{-- Shown by the script when the filters hide every row --}}
          <tr id="no-match" hidden>
            <td colspan="10" class="px-4 py-10 text-center text-muted-foreground">No rows match the filters.</td>
          </tr>
        @endif
      </tbody>
    </table>
  </div>

  @if($rows->isNotEmpty())
  <!-- Summary of the counts typed so far, and the (not yet working) save -->
  <div class="mt-4 flex flex-wrap items-center justify-between gap-3">
    <p id="count-summary" class="text-sm text-muted-foreground">No counts typed yet.</p>
    <div class="flex flex-wrap gap-2">
      <button type="button" id="count-clear" class="rounded-lg border border-input px-4 py-2 text-sm font-medium text-foreground transition-colors hover:bg-accent">
        Clear Counts
      </button>
      <button type="button" id="count-save" class="rounded-lg bg-primary px-4 py-2 text-sm font-medium text-primary-foreground transition-colors hover:bg-primary/90">
        Save Counts
      </button>
    </div>
  </div>
  <p id="count-message" class="mt-2 text-sm text-muted-foreground" hidden></p>
  @endif

@endsection

@push('scripts')
<script>
  // Physical count: Difference = Count - Book Stock (green = more than the books, red = short),
  // the filters, and the summary. Nothing here is saved yet.
  (function() {
    var rows = Array.prototype.slice.call(document.querySelectorAll("[data-stock-row]"));
    if (!rows.length) return;

    var search = document.getElementById("filter-item");
    var godown = document.getElementById("filter-godown");
    var group = document.getElementById("filter-group");
    var onlyDifference = document.getElementById("filter-difference");
    var noMatch = document.getElementById("no-match");
    var summary = document.getElementById("count-summary");
    var message = document.getElementById("count-message");

    function format(value, row) {
      return value.toLocaleString("en-IN", { maximumFractionDigits: Number(row.dataset.decimals || 0) }) + " " + row.dataset.symbol;
    }

    // The row's difference, or null when no count is typed
    function difference(row) {
      var input = row.querySelector("[data-count]");
      if (input.value === "") return null;
      return Math.round(((parseFloat(input.value) || 0) - Number(row.dataset.book)) * 10000) / 10000;
    }

    function showDifference(row) {
      var cell = row.querySelector("[data-difference]");
      var diff = difference(row);

      if (diff === null) {
        cell.textContent = "-";
        cell.className = "whitespace-nowrap px-4 py-3 text-end font-medium text-muted-foreground";
      } else if (diff === 0) {
        cell.textContent = "Matches";
        cell.className = "whitespace-nowrap px-4 py-3 text-end font-medium text-success-text";
      } else {
        cell.textContent = (diff > 0 ? "+ " + format(diff, row) + " excess" : "- " + format(-diff, row) + " short");
        cell.className = "whitespace-nowrap px-4 py-3 text-end font-medium " + (diff > 0 ? "text-success-text" : "text-destructive-text");
      }
    }

    function applyFilters() {
      var text = search.value.trim().toLowerCase();
      var shown = 0;

      rows.forEach(function(row) {
        var diff = difference(row);
        var visible = (!text || row.dataset.item.indexOf(text) !== -1)
          && (!godown.value || row.dataset.godown === godown.value)
          && (!group.value || row.dataset.group === group.value)
          && (!onlyDifference.checked || (diff !== null && diff !== 0));

        row.hidden = !visible;
        if (visible) row.querySelector("[data-serial]").textContent = ++shown;
      });

      noMatch.hidden = shown > 0;
    }

    function updateSummary() {
      var counted = 0, matched = 0, short = 0, excess = 0;

      rows.forEach(function(row) {
        var diff = difference(row);
        if (diff === null) return;
        counted++;
        if (diff === 0) matched++;
        else if (diff < 0) short++;
        else excess++;
      });

      summary.textContent = counted
        ? "Counted " + counted + " of " + rows.length + " rows: " + matched + " match, " + short + " short, " + excess + " excess."
        : "No counts typed yet.";
    }

    rows.forEach(function(row) {
      row.querySelector("[data-count]").addEventListener("input", function() {
        showDifference(row);
        updateSummary();
        if (onlyDifference.checked) applyFilters();
      });
    });

    [search, godown, group].forEach(function(el) { el.addEventListener("input", applyFilters); });
    onlyDifference.addEventListener("change", applyFilters);

    document.getElementById("count-clear").addEventListener("click", function() {
      rows.forEach(function(row) {
        row.querySelector("[data-count]").value = "";
        showDifference(row);
      });
      updateSummary();
      applyFilters();
      message.hidden = true;
    });

    document.getElementById("count-save").addEventListener("click", function() {
      message.textContent = "Saving the counts is not ready yet, so nothing was saved.";
      message.hidden = false;
    });
  })();
</script>
@endpush
