{{--
  One row of a Godown Transfer: Item, From Godown, To Godown, Quantity, Remark.
  $i       : row number in the input names, e.g. lines[2][quantity] ("__INDEX__" in the template)
  $row     : saved / old values of this row
  $items   : this company's items (with their unit)
  $godowns : this company's godowns, Main Location first (From starts with it)
  The unit under Quantity and the stock under From Godown are filled by the script in godown-transfer.blade.php.
--}}
<tr data-line-row data-draft-row>
  <td class="px-2 py-2 align-top">
    {{-- data-symbol / data-decimals / data-hint: the unit the quantity is typed in (Pcs for "Box of 12 Pcs") --}}
    <select name="lines[{{ $i }}][item_id]" data-line-item aria-label="Item" class="h-10 w-full min-w-48 rounded-lg border border-input bg-background px-3 text-sm">
      <option value="">Select item</option>
      @foreach($items as $item)
        <option
          value="{{ $item->id }}"
          data-symbol="{{ $item->unit->quantityUnit()->symbol }}"
          data-decimals="{{ $item->unit->quantityUnit()->decimals }}"
          data-hint="{{ $item->unit->isCompound() ? '1 ' . $item->unit->firstUnit->symbol . ' = ' . (float) $item->unit->conversion . ' ' . $item->unit->secondUnit->symbol : '' }}"
          @selected(($row['item_id'] ?? '') == $item->id)>{{ $item->name }}</option>
      @endforeach
    </select>
    @error("lines.$i.item_id")
      <p class="mt-1 text-sm text-destructive-text">{{ $message }}</p>
    @enderror
  </td>

  <td class="px-2 py-2 align-top">
    <select name="lines[{{ $i }}][from_godown_id]" data-line-from aria-label="From godown" class="h-10 w-full min-w-40 rounded-lg border border-input bg-background px-3 text-sm">
      <option value="">Select godown</option>
      @foreach($godowns as $godown)
        <option value="{{ $godown->id }}" @selected(($row['from_godown_id'] ?? $godowns->first()?->id) == $godown->id)>{{ $godown->name }}</option>
      @endforeach
    </select>
    {{-- "In stock: 25 Pcs", red when the rows take out more than that --}}
    <p data-line-stock class="mt-1 text-xs text-muted-foreground"></p>
    @error("lines.$i.from_godown_id")
      <p class="mt-1 text-sm text-destructive-text">{{ $message }}</p>
    @enderror
  </td>

  <td class="px-2 py-2 align-top">
    <select name="lines[{{ $i }}][to_godown_id]" data-line-to aria-label="To godown" class="h-10 w-full min-w-40 rounded-lg border border-input bg-background px-3 text-sm">
      <option value="">Select godown</option>
      @foreach($godowns as $godown)
        <option value="{{ $godown->id }}" @selected(($row['to_godown_id'] ?? '') == $godown->id)>{{ $godown->name }}</option>
      @endforeach
    </select>
    @error("lines.$i.to_godown_id")
      <p class="mt-1 text-sm text-destructive-text">{{ $message }}</p>
    @enderror
  </td>

  <td class="px-2 py-2 align-top">
    <input
      type="number"
      name="lines[{{ $i }}][quantity]"
      value="{{ $row['quantity'] ?? '' }}"
      data-line-quantity
      min="0"
      step="any"
      aria-label="Quantity"
      placeholder="0"
      class="h-10 w-full min-w-28 rounded-lg border border-input bg-background px-3 text-sm outline-none focus:border-ring focus:ring-1 focus:ring-ring/20">
    {{-- The item's unit, e.g. "Kg", or "Pcs (1 Box = 12 Pcs)" --}}
    <p data-line-unit class="mt-1 text-xs text-muted-foreground"></p>
    @error("lines.$i.quantity")
      <p class="mt-1 text-sm text-destructive-text">{{ $message }}</p>
    @enderror
  </td>

  <td class="px-2 py-2 align-top">
    <textarea
      name="lines[{{ $i }}][remark]"
      data-line-remark
      rows="1"
      maxlength="500"
      aria-label="Remark"
      placeholder="e.g. For site work"
      class="min-h-10 w-full min-w-40 rounded-lg border border-input bg-background px-3 py-2 text-sm outline-none focus:border-ring focus:ring-1 focus:ring-ring/20">{{ $row['remark'] ?? '' }}</textarea>
    @error("lines.$i.remark")
      <p class="mt-1 text-sm text-destructive-text">{{ $message }}</p>
    @enderror
  </td>

  <td class="px-2 py-2 align-top">
    {{-- Written out as <svg>: rows added later don't get the theme's <i data-lucide> icons --}}
    <button type="button" data-remove-line aria-label="Remove row" class="flex size-10 items-center justify-center rounded-lg text-destructive-text transition-colors hover:bg-accent">
      <svg xmlns="http://www.w3.org/2000/svg" class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 6h18"/><path d="M19 6v14c0 1-1 2-2 2H7c-1 0-2-1-2-2V6"/><path d="M8 6V4c0-1 1-2 2-2h4c1 0 2 1 2 2v2"/><line x1="10" x2="10" y1="11" y2="17"/><line x1="14" x2="14" y1="11" y2="17"/></svg>
    </button>
  </td>
</tr>
