@extends('layouts.app')

@section('title', 'Chart of Accounts')

@section('content')

  @php
    // An amount in its own column: plus = Dr, minus = Cr, zero = blank (like Tally)
    $dr = fn ($amount) => $amount > 0 ? number_format($amount, 2) : '';
    $cr = fn ($amount) => $amount < 0 ? number_format(-$amount, 2) : '';
    $difference = $totalDr - $totalCr;
  @endphp

  <!-- Page heading -->
  <div class="flex flex-wrap items-center justify-between gap-3">
    <div>
      <div class="flex items-center gap-2">
        @include('components.back', ['url' => route('dashboardUser')])
        <h1 class="text-xl font-bold tracking-tight text-foreground">Chart of Accounts</h1>
      </div>
      <p class="mt-0.5 text-sm text-muted-foreground">{{ $totalGroups }} groups · {{ $totalLedgers }} ledgers</p>
    </div>
    <div class="flex flex-wrap gap-2">
      <a href="{{ route('ledgers.create') }}" class="flex h-9 items-center gap-1.5 rounded-lg border border-input px-3 text-sm font-medium text-foreground transition-colors hover:bg-accent">
        <i data-lucide="plus" class="size-4"></i> Add Ledger
      </a>
      <a href="{{ route('groups.create') }}" class="flex h-9 items-center gap-1.5 rounded-lg bg-primary px-3 text-sm font-medium text-primary-foreground transition-colors hover:bg-primary/90">
        <i data-lucide="plus" class="size-4"></i> Add Group
      </a>
    </div>
  </div>

  <div class="mt-4 rounded-xl border border-border bg-card">
    <!-- Toolbar: search, groups only / with ledgers, open / close all -->
    <div class="flex flex-wrap items-center justify-between gap-2 border-b border-border p-3">
      <div class="flex h-9 w-full items-center gap-2 rounded-lg border border-input bg-background px-3 sm:w-64">
        <i data-lucide="search" class="size-4 shrink-0 text-muted-foreground"></i>
        <input type="text" id="chart-search" autocomplete="off" placeholder="Search group or ledger" class="h-full w-full bg-transparent text-sm outline-none placeholder:text-muted-foreground">
      </div>
      <div class="flex flex-wrap items-center gap-2">
        <label class="flex h-9 cursor-pointer items-center gap-2 rounded-lg border border-input px-3 text-sm font-medium text-foreground">
          <input type="checkbox" id="chart-show-ledgers" checked class="size-4 accent-[var(--primary)]">
          Show ledgers
        </label>
        
        <button type="button" data-expand-all class="h-9 rounded-lg border border-input px-3 text-sm font-medium text-foreground transition-colors hover:bg-accent">Expand all</button>
        <button type="button" data-collapse-all class="h-9  rounded-lg border border-input px-3 text-sm font-medium text-foreground transition-colors hover:bg-accent">Collapse all</button>

        
      </div>
    </div>

    <div class="overflow-x-auto">
      <table class="chart-table coa-table min-w-full text-sm">
        <thead>
          <tr>
            <th>Particulars</th>
            <th class="w-40 text-end">Opening Dr</th>
            <th class="w-40 text-end">Opening Cr</th>
            <th class="w-44 text-end">Actions</th>
          </tr>
        </thead>
        <tbody id="chart-rows">
          @foreach ($sections as $section)
            {{-- Section heading: Liabilities / Assets (Balance Sheet), Income / Expenses (Profit & Loss) --}}
            <tr class="coa-section" data-section>
              <td>
                <span class="font-semibold uppercase tracking-wide">{{ $section['nature'] }}</span>
                <span class="ms-2 text-xs text-muted-foreground">{{ $section['report'] }}</span>
              </td>
              <td class="text-end font-semibold tabular-nums">{{ $dr($section['total']) }}</td>
              <td class="text-end font-semibold tabular-nums">{{ $cr($section['total']) }}</td>
              <td></td>
            </tr>
            
            @foreach ($section['rows'] as $row)
              @if ($row['kind'] == 'group')
                @php $group = $row['group']; @endphp
                {{-- data-parent: the group above it in the tree, used to open / close what is under a group --}}
                <tr data-id="g{{ $group->id }}" data-parent="{{ $group->parent_id ? 'g' . $group->parent_id : '' }}" data-name="{{ strtolower($group->name) }}" class="coa-group">
                  <td>
                    <div class="flex items-center gap-1" style="padding-left: {{ $row['depth'] * 1.5 }}rem">
                      @if ($row['children'])
                        <button type="button" data-toggle-row class="chart-toggle" aria-expanded="true" aria-label="Show what is under {{ $group->name }}">
                          <i data-lucide="chevron-down" class="size-4"></i>
                        </button>
                      @else
                        <span class="inline-block w-7"></span>
                      @endif
                      <i data-lucide="folder" class="size-4 shrink-0 text-primary"></i>
                      <span class="{{ $row['depth'] ? 'font-medium' : 'font-semibold' }} text-foreground">{{ $group->name }}</span>
                      @unless ($group->is_primary)
                        <span class="ms-1 rounded bg-muted px-1.5 py-0.5 text-[10px] font-medium text-muted-foreground">Custom</span>
                      @endunless
                    </div>
                  </td>
                  <td class="text-end font-medium tabular-nums">{{ $dr($row['total']) }}</td>
                  <td class="text-end font-medium tabular-nums">{{ $cr($row['total']) }}</td>
                  <td class="whitespace-nowrap text-end">
                    <a href="{{ route('ledgers.create', ['group' => $group->id]) }}" class="text-primary hover:underline" title="Add a ledger in {{ $group->name }}">Ledger</a>
                    <span class="px-1 text-muted-foreground/50">|</span>
                    <a href="{{ route('groups.create', ['parent' => $group->id]) }}" class="text-primary hover:underline" title="Add a sub-group under {{ $group->name }}">Subgroup</a>
                    @unless ($group->is_primary)
                      <span class="px-1 text-muted-foreground/50">|</span>
                      <a href="{{ route('groups.edit', $group->id) }}" class="text-primary hover:underline">Edit</a>
                    @endunless
                  </td>
                </tr>
              @else
                @php $ledger = $row['ledger']; @endphp
                <tr data-id="l{{ $ledger->id }}" data-parent="g{{ $ledger->group_id }}" data-name="{{ strtolower($ledger->name) }}" data-ledger class="coa-ledger">
                  <td>
                    <div class="flex items-center gap-1.5" style="padding-left: {{ $row['depth'] * 1.5 + 1.75 }}rem">
                      <i data-lucide="file-text" class="size-4 shrink-0 text-muted-foreground"></i>
                      <span class="italic text-foreground">{{ $ledger->name }}</span>
                    </div>
                  </td>
                  <td class="text-end tabular-nums text-muted-foreground">{{ $dr($row['total']) }}</td>
                  <td class="text-end tabular-nums text-muted-foreground">{{ $cr($row['total']) }}</td>
                  <td class="whitespace-nowrap text-end">
                    <a href="{{ route('ledgers.edit', $ledger->id) }}" class="text-primary hover:underline">Edit</a>
                  </td>
                </tr>
              @endif
            @endforeach
          @endforeach

          <tr id="chart-empty" class="hidden">
            <td colspan="4" class="py-6 text-center text-muted-foreground">No group or ledger found.</td>
          </tr>
        </tbody>

        {{-- Grand total of all opening balances. Like Tally, a difference means the opening balances don't match --}}
        <tfoot>
          <tr class="coa-total">
            <td class="font-semibold">Grand Total</td>
            <td class="text-end font-semibold tabular-nums">{{ number_format($totalDr, 2) }}</td>
            <td class="text-end font-semibold tabular-nums">{{ number_format($totalCr, 2) }}</td>
            <td></td>
          </tr>
          @if (round($difference, 2) != 0)
            <tr>
              <td class="text-destructive-text">Difference in opening balances</td>
              <td class="text-end tabular-nums text-destructive-text">{{ $difference < 0 ? number_format(-$difference, 2) : '' }}</td>
              <td class="text-end tabular-nums text-destructive-text">{{ $difference > 0 ? number_format($difference, 2) : '' }}</td>
              <td></td>
            </tr>
          @endif
        </tfoot>
      </table>
    </div>
  </div>
@endsection

@push('scripts')
<script>
  (function () {
    var rows = Array.prototype.slice.call(document.querySelectorAll('#chart-rows tr[data-id]'));
    var sections = Array.prototype.slice.call(document.querySelectorAll('#chart-rows tr[data-section]'));
    var byId = {};
    rows.forEach(function (row) { byId[row.dataset.id] = row; });

    var search = document.getElementById('chart-search');
    var showLedgers = document.getElementById('chart-show-ledgers');

    // The ids of the closed groups. Like Tally, everything is open at the start
    var closed = {};

    // A row shows when every group above it is open
    function isShown(row) {
      if (row.hasAttribute('data-ledger') && !showLedgers.checked) return false;

      var parent = byId[row.dataset.parent];
      while (parent) {
        if (closed[parent.dataset.id]) return false;
        parent = byId[parent.dataset.parent];
      }
      return true;
    }


                                                                                      
    function render() {
      var text = search.value.trim().toLowerCase();

      // Search: the rows whose name has the text, with the groups above them
      var match = null;
      if (text) {
        match = {};
        rows.forEach(function (row) {
          if (row.dataset.name.indexOf(text) === -1) return;
          if (row.hasAttribute('data-ledger') && !showLedgers.checked) return;

          var current = row;
          while (current) {
            match[current.dataset.id] = true;
            current = byId[current.dataset.parent];
          }
        });
      }

      rows.forEach(function (row) {
        row.classList.toggle('hidden', match ? !match[row.dataset.id] : !isShown(row));

        var button = row.querySelector('[data-toggle-row]');
        if (button) {
          button.setAttribute('aria-expanded', closed[row.dataset.id] ? 'false' : 'true');
        }
      });

      // A section heading hides when nothing under it is found
      sections.forEach(function (section) {
        var next = section.nextElementSibling;
        var any = false;
        while (next && !next.hasAttribute('data-section') && next.id !== 'chart-empty') {
          if (!next.classList.contains('hidden')) any = true;
          next = next.nextElementSibling;
        }
        section.classList.toggle('hidden', !any);
      });

      document.getElementById('chart-empty').classList.toggle('hidden', !match || Object.keys(match).length > 0);
    }



    // Click the arrow: open / close what is under that group
    document.getElementById('chart-rows').addEventListener('click', function (e) {
      var button = e.target.closest('[data-toggle-row]');
      if (!button) return;

      var id = button.closest('tr').dataset.id;
      closed[id] = !closed[id];
      render();
    });
    

    document.querySelector('[data-expand-all]').addEventListener('click', function () {
      search.value = '';
      closed = {};
      render();
    });

    // Collapse all: only the top-level groups stay
    document.querySelector('[data-collapse-all]').addEventListener('click', function () {
      search.value = '';
      closed = {};
      rows.forEach(function (row) {
        if (row.querySelector('[data-toggle-row]')) closed[row.dataset.id] = true;
      });
      render();
    });

    search.addEventListener('input', render);
    showLedgers.addEventListener('change', render);
    render();
  })();
</script>
@endpush
