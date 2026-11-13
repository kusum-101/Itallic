{{-- Asks why a sale is being rejected, then rejects it. One per page: any button with
     data-reject-url (the reject route) and data-sale-no opens it for that sale.
     Used by Incoming Vouchers (incoming-purchases) and its View page (show-incoming-purchase). --}}
<dialog id="reject-dialog" class="reject-dialog w-full max-w-md rounded-xl border border-border bg-card p-0 text-foreground">
  <form id="reject-dialog-form" method="POST">
    @csrf

    <div class="flex items-start gap-3 border-b border-border p-5">
      <span class="flex size-10 shrink-0 items-center justify-center rounded-lg" style="background-color: color-mix(in oklch, var(--destructive) 14%, transparent)">
        <i data-lucide="triangle-alert" class="size-5" style="color: var(--destructive-text)"></i>
      </span>
      <div>
        <h3 class="text-base font-semibold text-foreground">Reject sale <span id="reject-dialog-sale"></span>?</h3>
        <p class="mt-1 text-sm text-muted-foreground">It will not be saved in your books. The seller sees the reason you pick.</p>
      </div>
    </div>

    <fieldset class="space-y-2 p-5">
      <legend class="mb-2 text-sm font-medium text-foreground">Reason <span class="text-destructive-text">*</span></legend>
      @foreach(\App\Models\InterCompanyEntry::REJECT_REASONS as $reason)
        <label class="flex cursor-pointer items-center gap-2 text-sm text-foreground">
          <input type="radio" name="reject_reason" value="{{ $reason }}" required class="accent-primary">
          {{ $reason }}
        </label>
      @endforeach

      {{-- Only for Other: the reason in their own words --}}
      <textarea id="reject-note" name="reject_note" rows="3" maxlength="255" placeholder="Write the reason"
        hidden class="field-input mt-2 py-2"></textarea>
    </fieldset>

    <div class="flex justify-end gap-2 border-t border-border p-4">
      <button type="button" id="reject-dialog-cancel" class="rounded-lg border border-input px-4 py-2 text-sm font-medium transition-colors hover:bg-accent">Cancel</button>
      <button type="submit" class="rounded-lg px-4 py-2 text-sm font-medium text-primary-foreground transition-opacity hover:opacity-90" style="background-color: var(--destructive)">OK, Reject</button>
    </div>
  </form>
</dialog>

@push('scripts')
<script>
  (function() {
    var dialog = document.getElementById("reject-dialog");
    var form = document.getElementById("reject-dialog-form");
    var note = document.getElementById("reject-note");

    // Open it for the sale whose Reject was clicked, with nothing picked yet
    document.querySelectorAll("[data-reject-url]").forEach(function(button) {
      button.addEventListener("click", function() {
        form.action = button.dataset.rejectUrl;
        document.getElementById("reject-dialog-sale").textContent = button.dataset.saleNo;
        form.reset();
        showNote(false);
        dialog.showModal();
      });
    });

    // The text box shows (and must be filled) only for Other
    function showNote(show) {
      note.hidden = !show;
      note.required = show;
      if (show) note.focus();
    }

    form.addEventListener("change", function(e) {
      if (e.target.name === "reject_reason") showNote(e.target.value === "Other");
    });

    document.getElementById("reject-dialog-cancel").addEventListener("click", function() {
      dialog.close();
    });
  })();
</script>
@endpush
