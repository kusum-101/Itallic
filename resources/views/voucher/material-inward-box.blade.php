{{-- Material Inward box of a voucher form (types with 'inward' in VoucherController::TYPES: Payment).
     Shown by the script (voucher/material-inward-script) as soon as a Credit row has Cash or a Wallet
     (a Cash-in-Hand ledger): "Did this material come in on a Material Inward?"
       Yes -> pick its number (material_inward_no) from the Cash / Wallet Material Inwards not paid yet:
              its details and items show, the voucher is linked to it
       No  -> type the material here (party, challan, items): saving the voucher makes the Material Inward
              (it shows in the Material Inward register) and links the voucher to it
     Needs $inward (VoucherController::inwardView) and $entry (Edit page: the saved voucher, or null). --}}
@php
  // Edit page: linked = Yes; saved without one on a Purchase (canSkip) = No
  $inwardMode = old('inward_mode', $entry?->material_inward_id ? 'existing' : ($entry && $inward['canSkip'] ? 'none' : ''));
  $inwardPicked = old('material_inward_no', $entry?->materialInward?->voucher_no);
  $inwardLines = (old('inward_mode') == 'new' ? old('lines') : null) ?: [[]];
  $inputClass = 'mt-1.5 h-10 w-full rounded-lg border border-input bg-background px-3 text-sm outline-none focus:border-ring focus:ring-1 focus:ring-ring/20';
@endphp

{{-- Yes / No part: shown by the checked radio itself (CSS), so it always matches the radio --}}
<style>
  #material-inward-box [data-inward-part] { display: none; }
  #material-inward-box:has([data-inward-mode][value="existing"]:checked) [data-inward-part="existing"],
  #material-inward-box:has([data-inward-mode][value="new"]:checked) [data-inward-part="new"] { display: block; }
</style>

