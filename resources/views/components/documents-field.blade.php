{{-- The Documents field of every form that takes files (account vouchers, Material Inward / Outward,
     Quotation / Sales Order / Purchase Order / Work Order), so it looks and works the same everywhere:
     a small Attach button, the picked files right next to it, photos made smaller before upload, 1 MB a file.
     Needs voucher/document-picker-script inside the page's <script>, before its own submit handlers.

     @include('components.documents-field', [
         'label'     => 'Documents',            // optional, the field's name
         'class'     => 'col-2',                // optional, its place in the form-grid
         'documents' => $entry?->documents,     // saved documents (Edit page), or null
         'route'     => 'voucher-document',     // route that opens a saved document by its id
     ]) --}}
@php
  $documents = $documents ?? null;
@endphp
<div class="{{ $class ?? 'col-2' }}">
  <p class="block text-sm font-medium text-foreground">{{ $label ?? 'Documents' }}</p>
  {{-- The real file input is hidden (sr-only), the Attach label is the button that opens it.
       data-compress: photos are made smaller before upload; data-max-kb: same limit as the server (1 MB) --}}
  <input type="file" id="documents" name="documents[]" multiple accept="image/jpeg,image/png,image/webp,.pdf" class="sr-only"
    data-compress data-max-kb="1024" data-error="documents-error">
  <div class="mt-1.5 flex flex-wrap items-center gap-2">
    <label for="documents" class="inline-flex cursor-pointer items-center gap-1.5 rounded-lg border border-input bg-background px-3 py-1.5 text-sm text-foreground transition-colors hover:bg-accent" title="Images or PDF, up to 1 MB each, 10 at a time. Photos are made smaller automatically.">
      <i data-lucide="paperclip" class="size-4"></i> Attach
    </label>
    {{-- Picked files show here, right next to Attach (filled by voucher/document-picker-script).
         display: contents -> each file sits in this row like the button itself, and an empty list takes no space --}}
    <ul id="document-list" style="display: contents"></ul>
    <span class="text-xs text-muted-foreground">Image / PDF, max 1 MB</span>
  </div>
  {{-- A file too big even after making it smaller (filled by voucher/document-picker-script) --}}
  <p id="documents-error" class="mt-1 text-sm text-destructive-text" hidden></p>
  @error('documents')
    <p class="mt-1 text-sm text-destructive-text">{{ $message }}</p>
  @enderror
  @error('documents.*')
    <p class="mt-1 text-sm text-destructive-text">{{ $message }}</p>
  @enderror

  {{-- Edit page: the documents already saved. Tick "Remove" to delete one on Update --}}
  @if($documents && $documents->isNotEmpty())
    <p class="mt-2 text-xs text-muted-foreground">Saved documents:</p>
    <ul class="mt-1 flex flex-wrap gap-2">
      @foreach($documents as $document)
      <li class="flex items-center gap-2 rounded-lg border border-input bg-background px-3 py-2 text-sm text-foreground">
        <a href="{{ route($route, $document->id) }}" target="_blank" class="max-w-xs truncate text-primary-text underline" title="{{ $document->original_name }}">{{ $document->original_name }}</a>
        <label class="flex items-center gap-1 text-xs text-destructive-text">
          <input type="checkbox" name="remove_documents[]" value="{{ $document->id }}" @checked(in_array($document->id, (array) old('remove_documents', [])))> Remove
        </label>
      </li>
      @endforeach
    </ul>
  @endif
</div>
