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

  {{-- A sale made from a Sales Order (and its quotation) --}}
  @if($entry->salesOrder)
    <p class="mt-2 text-sm text-muted-foreground">
      Made from Sales Order
      <a href="{{ route('sales-orders.show', $entry->salesOrder->id) }}" class="font-medium text-primary-text underline">{{ $entry->salesOrder->docNo() }}</a>
      @if($entry->salesOrder->quotation)
        (Quotation <a href="{{ route('quotations.show', $entry->salesOrder->quotation->id) }}" class="font-medium text-primary-text underline">{{ $entry->salesOrder->quotation->docNo() }}</a>)
      @endif
    </p>
  @endif

  {{-- Payment made with "Make Payment": the Purchase it pays. Purchase: its Payment --}}
  @if($entry->purchase)
    <p class="mt-2 text-sm text-muted-foreground">
      Payment of Purchase
      <a href="{{ route('purchase.show', $entry->purchase->id) }}" class="font-medium text-primary-text underline">{{ $entry->purchase->voucher_no }}</a>
    </p>
  @endif
  @if($entry->payment)
    <p class="mt-2 text-sm text-muted-foreground">
      Paid on
      <a href="{{ route('payment.show', $entry->payment->id) }}" class="font-medium text-primary-text underline">{{ $entry->payment->voucher_no }}</a>
    </p>
  @elseif($type == 'purchase' && \App\Support\Access::allows('payment', 'add'))
    <p class="mt-2 text-sm">
      <a href="{{ route('payment', ['purchase' => $entry->id]) }}" class="font-medium text-primary-text underline">Make Payment →</a>
    </p>
  @endif

  {{-- Payment / Purchase: the Material Inward its material came in on --}}
  @if($entry->materialInward)
    <p class="mt-2 text-sm text-muted-foreground">
      Material came in on
      <a href="{{ route('material-inward.show', $entry->materialInward->id) }}" class="font-medium text-primary-text underline">{{ $entry->materialInward->voucher_no }}</a>
    </p>
  @endif

  {{-- Error after "Make Sale" on an order that already has its sale --}}
  @if(session('error'))
    <p class="mt-2 text-sm text-destructive-text">{{ session('error') }}</p>
  @endif

  {{-- A sale to / purchase from another company on this software (Incoming Vouchers) --}}
  @if($entry->sentTo)
    <p class="mt-2 text-sm text-muted-foreground">
      Sent to <span class="font-medium text-foreground">{{ $entry->sentTo->toCompany->company_name }}</span>:
      {{ ['Pending' => 'waiting for their OK', 'Accepted' => 'saved in their books', 'Rejected' => 'rejected by them (edit this sale to send it again)'][$entry->sentTo->status] }}
    </p>
    @if($entry->sentTo->status == 'Rejected' && $entry->sentTo->reject_reason)
      <p class="mt-1 text-sm text-destructive-text">Reason: {{ $entry->sentTo->reject_reason }}</p>
    @endif
  @elseif($entry->receivedFrom)
    <p class="mt-2 text-sm text-muted-foreground">
      From <span class="font-medium text-foreground">{{ $entry->receivedFrom->fromCompany->company_name }}</span>'s sale {{ $entry->receivedFrom->sale_no }}
    </p>
    {{-- The seller moved that sale to another customer, or deleted it, after this voucher was saved --}}
    @if($entry->receivedFrom->status == 'Withdrawn')
      <p class="mt-1 text-sm text-destructive-text">
        {{ $entry->receivedFrom->saleWasDeleted() ? 'The seller deleted that sale.' : 'The seller changed the customer of that sale, so it is no longer a sale to you.' }}
        Delete this voucher if you don't need it.
      </p>
    @endif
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

    @foreach([
      $voucher['label'] . ' No'     => $entry->voucher_no,
      $voucher['label'] . ' Date'   => $entry->date->format('d-m-Y'),
      'Financial Year'              => $entry->financial_year,
      'Reference'                   => $entry->reference,
      'Challan / Bill No'           => $entry->bill_no ?: '-',
      'Quote Amount'                => $entry->quote_amount === null ? '-' : number_format($entry->quote_amount, 2),
      $voucher['label'] . ' Amount' => number_format($entry->amount, 2),
      'Due Amount'                  => number_format($entry->due_amount, 2),
      'Created'                     => ($entry->creator->name ?? '-') . ', ' . $entry->created_at->format('d-m-Y h:i A'),
      'Verified'                    => $entry->isVerified() ? ($entry->verifier->name ?? '-') . ', ' . $entry->verified_at->format('d-m-Y h:i A') : '-',
    ] as $label => $value)
    <div>
      <p class="text-xs text-muted-foreground">{{ $label }}</p>
      <p class="mt-1 text-sm font-medium text-foreground">{{ $value }}</p>
    </div>
    @endforeach

    {{-- Every Dr / Cr row (a voucher saved before the rows existed: its Debit and Credit ledger) --}}
    @php
      $rows = $entry->entries->isNotEmpty()
        ? $entry->entries->map(fn ($row) => ['name' => $row->ledger->name ?? '-', 'side' => $row->side, 'amount' => $row->amount])
        : collect([
            ['name' => $entry->drLedger->name, 'side' => 'Dr', 'amount' => $entry->amount],
            ['name' => $entry->crLedger->name, 'side' => 'Cr', 'amount' => $entry->amount],
          ]);
    @endphp
    <div class="col-full">
      <p class="text-xs text-muted-foreground">Accounts</p>
      <div class="pv-table-wrap mt-1">
        <table class="pv-table pv-table-rows">
          <thead>
            <tr>
              <th class="pv-col-no">#</th>
              <th>Account</th>
              <th class="pv-col-type">Dr / Cr</th>
              <th class="pv-col-amount">Debit</th>
              <th class="pv-col-amount">Credit</th>
            </tr>
          </thead>
          <tbody>
            @foreach($rows as $row)
            <tr>
              <td class="pv-col-no">{{ $loop->iteration }}</td>
              <td>{{ $row['name'] }}</td>
              <td class="pv-col-type">{{ strtoupper($row['side']) }}</td>
              <td class="pv-col-amount">{{ $row['side'] == 'Dr' ? number_format($row['amount'], 2) : '' }}</td>
              <td class="pv-col-amount">{{ $row['side'] == 'Cr' ? number_format($row['amount'], 2) : '' }}</td>
            </tr>
            @endforeach
          </tbody>
          <tfoot>
            <tr>
              <td colspan="3" class="pv-col-amount">Total</td>
              <td class="pv-col-amount">{{ number_format($rows->where('side', 'Dr')->sum('amount'), 2) }}</td>
              <td class="pv-col-amount">{{ number_format($rows->where('side', 'Cr')->sum('amount'), 2) }}</td>
            </tr>
          </tfoot>
        </table>
      </div>
    </div>

    {{-- Sales / Purchase: the customer's / supplier's details as they were saved with the voucher --}}
    @if(!empty($voucher['party']))
      @foreach([
        ($voucher['party'] == 'cr' ? 'Supplier Address' : 'Billing Address') => $entry->billing_address,
        ($voucher['party'] == 'cr' ? 'Dispatch From' : 'Shipping Address') => $entry->shipping_address,
      ] as $label => $value)
      <div class="col-2">
        <p class="text-xs text-muted-foreground">{{ $label }}</p>
        <p class="mt-1 text-sm font-medium text-foreground">{{ $value ?: '-' }}</p>
      </div>
      @endforeach
      <div>
        <p class="text-xs text-muted-foreground">GSTIN</p>
        <p class="mt-1 text-sm font-medium text-foreground">{{ $entry->party_gst_no ?: '-' }}</p>
      </div>
      <div>
        <p class="text-xs text-muted-foreground">Place of Supply</p>
        <p class="mt-1 text-sm font-medium text-foreground">{{ $entry->placeOfSupply->name ?? '-' }}</p>
      </div>
    @endif

    <div class="col-full">
      <p class="text-xs text-muted-foreground">Narration</p>
      <p class="mt-1 text-sm text-foreground" style="white-space: pre-line">{{ $entry->narration ?: '-' }}</p>
    </div>

    <div class="col-full">
      <p class="text-xs text-muted-foreground">Document Proof</p>
      @if($entry->documents->isEmpty())
        <p class="mt-1 text-sm text-foreground">-</p>
      @else
        <ul class="mt-1 flex flex-wrap gap-2">
          @foreach($entry->documents as $document)
          <li class="rounded-lg border border-input bg-background px-3 py-2 text-sm">
            <a href="{{ route('voucher-document', $document->id) }}" target="_blank" class="text-primary-text underline">{{ $document->original_name }}</a>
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
