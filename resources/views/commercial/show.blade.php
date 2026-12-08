{{-- View / Print page of a saved Quotation, Sales Order, Purchase Order or Work Order (CommercialController::show; $doc says which one).
     A page of its own (no sidebar),
     so Print / Save as PDF gives just the quotation; the button bar is hidden when printing. --}}
@php
  $money = fn ($value) => number_format((float) $value, 2);
  $isQuotation = $doc['route'] == 'quotations';
  $isSalesOrder = $doc['route'] == 'sales-orders';
  $order = $isQuotation ? $record->salesOrder : null;
  $canMakeOrder = $isQuotation && !$order && !in_array($record->status, \App\Http\Controllers\Voucher\SalesOrderController::CLOSED_QUOTATION);
  $inter = (float) $record->igst > 0;
  $companyLine = collect([$companyAddress->address ?? null, $companyAddress->city ?? null, $companyAddress->state ?? null])->filter()->join(', ')
    . (!empty($companyAddress->pin_code) ? ' - ' . $companyAddress->pin_code : '');
  // Scope of Work can be long: the table says "Annexure 1, 2 ..." and the full text is printed below.
  // Numbered in line order, only the lines that have a scope: [line id => annexure number]
  $annexures = $record->lines->filter(fn ($line) => trim((string) $line->scope_of_work) !== '')
    ->values()->mapWithKeys(fn ($line, $index) => [$line->id => $index + 1]);
