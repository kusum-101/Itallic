{{-- Printed only (Print / PDF of a View page): the company's logo, name, address and GST No. on top.
     Hidden on screen (.print-only in public/css/custom.css). --}}
@php
  $printCompany = \App\Models\Company::find(session('company_id'));
  $printAddress = $printCompany?->billingAddress;
  $printLogo = $printCompany?->logoDataUri();
  $printLine = collect([$printAddress->address ?? null, $printAddress->city ?? null, $printAddress->state ?? null, $printAddress->pin_code ?? null])->filter()->join(', ');
@endphp
@if($printCompany)
<div class="print-only print-company-head">
  @if($printLogo)
    <img src="{{ $printLogo }}" alt="{{ $printCompany->company_name }} logo">
  @endif
  <div>
    <p class="print-company-name">{{ $printCompany->company_name }}</p>
    @if($printLine)<p>{{ $printLine }}</p>@endif
    @if($printCompany->gst)<p>GSTIN: {{ $printCompany->gst }}</p>@endif
  </div>
</div>
@endif
