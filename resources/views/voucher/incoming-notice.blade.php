{{-- Incoming sale shown as a voucher form (voucher.blade.php, entry-voucher.blade.php), the Edit of an incoming sale:
     where it comes from, what OK does, and which voucher type it is saved as. Needs $incoming, $voucher and $type. --}}
<div class="mt-3 flex flex-wrap items-center gap-x-3 gap-y-2 rounded-lg border border-border px-4 py-2" style="background: color-mix(in oklch, var(--primary) 8%, transparent)">
  <p class="text-sm text-foreground">
    Sale <span class="font-semibold">{{ $incoming->sale->voucher_no }}</span> from <span class="font-semibold">{{ $incoming->fromCompany->company_name }}</span>.
    @if($incoming->purchase)
      The seller edited it after you saved it: OK updates {{ $incoming->purchase->voucher_no }}.
    @else
      Check the details and press OK to save it as a {{ $voucher['label'] }}.
    @endif
  </p>

  {{-- Not saved yet: it can be saved as another voucher type. Picking one opens that type's form --}}
  @unless($incoming->purchase)
  <label class="flex items-center gap-2 text-sm text-foreground">
    Save As
    <select onchange="location.href = this.value" class="h-8 rounded-lg border border-input bg-background px-2 text-sm">
      @foreach(\App\Http\Controllers\Voucher\IncomingPurchaseController::SAVE_AS as $saveAs)
        <option value="{{ route('incoming-purchases.show', ['id' => $incoming->id, 'form' => $saveAs]) }}" @selected($saveAs == $type)>{{ \App\Http\Controllers\Voucher\VoucherController::TYPES[$saveAs]['label'] }}</option>
      @endforeach
    </select>
  </label>
  @endunless
</div>
