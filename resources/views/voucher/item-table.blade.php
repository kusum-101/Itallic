{{-- Goods / services table of the Sales / Purchase and Quotation forms, and the row Add Row copies.
     On screen only until Inventory is made (no names = not sent). The rows are worked out by
     itemRows() in voucher/item-rows-script. sv-* classes: public/css/custom.css --}}
    <section class="sv-card sv-items">
      <div class="overflow-x-auto">
        <table class="sv-table">
          <thead>
            <tr>
              <th class="sv-col-sr">Sr.No.</th>
              <th class="sv-col-item">Goods/Service</th>
              <th class="sv-col-hsn">HSN/SAC</th>
              <th class="sv-col-num text-end">Qty</th>
              <th class="sv-col-rate">
                <span class="block text-center">Rate (₹)</span>
                <select id="rate-mode" class="sv-input sv-input-sm mt-1" aria-label="Rate with or without GST">
                  <option value="exclusive">Exclusive GST</option>
                  <option value="inclusive">Inclusive GST</option>
                </select>
              </th>
              <th class="sv-col-disc">Disc.(%/₹)</th>
              <th class="sv-col-gst">GST Rate(%)</th>
              <th class="sv-col-num text-end">Amount (₹)</th>
              <th class="sv-col-del"><span class="sr-only">Remove</span></th>
            </tr>
          </thead>
          <tbody id="item-rows"></tbody>
          <tfoot>
            <tr>
              <td colspan="3">
                <div class="flex items-center gap-3">
                  <button type="button" id="add-row" class="sv-add-row">
                    <svg xmlns="http://www.w3.org/2000/svg" class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14"/><path d="M12 5v14"/></svg>
                    Add Row
                  </button>
                  <span class="text-sm text-muted-foreground">Subtotal</span>
                </div>
              </td>
              <td class="text-end" data-total="qty">0.00</td>
              <td></td>
              <td class="text-end" data-total="disc">0.00</td>
              <td></td>
              <td class="text-end" data-total="amount">0.00</td>
              <td></td>
            </tr>
          </tfoot>
        </table>
      </div>
    </section>

    {{-- One item row, copied by Add Row --}}
    <template id="item-row">
      <tr>
        <td class="sv-col-sr" data-sr></td>
        <td>
          <select data-field="item" class="sv-input">
            <option value="">Please select goods/service</option>
          </select>
        </td>
        <td><input type="text" data-field="hsn" maxlength="8" placeholder="4 to 8 digit" class="sv-input"></td>
        <td><input type="number" data-field="qty" min="0" step="any" class="sv-input text-end"></td>
        <td><input type="number" data-field="rate" min="0" step="any" class="sv-input text-end"></td>
        <td>
          <div class="sv-joined">
            <input type="number" data-field="disc" min="0" step="any" value="0" class="sv-input text-end" aria-label="Discount">
            <select data-field="disc_type" class="sv-input" aria-label="Discount in % or ₹">
              <option value="%">%</option>
              <option value="₹">₹</option>
            </select>
          </div>
        </td>
        <td>
          <select data-field="gst" class="sv-input" aria-label="GST rate">
            @foreach([0, 0.25, 3, 5, 12, 18, 28] as $rate)
              <option value="{{ $rate }}">{{ $rate }}%</option>
            @endforeach
          </select>
        </td>
        <td><input type="text" data-field="amount" readonly tabindex="-1" class="sv-input sv-readonly text-end"></td>
        <td class="sv-col-del">
          <button type="button" data-remove-row title="Remove row" aria-label="Remove row" class="sv-icon-button">
            <svg xmlns="http://www.w3.org/2000/svg" class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 6h18"/><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6"/><path d="M8 6V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/></svg>
          </button>
        </td>
      </tr>
    </template>
