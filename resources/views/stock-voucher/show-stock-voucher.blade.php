@extends('layouts.app')

@section('title', $voucher['label'] . ' ' . $entry->voucher_no)

@section('content')

  @include('components.print-company-head')

  <!-- Page heading -->
  <div class="flex flex-wrap items-center gap-2">
    <div class="flex items-center gap-2">
      @include('components.back', ['url' => route($type . '-register')])
      <h1 class="text-xl font-bold tracking-tight text-foreground">{{ $voucher['label'] }} {{ $entry->voucher_no }}</h1>
    </div>
    <!-- status-badge (public/css/custom.css): green when verified, red when not -->
    <span class="status-badge {{ $entry->isVerified() ? 'verified' : 'not-verified' }}">{{ $entry->status }}</span>
  </div>

  {{-- Material Inward whose purchase is booked on a Payment / Purchase --}}
  @if($entry->paidBy)
    <p class="mt-2 text-sm text-muted-foreground">
      {{ $entry->paidBy->type == 'payment' ? 'Paid on' : 'Booked on' }}
      <a href="{{ route($entry->paidBy->type . '.show', $entry->paidBy->id) }}" class="font-medium text-primary-text underline">{{ $entry->paidBy->voucher_no }}</a>
    </p>
  @endif

  <!-- Success message (after Verify / Unverify) -->
  @if(session('success'))
  <div class="no-print mt-4 rounded-lg border border-border px-4 py-3" style="background: color-mix(in oklch, var(--success) 10%, transparent)">
    <p class="text-sm text-success-text">{{ session('success') }}</p>
  </div>
  @endif

  {{-- Every detail of the voucher, read only. Same grid as the Add form (form-grid, public/css/custom.css).
       Label => value, written once in the loop --}}
  <div class="form-grid mt-6 rounded-xl border border-border bg-card p-6">

    @php
      // Godown Transfer: no party, order or value; its rows are From -> To moves (StockVoucher::transfers)
      $isTransfer = $voucher['direction'] == 'transfer';
      $details = [
        $voucher['label'] . ' No'   => $entry->voucher_no,
        $voucher['label'] . ' Date' => $entry->date->format('d-m-Y'),
        'Financial Year'            => $entry->financial_year,
      ];

      if (!$isTransfer) {
        $details['Party'] = $entry->party->name ?? '-';
        // Material Inward: its Purchase Order; Material Outward: its Sales Order
        $details[$voucher['direction'] == 'in' ? 'Purchase Order' : 'Sales Order']
          = $voucher['direction'] == 'in' ? ($entry->purchaseOrder->purchase_order_no ?? '-') : ($entry->salesOrder->order_no ?? '-');
      }

      $details += [
        ($isTransfer ? 'Challan No' : 'Challan / Bill No') => $entry->reference_no ?: '-',
        'Vehicle No'                => $entry->vehicle_no ?: '-',
      ];

      if (!$isTransfer) {
        $details['Total Value'] = number_format($entry->lines->sum('value'), 2);
      }

      $details += [
        'Created'                   => ($entry->creator->name ?? '-') . ', ' . $entry->created_at->format('d-m-Y h:i A'),
        'Verified'                  => $entry->isVerified() ? ($entry->verifier->name ?? '-') . ', ' . $entry->verified_at->format('d-m-Y h:i A') : '-',
      ];
    @endphp

    @foreach($details as $label => $value)
    <div>
      <p class="text-xs text-muted-foreground">{{ $label }}</p>
      <p class="mt-1 text-sm font-medium text-foreground">{{ $value }}</p>
    </div>
    @endforeach

    <!-- Item rows -->
    @if($isTransfer)
    <div class="col-full overflow-x-auto rounded-lg border border-border">
      <table class="chart-table w-full text-sm">
        <thead class="border-b border-border bg-muted/40 text-xs uppercase text-muted-foreground">
          <tr>
            <th class="px-4 py-3 text-start font-semibold">S.No.</th>
            <th class="px-4 py-3 text-start font-semibold">Item</th>
            <th class="px-4 py-3 text-start font-semibold">From Godown</th>
            <th class="px-4 py-3 text-start font-semibold">To Godown</th>
            <th class="px-4 py-3 text-end font-semibold">Quantity</th>
            <th class="px-4 py-3 text-start font-semibold">Remark</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-border">
          @foreach($entry->transfers() as $move)
          <tr>
            <td class="px-4 py-3 text-muted-foreground">{{ $loop->iteration }}</td>
            <td class="px-4 py-3 font-medium text-foreground">{{ $move->item->name }}</td>
            <td class="px-4 py-3 text-muted-foreground">{{ $move->from->name }}</td>
            <td class="px-4 py-3 text-muted-foreground">{{ $move->to->name }}</td>
            <td class="whitespace-nowrap px-4 py-3 text-end text-foreground">{{ $move->item->unit->formatQuantity($move->quantity) }}</td>
            <td class="px-4 py-3 text-muted-foreground" style="white-space: pre-line">{{ $move->remark ?: '-' }}</td>
          </tr>
          @endforeach
        </tbody>
      </table>
    </div>
    @else
    <div class="col-full overflow-x-auto rounded-lg border border-border">
      <table class="chart-table w-full text-sm">
        <thead class="border-b border-border bg-muted/40 text-xs uppercase text-muted-foreground">
          <tr>
            <th class="px-4 py-3 text-start font-semibold">S.No.</th>
            <th class="px-4 py-3 text-start font-semibold">Item</th>
            <th class="px-4 py-3 text-start font-semibold">Specification</th>
            <th class="px-4 py-3 text-start font-semibold">Remark</th>
            <th class="px-4 py-3 text-start font-semibold">Godown</th>
            <th class="px-4 py-3 text-end font-semibold">Quantity</th>
            <th class="px-4 py-3 text-end font-semibold">Rate</th>
            <th class="px-4 py-3 text-end font-semibold">Value</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-border">
          @foreach($entry->lines as $line)
          <tr>
            <td class="px-4 py-3 text-muted-foreground">{{ $loop->iteration }}</td>
            <td class="px-4 py-3 font-medium text-foreground">{{ $line->item->name }}</td>
            <td class="px-4 py-3 text-muted-foreground" style="white-space: pre-line">{{ $line->specification ?: '-' }}</td>
            <td class="px-4 py-3 text-muted-foreground" style="white-space: pre-line">{{ $line->remark ?: '-' }}</td>
            <td class="px-4 py-3 text-muted-foreground">{{ $line->godown->name }}</td>
            {{-- e.g. 12.500 Kg, or 2 Box 6 Pcs for a compound unit --}}
            <td class="whitespace-nowrap px-4 py-3 text-end text-foreground">
              {{ $line->item->unit->formatQuantity($line->quantity()) }}
              {{-- More came than was left on the PO: it is in stock, shown here as Excess --}}
              @if($line->excess_quantity > 0)
                <p class="mt-0.5 text-xs" style="color: #d97706">Excess: {{ $line->item->unit->formatQuantity($line->excess_quantity) }}</p>
              @endif
            </td>
            <td class="px-4 py-3 text-end text-muted-foreground">{{ number_format($line->rate, 2) }}</td>
            <td class="px-4 py-3 text-end text-foreground">{{ number_format($line->value, 2) }}</td>
          </tr>
          @endforeach
        </tbody>
        <tfoot class="border-t border-border font-medium text-foreground">
          <tr>
            <td class="px-4 py-3 text-end" colspan="7">Total</td>
            <td class="px-4 py-3 text-end">{{ number_format($entry->lines->sum('value'), 2) }}</td>
          </tr>
        </tfoot>
      </table>
    </div>
    @endif

    <div class="col-full">
      <p class="text-xs text-muted-foreground">Narration</p>
      <p class="mt-1 text-sm text-foreground" style="white-space: pre-line">{{ $entry->narration ?: '-' }}</p>
    </div>

    <div class="col-full">
      <p class="text-xs text-muted-foreground">Documents</p>
      @if($entry->documents->isEmpty())
        <p class="mt-1 text-sm text-foreground">-</p>
      @else
        <ul class="mt-1 flex flex-wrap gap-2">
          @foreach($entry->documents as $document)
          <li class="rounded-lg border border-input bg-background px-3 py-2 text-sm">
            <a href="{{ route($type . '.document', $document->id) }}" target="_blank" class="text-primary-text underline">{{ $document->original_name }}</a>
            <span class="text-xs text-muted-foreground">{{ number_format($document->size / 1024) }} KB</span>
          </li>
          @endforeach
        </ul>
      @endif
    </div>

    <!-- A verified voucher is locked: Edit comes back after "Unverify" -->
    <div class="no-print col-full flex flex-wrap justify-center gap-2 pt-2">
      @if(!$entry->isVerified())
      <a href="{{ route($type . '.edit', $entry->id) }}" class="rounded-lg bg-primary px-4 py-2 text-sm font-medium text-primary-foreground transition-colors hover:bg-primary/90">
        Edit
      </a>
      @endif

      @include('components.print-button')

      <form action="{{ route($type . '.verify', $entry->id) }}" method="POST">
        @csrf
        <button type="submit" class="rounded-lg border border-input px-4 py-2 text-sm font-medium text-foreground transition-colors hover:bg-accent">
          {{ $entry->isVerified() ? 'Unverify' : 'Verify' }}
        </button>
      </form>

      <a href="{{ route($type . '-register') }}" class="rounded-lg border border-input px-4 py-2 text-sm font-medium text-foreground transition-colors hover:bg-accent">
        List
      </a>
    </div>
  </div>

@endsection