@endphp
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>{{ $doc['label'] }} {{ $record->docNo() }}</title>
<style>
  :root { --ink: #1f2430; --muted: #646b7a; --line: #dfe2e8; --tint: #f4f5f8; --accent: #5b4bd6; --paper: #fff; --page: #e9ebf0; }
  @media (prefers-color-scheme: dark) {
    :root { --ink: #e6e8ee; --muted: #a2a8b6; --line: #343a48; --tint: #232836; --accent: #9d92ff; --paper: #181c26; --page: #0f121a; }
  }
  * { box-sizing: border-box; }
  body { margin: 0; background: var(--page); color: var(--ink); font: 13px/1.45 "Segoe UI", Arial, sans-serif; }
  .bar { position: sticky; top: 0; z-index: 1; display: flex; flex-wrap: wrap; gap: 8px; justify-content: center; padding: 10px 16px; background: var(--paper); border-bottom: 1px solid var(--line); }
  .bar a, .bar button { padding: 7px 14px; border: 1px solid var(--line); border-radius: 8px; background: var(--paper); color: var(--ink); font: inherit; font-weight: 500; text-decoration: none; cursor: pointer; }
  .bar .primary { border-color: var(--accent); background: var(--accent); color: #fff; }
  .bar .green { border-color: #1d9a55; background: #1d9a55; color: #fff; }
  .flash { max-width: 920px; margin: 16px auto 0; padding: 8px 12px; border: 1px solid var(--flash); border-radius: 8px; background: color-mix(in srgb, var(--flash) 10%, var(--paper)); color: var(--ink); }
  @media print { .flash { display: none; } }
  .page { max-width: 920px; margin: 24px auto; padding: 32px 36px; background: var(--paper); border-radius: 10px; box-shadow: 0 2px 12px rgba(0,0,0,.08); }
  header { display: flex; flex-wrap: wrap; justify-content: space-between; gap: 24px; padding-bottom: 16px; border-bottom: 3px solid var(--accent); }
  h1 { margin: 0; font-size: 22px; letter-spacing: .02em; }
  .brand { display: flex; flex: 1 1 0; min-width: 0; align-items: flex-start; gap: 14px; }
  .logo { flex-shrink: 0; max-width: 130px; max-height: 64px; object-fit: contain; }
  .meta { flex-shrink: 0; }
  h2 { margin: 0 0 4px; font-size: 12px; text-transform: uppercase; letter-spacing: .05em; color: var(--muted); }
  .meta { text-align: right; }
  .meta div { margin-top: 2px; }
  .meta b { display: inline-block; min-width: 120px; color: var(--muted); font-weight: 500; }
  .status { display: inline-block; margin-top: 6px; padding: 2px 10px; border-radius: 999px; background: var(--tint); font-size: 12px; font-weight: 600; }
  .parties { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 16px; margin: 18px 0; }
  .box { padding: 10px 12px; border: 1px solid var(--line); border-radius: 8px; }
  .box p { margin: 2px 0; }
  .small { color: var(--muted); font-size: 12px; }
  .strip { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 8px; margin-bottom: 16px; }
  .strip div { padding: 8px 10px; background: var(--tint); border-radius: 6px; }
  .strip span { display: block; color: var(--muted); font-size: 11px; }
  .table-wrap { overflow-x: auto; }
  table { width: 100%; min-width: 720px; border-collapse: collapse; }
  th { padding: 8px 6px; background: var(--tint); font-size: 11px; text-align: left; text-transform: uppercase; color: var(--muted); }
  td { padding: 8px 6px; border-bottom: 1px solid var(--line); vertical-align: top; }
  .num { text-align: right; font-variant-numeric: tabular-nums; white-space: nowrap; }
  .type { display: inline-block; padding: 1px 7px; border-radius: 4px; font-size: 11px; background: color-mix(in srgb, var(--accent) 15%, transparent); color: var(--accent); }
  .type.acc { background: color-mix(in srgb, #1d9a55 15%, transparent); color: #1d9a55; }
  .bottom { display: grid; grid-template-columns: minmax(0, 1fr) 300px; gap: 24px; margin-top: 18px; }
  .totals div { display: flex; justify-content: space-between; padding: 4px 0; }
  .totals .grand { margin-top: 6px; padding-top: 8px; border-top: 2px solid var(--ink); font-size: 16px; font-weight: 700; }
  ol { margin: 6px 0 0; padding-left: 18px; }
  .sign { display: flex; justify-content: space-between; gap: 24px; margin-top: 48px; color: var(--muted); }
  .sign div { min-width: 200px; padding-top: 6px; border-top: 1px solid var(--line); text-align: center; }
  .annexure-link { color: var(--accent); font-weight: 600; white-space: nowrap; text-decoration: none; }
  .annexure + .annexure { margin-top: 24px; padding-top: 20px; border-top: 1px solid var(--line); }
  .annexure h3 { margin: 0; font-size: 16px; }
  .annexure .small { margin: 4px 0 10px; }
  .annexure-text { white-space: pre-line; overflow-wrap: anywhere; }
  @media (max-width: 700px) {
    .page { margin: 0; padding: 20px 16px; border-radius: 0; }
    .parties, .strip, .bottom { grid-template-columns: minmax(0, 1fr); }
    .meta { text-align: left; }
  }
  .item-name { overflow-wrap: anywhere; }
  /* Item name in normal text; its specification (e.g. Approved Make) below it in bold */
  .item-name .spec { display: inline-block; margin-top: 2px; color: var(--ink); font-weight: 700; white-space: pre-line; }
  @page { size: A4; margin: 10mm; }
  @media print {
    :root { --ink: #1f2430; --muted: #646b7a; --line: #dfe2e8; --tint: #f4f5f8; --accent: #5b4bd6; --paper: #fff; }
    body { background: #fff; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
    .bar { display: none; }
    .page { max-width: none; margin: 0; padding: 0; border-radius: 0; box-shadow: none; }
    header { flex-wrap: nowrap; }
    /* The items table fits the paper width: no scroll, no min width, smaller text, long words wrap */
    .table-wrap { overflow: visible; }
    table { min-width: 0; font-size: 10.5px; }
    th { padding: 6px 4px; font-size: 9.5px; }
    td { padding: 6px 4px; }
    td .small { font-size: 10px; }
    tr { break-inside: avoid; }
    thead { display: table-header-group; }
    .bottom, .sign { break-inside: avoid; }
    .annexures { break-before: page; }
    .annexure-link { color: inherit; }
  }
</style>
</head>
<body>
  <div class="bar">
    <a href="{{ route($doc['route'] . '.index') }}">← List</a>
    <a href="{{ route($doc['route'] . '.edit', $record->id) }}">Edit</a>
    <a href="{{ route($doc['route'] . '.create') }}">Add New</a>
    {{-- Quotation: make its Sales Order (or open it) --}}
    @if($order)
      <a href="{{ route('sales-orders.show', $order->id) }}">Sales Order {{ $order->docNo() }}</a>
    @elseif($canMakeOrder)
      <a href="{{ route('sales-orders.create', ['quotation' => $record->id]) }}" class="green">Make Sales Order →</a>
    @endif
    {{-- Quotation: send its items to vendors for rates (Rate Card), and open the last one sent --}}
    @if($isQuotation)
      @php $lastRateRequest = \App\Models\RateRequest::where('quotation_id', $record->id)->latest('id')->first(); @endphp
      @if($lastRateRequest && \App\Support\Access::allowsRoute('rate-cards.show'))
        <a href="{{ route('rate-cards.show', $lastRateRequest->id) }}">Vendor Rates</a>
      @endif
      @if(\App\Support\Access::allowsRoute('rate-cards.create'))
        <a href="{{ route('rate-cards.create', ['quotation' => $record->id]) }}">Get Vendor Rates →</a>
      @endif
    @endif
    @if($isSalesOrder && $record->quotation)
      <a href="{{ route('quotations.show', $record->quotation->id) }}">Quotation {{ $record->quotation->docNo() }}</a>
    @endif
    {{-- Sales Order: make its sale (or open it) --}}
    @if($isSalesOrder && $record->sale)
      <a href="{{ route('sales.show', $record->sale->id) }}">Sale {{ $record->sale->voucher_no }}</a>
    @elseif($isSalesOrder && $record->status != 'Cancelled')
      <a href="{{ route('sales', ['sales_order' => $record->id]) }}" class="green">Make Sale →</a>
    @endif
    <button type="button" class="primary" onclick="window.print()">Print / PDF</button>
  </div>

  @foreach(['success' => '#1d9a55', 'error' => '#c23b3b'] as $kind => $color)
    @if(session($kind))
      <p class="flash" style="--flash: {{ $color }}">{{ session($kind) }}</p>
    @endif
  @endforeach

  <div class="page">
    <header>
      <div class="brand">
        @if($logo = $company?->logoDataUri())
          <img src="{{ $logo }}" alt="{{ $company->company_name }} logo" class="logo">
        @endif
        <div>
        <h1>{{ strtoupper($doc['label']) }}</h1>
        <p style="margin:6px 0 0;font-size:15px;font-weight:600">{{ $company?->company_name }}</p>
        @if($companyLine)<p class="small">{{ $companyLine }}</p>@endif
        </div>
      </div>
      <div class="meta">
        <div><b>{{ $doc['noLabel'] }}</b> {{ $record->docNo() }}</div>
        <div><b>{{ $doc['dateLabel'] }}</b> {{ $record->docDate()->format('d-M-Y') }}</div>
        <div><b>{{ $doc['secondDateLabel'] }}</b> {{ $record->secondDate()->format('d-M-Y') }}</div>
        @if($isSalesOrder && $record->quotation)<div><b>Quotation No</b> {{ $record->quotation->docNo() }}</div>@endif
        @if($record->po_no)<div><b>{{ $doc['refLabel'] }}</b> {{ $record->po_no }}</div>@endif
        <span class="status">{{ $record->status }}</span>
      </div>
    </header>

    <div class="parties">
      <div class="box">
        <h2>{{ $doc['party'] }}</h2>
        <p style="font-weight:600">{{ $record->client->name ?? '-' }}</p>
        <p class="small">GSTIN: {{ $record->client_gst_no ?: '-' }}</p>
      </div>
      <div class="box">
        <h2>Billing Address</h2>
        <p>{{ $record->billing_address ?: '-' }}</p>
      </div>
      <div class="box">
        <h2>Shipping Address</h2>
        <p>{{ $record->shipping_address ?: '-' }}</p>
      </div>
    </div>

    <div class="strip">
      <div><span>Location (Place of Supply)</span>{{ $record->placeOfSupply->name ?? '-' }}</div>
      <div><span>Payment Terms</span>{{ $record->payment_terms ?: '-' }}</div>
      @if($doc['proforma'])
      <div><span>Proforma Invoice</span>{{ $record->proforma_percent ? $record->proforma_percent . '%' : '-' }}{{ $record->proforma_type ? ' ' . $record->proforma_type : '' }}</div>
      @endif
      <div><span>Discount Type</span>{{ ['%' => 'Percentage (%)', '₹' => 'Amount (₹)'][$record->discount_type] ?? 'None' }}</div>
    </div>

    <div class="table-wrap">
      <table>
        <thead>
          <tr>
            <th>S.No.</th><th>Type</th><th>Item / Service</th><th>HSN/SAC</th><th>UOM</th>
            <th class="num">Qty</th><th class="num">Rate</th>
            @if($record->discount_type)<th class="num">Discount</th>@endif
            <th class="num">Taxable</th><th class="num">Tax</th><th class="num">Amount</th><th>Scope of Work</th>
          </tr>
        </thead>
        <tbody>
          @foreach($record->lines as $line)
          <tr>
            <td>{{ $line->sort }}</td>
            <td><span class="type {{ $line->line_type == 'account' ? 'acc' : '' }}">{{ $line->line_type == 'account' ? 'Services' : 'Goods' }}</span></td>
            <td class="item-name"><span>{{ $line->name }}</span>@if($line->specification)<br><span class="small spec">{{ $line->specification }}</span>@endif</td>
            <td>{{ $line->hsn_code }}</td>
            <td>{{ $line->unit_name }}</td>
            <td class="num">{{ rtrim(rtrim(number_format((float) $line->qty, 3, '.', ''), '0'), '.') }}</td>
            <td class="num">{{ $money($line->rate) }}</td>
            @if($record->discount_type)<td class="num">{{ (float) $line->discount_amount ? $money($line->discount_amount) : '-' }}</td>@endif
            <td class="num">{{ $money($line->taxable_amount) }}</td>
            <td class="num">{{ $money($line->tax_amount) }}<br><span class="small">{{ (float) $line->tax_percent }}%</span></td>
            <td class="num"><b>{{ $money($line->amount) }}</b></td>
            <td class="small">
              @if(isset($annexures[$line->id]))
                <a href="#annexure-{{ $annexures[$line->id] }}" class="annexure-link">Annexure {{ $annexures[$line->id] }}</a>
              @else
                -
              @endif
            </td>
          </tr>
          @endforeach
        </tbody>
      </table>
    </div>

    <div class="bottom">
      <div>
        <p><b>Amount In Word :</b> {{ \App\Models\CommercialDocument::amountInWords($record->total_amount) }}</p>
        @if($record->terms->isNotEmpty())
          <h2 style="margin-top:14px">Terms &amp; Conditions</h2>
          <ol>
            @foreach($record->terms as $term)
              <li>{{ $term->text }}</li>
            @endforeach
          </ol>
        @endif
        @if($record->documents->isNotEmpty())
          <h2 style="margin-top:14px">{{ $doc['documentLabel'] }}s</h2>
          @foreach($record->documents as $document)
            <a href="{{ route($doc['documentRoute'], $document->id) }}" target="_blank" style="color:var(--accent)">{{ $document->original_name }}</a>@if(!$loop->last), @endif
          @endforeach
        @endif
      </div>
      <div class="totals">
        <div><span>Taxable Amount</span><span class="num">₹{{ $money($record->taxable_amount) }}</span></div>
        @if($inter)
          <div><span>IGST</span><span class="num">₹{{ $money($record->igst) }}</span></div>
        @else
          <div><span>CGST</span><span class="num">₹{{ $money($record->cgst) }}</span></div>
          <div><span>SGST</span><span class="num">₹{{ $money($record->sgst) }}</span></div>
        @endif
        <div><span>Round Off</span><span class="num">{{ $record->round_off < 0 ? '-' : '' }}₹{{ $money(abs($record->round_off)) }}</span></div>
        <div class="grand"><span>Total Amount</span><span class="num">₹{{ $money($record->total_amount) }}</span></div>
      </div>
    </div>

    <div class="sign">
      <div>{{ $doc['acceptLabel'] }}</div>
      <div>For {{ $company?->company_name }}<br>Authorised Signatory</div>
    </div>
  </div>

  {{-- The full Scope of Work of each line, on its own page when printed --}}
  @if($annexures->isNotEmpty())
  <div class="page annexures">
    @foreach($record->lines as $line)
      @continue(!isset($annexures[$line->id]))
      <section class="annexure" id="annexure-{{ $annexures[$line->id] }}">
        <h3>Annexure {{ $annexures[$line->id] }}: Scope of Work</h3>
        <p class="small">{{ $doc['noLabel'] }} {{ $record->docNo() }} · S.No. {{ $line->sort }} · {{ $line->name }}</p>
        <div class="annexure-text">{{ $line->scope_of_work }}</div>
      </section>
    @endforeach
  </div>
  @endif
</body>
</html>