<div id="material-inward-box" class="col-full rounded-lg border border-border p-4" style="background: color-mix(in oklch, var(--primary) 5%, transparent)"
  data-side="{{ $inward['side'] }}" data-ledger-ids="{{ implode(',', $inward['ledgerIds']) }}" data-from="{{ $inward['from'] }}" @if($inward['sameParty']) data-same-party @endif hidden>

  <h2 class="text-base font-semibold text-foreground">Material Inward</h2>
  <p class="mt-0.5 text-sm text-muted-foreground">Material from {{ $inward['from'] }}. Did it come in on a Material Inward?</p>

  <div class="mt-3 flex flex-wrap gap-x-6 gap-y-2">
    @if($inward['canPick'])
      <label class="flex items-center gap-2 text-sm text-foreground">
        <input type="radio" name="inward_mode" value="existing" autocomplete="off" data-inward-mode @checked($inwardMode == 'existing')>
        Yes, pick its Material Inward
      </label>
    @endif
    @if($inward['canAdd'])
      <label class="flex items-center gap-2 text-sm text-foreground">
        <input type="radio" name="inward_mode" value="new" autocomplete="off" data-inward-mode @checked($inwardMode == 'new')>
        No, add the material now
      </label>
    @endif
    {{-- Purchase: No just saves the voucher, with no Material Inward and no item rows --}}
    @if($inward['canSkip'])
      <label class="flex items-center gap-2 text-sm text-foreground">
        <input type="radio" name="inward_mode" value="none" autocomplete="off" data-inward-mode @checked($inwardMode == 'none')>
        No, save without a Material Inward
      </label>
    @endif
    @if(!$inward['canPick'] && !$inward['canAdd'] && !$inward['canSkip'])
      <p class="text-sm text-destructive-text">You do not have access to Material Inward. Ask the admin to give it in User Master.</p>
    @endif
  </div>
  @error('inward_mode')
    <p class="mt-1 text-sm text-destructive-text">{{ $message }}</p>
  @enderror
  <p data-inward-error class="mt-1 text-sm text-destructive-text" hidden></p>

  {{-- Yes: pick the Material Inward's number from those of Cash / a Wallet not paid yet; its details and
       items show below so the right one is linked --}}
  @if($inward['canPick'])
  <div data-inward-part="existing" class="mt-3">
    <label for="material_inward_no" class="block text-sm font-medium text-foreground">Material Inward No <span class="text-destructive-text">*</span></label>
    <select id="material_inward_no" name="material_inward_no" autocomplete="off" class="{{ $inputClass }} max-w-xl">
      <option value="">Select Material Inward No</option>
      @foreach($inward['pickable'] as $min)
        <option value="{{ $min->voucher_no }}" data-party-id="{{ $min->ledger_id }}" @selected($inwardPicked == $min->voucher_no)>{{ $min->voucher_no }} · {{ $min->date->format('d-m-Y') }} · {{ $min->party->name ?? '-' }} · ₹{{ number_format($min->lines_sum_value ?? 0, 2) }}</option>
      @endforeach
    </select>
    {{-- Same text as the script writes after it filters the list (same_party: by the ledger picked) --}}
    <p class="mt-1 text-xs text-muted-foreground" data-inward-count>
      @if($inward['pickable']->isEmpty())
        No Material Inward of {{ $inward['from'] }} is waiting to be booked. Choose "No".
      @else
        {{ $inward['pickable']->count() }} Material Inward(s) of {{ $inward['from'] }} not booked yet. Pick one: its items show below.
      @endif
    </p>
    {{-- Each Material Inward that can be linked: its details and item rows, shown once it is picked --}}
    @php
      $inwardData = $inward['pickable']->map(fn ($min) => [
        'no'        => $min->voucher_no,
        'partyId'   => (string) $min->ledger_id,
        'date'      => $min->date->format('d-m-Y'),
        'party'     => $min->party->name ?? '-',
        'reference' => $min->reference_no,
        'vehicle'   => $min->vehicle_no,
        'value'     => (float) $min->lines_sum_value,
        'url'       => route('material-inward.show', $min->id),
        'lines'     => $min->lines->map(fn ($line) => [
          'item'     => $line->item->name,
          'spec'     => $line->specification,
          'godown'   => $line->godown->name ?? '-',
          'quantity' => $line->item->unit->formatQuantity($line->quantity()),
          'rate'     => (float) $line->rate,
          'value'    => (float) $line->value,
        ])->all(),
      ])->values();
    @endphp
    <script type="application/json" id="material-inward-data">@json($inwardData)</script>

    <div data-inward-summary class="mt-3" hidden>
      <p data-inward-summary-head class="text-sm text-foreground"></p>
      <div class="mt-2 overflow-x-auto rounded-lg border border-border bg-background">
        <table class="w-full text-sm">
          <thead class="border-b border-border bg-muted/40 text-xs uppercase text-muted-foreground">
            <tr>
              <th class="px-3 py-2 text-start font-semibold">Item</th>
              <th class="px-3 py-2 text-start font-semibold">Specification</th>
              <th class="px-3 py-2 text-start font-semibold">Godown</th>
              <th class="px-3 py-2 text-end font-semibold">Quantity</th>
              <th class="px-3 py-2 text-end font-semibold">Rate</th>
              <th class="px-3 py-2 text-end font-semibold">Value</th>
            </tr>
          </thead>
          <tbody data-inward-summary-rows class="divide-y divide-border"></tbody>
          <tfoot class="border-t border-border font-medium text-foreground">
            <tr>
              <td class="px-3 py-2" colspan="4"></td>
              <td class="px-3 py-2 text-end">Total</td>
              <td class="px-3 py-2 text-end" data-inward-summary-total></td>
            </tr>
          </tfoot>
        </table>
      </div>
    </div>
    @error('material_inward_no')
      <p class="mt-1 text-sm text-destructive-text">{{ $message }}</p>
    @enderror
  </div>
  @endif

  {{-- No: the material, saved as a Material Inward with this voucher (same rules as the Material Inward form) --}}
  @if($inward['canAdd'])
  <div data-inward-part="new" class="mt-3">
    <p class="text-xs text-muted-foreground">Saved as Material Inward {{ $inward['nextNo'] }} (number given on save), on this voucher's date. It shows in the Material Inward register and adds to the stock.</p>

    <div class="mt-3 grid gap-4 sm:grid-cols-3">
      <div>
        <div class="flex items-center gap-1.5">
          <label for="inward_ledger_id" class="text-sm font-medium text-foreground">Party <span class="text-destructive-text">*</span></label>
          @include('components.add-new', ['route' => 'ledgers.create', 'title' => 'Add new ledger'])
        </div>
        <select id="inward_ledger_id" name="inward_ledger_id" class="{{ $inputClass }}">
          <option value="">Select Party</option>
          @foreach($inward['parties'] as $option)
            <option value="{{ $option->id }}" @selected(old('inward_ledger_id') == $option->id)>{{ $option->name }}</option>
          @endforeach
        </select>
        <p class="mt-1 text-xs text-muted-foreground">Who the material came from. Starts with {{ $inward['from'] }} on the Credit row.</p>
        @error('inward_ledger_id')
          <p class="mt-1 text-sm text-destructive-text">{{ $message }}</p>
        @enderror
      </div>

      <div>
        <label for="inward_reference_no" class="block text-sm font-medium text-foreground">Challan / Bill No</label>
        <input type="text" id="inward_reference_no" name="inward_reference_no" value="{{ old('inward_reference_no') }}" maxlength="100" placeholder="e.g. CH-101" class="{{ $inputClass }}">
        @error('inward_reference_no')
          <p class="mt-1 text-sm text-destructive-text">{{ $message }}</p>
        @enderror
      </div>

      <div>
        <label for="inward_vehicle_no" class="block text-sm font-medium text-foreground">Vehicle No</label>
        <input type="text" id="inward_vehicle_no" name="inward_vehicle_no" value="{{ old('inward_vehicle_no') }}" maxlength="20" placeholder="e.g. UP32 AB 1234" class="{{ $inputClass }} uppercase">
        @error('inward_vehicle_no')
          <p class="mt-1 text-sm text-destructive-text">{{ $message }}</p>
        @enderror
      </div>
    </div>

    <div class="mt-4 flex items-center gap-1.5">
      <h3 class="text-sm font-semibold text-foreground">Items</h3>
      @include('components.add-new', ['route' => 'items.create', 'title' => 'Add new item'])
    </div>

    <div class="mt-2 overflow-x-auto">
      <table class="form-table w-full text-sm">
        <thead>
          <tr>
            <th class="px-2 py-2 text-start font-semibold">Item <span class="text-destructive-text">*</span></th>
            <th class="px-2 py-2 text-start font-semibold">Specification</th>
            <th class="px-2 py-2 text-start font-semibold">Remark</th>
            <th class="px-2 py-2 text-start font-semibold">Godown <span class="text-destructive-text">*</span></th>
            <th class="px-2 py-2 text-start font-semibold">Quantity <span class="text-destructive-text">*</span></th>
            <th class="px-2 py-2 text-start font-semibold">Rate</th>
            <th class="px-2 py-2 text-end font-semibold">Value</th>
            <th class="px-2 py-2"></th>
          </tr>
        </thead>
        <tbody data-inward-lines>
          @foreach($inwardLines as $i => $row)
            @include('stock-voucher.line-row', ['i' => $i, 'row' => $row, 'po' => true, 'items' => $inward['items'], 'godowns' => $inward['godowns']])
          @endforeach
        </tbody>
        <tfoot class="border-t border-border font-medium text-foreground">
          <tr>
            <td class="px-2 py-3" colspan="5"></td>
            <td class="px-2 py-3 text-end">Total</td>
            <td class="px-2 py-3 text-end" data-inward-total>0.00</td>
            <td class="px-2 py-3"></td>
          </tr>
        </tfoot>
      </table>
    </div>
    @error('lines')
      <p class="mt-1 text-sm text-destructive-text">{{ $message }}</p>
    @enderror

    <button type="button" data-inward-add-line class="mt-3 rounded-lg border border-input px-4 py-2 text-sm font-medium text-foreground transition-colors hover:bg-accent">+ Add Item</button>

    <template id="inward-line-template">
      @include('stock-voucher.line-row', ['i' => '__INDEX__', 'row' => [], 'po' => true, 'items' => $inward['items'], 'godowns' => $inward['godowns']])
    </template>
  </div>
  @endif

  {{-- Material value next to the Purchase rows' total (a hint: they may differ, e.g. freight on another row) --}}
  <p data-inward-compare class="mt-3 text-xs text-muted-foreground"></p>
</div>
