{{-- Print / PDF button of a View page: opens the browser's print box, where "Save as PDF" makes the PDF.
     The print styles at the end of public/css/custom.css leave out the sidebar, header and buttons. --}}
<button type="button" onclick="window.print()" class="no-print inline-flex items-center gap-1.5 rounded-lg border border-input px-4 py-2 text-sm font-medium text-foreground transition-colors hover:bg-accent">
  <i data-lucide="printer" class="size-4"></i> Print / PDF
</button>
