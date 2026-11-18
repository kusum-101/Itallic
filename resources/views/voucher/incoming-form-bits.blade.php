{{-- Pieces of a voucher form opened for an incoming sale (voucher.blade.php, entry-voucher.blade.php).
     Needs $incoming. $part says which one:
       'documents' -> the seller's documents, copied to the voucher on OK
       'buttons'   -> OK / Reject / List (Submit = OK) --}}
@if($part == 'documents')
  @if(!$incoming->purchase && $incoming->sale->documents->isNotEmpty())
    <p class="mt-3 text-xs text-muted-foreground">From the sale (saved with the voucher on OK):</p>
    <ul class="mt-1 flex flex-wrap gap-2">
      @foreach($incoming->sale->documents as $document)
      <li class="rounded-lg border border-input bg-background px-3 py-2 text-sm">
        <a href="{{ route('incoming-purchases.document', [$incoming->id, $document->id]) }}" target="_blank" class="text-primary-text underline">{{ $document->original_name }}</a>
        <span class="text-xs text-muted-foreground">{{ number_format($document->size / 1024) }} KB</span>
      </li>
      @endforeach
    </ul>
  @endif
@elseif($part == 'buttons')
  <button type="submit" id="voucher-submit" class="rounded-lg bg-primary px-4 py-2 text-sm font-medium text-primary-foreground transition-colors hover:bg-primary/90">
    OK
  </button>
  {{-- Asks for the reason first (voucher/reject-dialog) --}}
  <button type="button" data-reject-url="{{ route('incoming-purchases.reject', $incoming->id) }}" data-sale-no="{{ $incoming->sale->voucher_no }}" class="rounded-lg border border-input px-4 py-2 text-sm font-medium text-destructive-text transition-colors hover:bg-accent">
    Reject
  </button>
  <a href="{{ route('incoming-purchases') }}" class="rounded-lg border border-input px-4 py-2 text-sm font-medium text-foreground transition-colors hover:bg-accent">
    List
  </a>
@endif
