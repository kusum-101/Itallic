@extends('layouts.app')

@section('title', 'Incoming ' . $entry->sale_no)

@section('content')

  @php
    // null once the seller deleted the sale (the entry is then Withdrawn and only its number is left)
    $sale = $entry->sale;
    $seller = $entry->fromCompany;
  @endphp

  <!-- Page heading -->
  <div class="flex flex-wrap items-center gap-2">
    <div class="flex items-center gap-2">
      @include('components.back', ['url' => route('incoming-purchases')])
      <h1 class="text-xl font-bold tracking-tight text-foreground">Sale {{ $entry->sale_no }} from {{ $seller->company_name }}</h1>
    </div>
    <!-- status-badge (public/css/custom.css): green once accepted, red while pending or rejected -->
    <span class="status-badge {{ $entry->status == 'Accepted' ? 'verified' : 'not-verified' }}">{{ $entry->status }}</span>
  </div>

  @if(session('error') || $errors->any())
  <div class="no-print mt-4 rounded-lg border border-border px-4 py-3" style="background: color-mix(in oklch, var(--destructive) 10%, transparent)">
    <p class="text-sm text-destructive-text">{{ session('error') ?: $errors->first() }}</p>
  </div>
  @endif

  {{-- The seller's sale, read only. Same grid as the voucher View page (form-grid, public/css/custom.css) --}}
  <div class="form-grid mt-6 rounded-xl border border-border bg-card p-6">

    @foreach([
      'From Company'  => $seller->company_name,
      'Seller GST No' => $seller->gst ?: '-',
      'Seller PAN No' => $seller->pan ?: '-',
      'Seller Phone'  => $seller->company_phone_no ?: '-',
      'Sale No'       => $entry->sale_no,
    ] as $label => $value)
    <div>
      <p class="text-xs text-muted-foreground">{{ $label }}</p>
      <p class="mt-1 text-sm font-medium text-foreground">{{ $value }}</p>
    </div>
    @endforeach

    {{-- The sale's own details are gone once the seller deleted it --}}
    @if($sale)

    @foreach([
      'Sale Date'     => $sale->date->format('d-m-Y'),
      'Reference'     => $sale->reference,
      'Seller Bill No'=> $sale->bill_no ?: '-',
      'Quote Amount'  => $sale->quote_amount === null ? '-' : number_format($sale->quote_amount, 2),
      'Amount'        => number_format($sale->amount, 2),
      'Due Amount'    => number_format($sale->due_amount, 2),
      'Received'      => $entry->updated_at->format('d-m-Y h:i A'),
    ] as $label => $value)
    <div>
      <p class="text-xs text-muted-foreground">{{ $label }}</p>
      <p class="mt-1 text-sm font-medium text-foreground">{{ $value }}</p>
    </div>
    @endforeach

    <div class="col-full">
      <p class="text-xs text-muted-foreground">Narration</p>
      <p class="mt-1 text-sm text-foreground" style="white-space: pre-line">{{ $sale->narration ?: '-' }}</p>
    </div>

    <div class="col-full">
      <p class="text-xs text-muted-foreground">Document Proof</p>
      @if($sale->documents->isEmpty())
        <p class="mt-1 text-sm text-foreground">-</p>
      @else
        <ul class="mt-1 flex flex-wrap gap-2">
          @foreach($sale->documents as $document)
          <li class="rounded-lg border border-input bg-background px-3 py-2 text-sm">
            <a href="{{ route('incoming-purchases.document', [$entry->id, $document->id]) }}" target="_blank" class="text-primary-text underline">{{ $document->original_name }}</a>
            <span class="text-xs text-muted-foreground">{{ number_format($document->size / 1024) }} KB</span>
          </li>
          @endforeach
        </ul>
      @endif
    </div>

    @endif

    @if($entry->status == 'Pending')

      {{-- Saved before and then edited by the seller: OK updates that voucher (its type can't change) --}}
      @if($entry->purchase)
      <p class="col-full text-sm text-muted-foreground">The seller edited this sale after you saved it. OK updates {{ $entry->purchase->voucher_no }}.</p>
      @endif

      @php
        // What OK saves: the voucher type and accounts in Saved As (change them with Edit)
        $type = $entry->purchase ? $entry->purchase->type : $entry->defaults['type'];
        $picked = $entry->defaults['by_type'][$type];
      @endphp

      <div class="col-2">
        <p class="text-xs text-muted-foreground">Saved As (on OK)</p>
        <p class="mt-1 text-sm font-medium text-foreground">{{ $entry->save_as }}</p>
      </div>

      {{-- OK: saves it as shown in Saved As --}}
      <form id="accept-form" action="{{ route('incoming-purchases.accept', $entry->id) }}" method="POST" hidden>
        @csrf
        <input type="hidden" name="voucher_type" value="{{ $type }}">
        <input type="hidden" name="dr_ledger_id" value="{{ $picked['dr'] }}">
        <input type="hidden" name="cr_ledger_id" value="{{ $picked['cr'] }}">
      </form>

      <div class="no-print col-full flex flex-wrap justify-center gap-2 pt-2">
        <button type="submit" form="accept-form" class="rounded-lg bg-primary px-4 py-2 text-sm font-medium text-primary-foreground transition-colors hover:bg-primary/90">
          OK
        </button>
        {{-- The whole form, filled from the sale: change the voucher type, accounts or details, then OK there --}}
        <a href="{{ route('incoming-purchases.show', ['id' => $entry->id, 'form' => $type, 'dr' => $picked['dr'], 'cr' => $picked['cr']]) }}" class="inline-flex items-center gap-1.5 rounded-lg border border-input px-4 py-2 text-sm font-medium text-foreground transition-colors hover:bg-accent">
          <i data-lucide="pencil" class="size-4"></i> Edit
        </a>
        @include('components.print-button')
        {{-- Asks for the reason first (voucher/reject-dialog) --}}
        <button type="button" data-reject-url="{{ route('incoming-purchases.reject', $entry->id) }}" data-sale-no="{{ $sale->voucher_no }}" class="rounded-lg border border-input px-4 py-2 text-sm font-medium text-destructive-text transition-colors hover:bg-accent">
          Reject
        </button>
        <a href="{{ route('incoming-purchases') }}" class="rounded-lg border border-input px-4 py-2 text-sm font-medium text-foreground transition-colors hover:bg-accent">
          List
        </a>
      </div>

    @elseif($entry->status == 'Withdrawn')

      {{-- Saved here, then the seller changed the sale's customer or deleted the sale. The voucher stays until this company deletes it --}}
      <div class="col-full rounded-lg border border-border px-4 py-3" style="background: color-mix(in oklch, var(--destructive) 10%, transparent)">
        <p class="text-sm text-destructive-text">
          @if($entry->saleWasDeleted())
            The seller deleted this sale after you saved it.
          @else
            The seller changed the customer of this sale after you saved it, so it is no longer a sale to you.
          @endif
          @if($entry->purchase)
            Your voucher <a href="{{ route($entry->purchase->type . '.show', $entry->purchase->id) }}" class="font-medium underline">{{ $entry->purchase->voucher_no }}</a>
            is still in your books: open it and delete it if you don't need it.
          @else
            Your voucher for it has been deleted.
          @endif
        </p>
      </div>

      <div class="no-print col-full flex flex-wrap justify-center gap-2 pt-2">
        @include('components.print-button')
        @if($entry->purchase && !$entry->handled_by)
        <form action="{{ route('incoming-purchases.dismiss', $entry->id) }}" method="POST">
          @csrf
          <button type="submit" class="rounded-lg border border-input px-4 py-2 text-sm font-medium text-foreground transition-colors hover:bg-accent">
            Dismiss
          </button>
        </form>
        @endif
        <a href="{{ route('incoming-purchases') }}" class="rounded-lg border border-input px-4 py-2 text-sm font-medium text-foreground transition-colors hover:bg-accent">
          List
        </a>
      </div>

    @else

      <div class="col-full">
        <p class="text-xs text-muted-foreground">{{ $entry->status }} By</p>
        <p class="mt-1 text-sm font-medium text-foreground">
          {{ $entry->handler->name ?? '-' }}{{ $entry->handled_at ? ', ' . $entry->handled_at->format('d-m-Y h:i A') : '' }}
          @if($entry->purchase)
            &nbsp;|&nbsp; Saved as <a href="{{ route($entry->purchase->type . '.show', $entry->purchase->id) }}" class="text-primary-text">{{ $entry->purchase->voucher_no }}</a>
          @endif
        </p>
      </div>

      @if($entry->status == 'Rejected')
      <div class="col-full">
        <p class="text-xs text-muted-foreground">Reason</p>
        <p class="mt-1 text-sm font-medium text-foreground">{{ $entry->reject_reason ?: '-' }}</p>
      </div>
      @endif

      <div class="no-print col-full flex flex-wrap justify-center gap-2 pt-2">
        @include('components.print-button')
        <a href="{{ route('incoming-purchases') }}" class="rounded-lg border border-input px-4 py-2 text-sm font-medium text-foreground transition-colors hover:bg-accent">
          List
        </a>
      </div>

    @endif
  </div>

  @if($entry->status == 'Pending')
    @include('voucher.reject-dialog')
  @endif

@endsection
