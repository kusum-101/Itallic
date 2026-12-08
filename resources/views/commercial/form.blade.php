@extends('layouts.app')

@section('title', ($record ? 'Edit ' : 'Add ') . $doc['label'])

@section('content')

  {{-- Add / Edit form of a Quotation or a Sales Order (CommercialController; $doc says which one).
       $record: the saved one being edited (null on Add). $source: another document to start from
       (a new Sales Order made from a quotation): its client, lines, terms and other details fill the form.
       A quotation is the first step (no Service Request). Each line is an Inventory item (Items master
       fills HSN, UOM, Tax %) or an Account line (a Sales Accounts ledger, e.g. a service, HSN / SAC typed in).
       The lines and terms are kept in the script and sent as lines[n][...] / terms[] on Submit;
       the server works the amounts out again. Tax: CGST + SGST when the Location (place of supply)
       is this company's state, else IGST. pv-* / qt-* classes: public/css/custom.css --}}
  @php
    // What fills the form: the saved one, else the one it is made from, else the one being copied
    // ("Copy details from" on Add Quotation: not its dates, status or client's PO No)
    $copyFrom = $copyFrom ?? null;
    $copyOptions = $copyOptions ?? null;
    $q = $record ?? $source ?? $copyFrom;
    $dated = $record ?? $source;
    $input = 'mt-1.5 h-10 w-full rounded-lg border border-input bg-background px-3 text-sm outline-none focus:border-ring focus:ring-1 focus:ring-ring/20';
    $readonly = 'mt-1.5 h-10 w-full cursor-not-allowed rounded-lg border border-input bg-muted px-3 text-sm text-muted-foreground outline-none';
    $textarea = 'mt-1.5 w-full rounded-lg border border-input bg-background px-3 py-2 text-sm outline-none focus:border-ring focus:ring-1 focus:ring-ring/20';
    $label = 'block text-sm font-medium text-foreground';
    $required = '<span class="text-destructive-text">*</span>';
    // The quotation this Sales Order is (or will be) made from
    $fromQuotation = $source ?? ($record && $record instanceof \App\Models\SalesOrder ? $record->quotation : null);

    // Words the script uses in its messages (client / supplier, the Services ledgers' group)
    $scriptLabels = [
        'doc'        => $doc['label'],
        'date'       => $doc['dateLabel'],
        'second'     => $doc['secondDateLabel'],
        'party'      => $doc['party'],
        'partyShort' => $doc['partyShort'],
        'services'   => implode(' / ', $doc['serviceGroups']),
    ];

    // The lines and terms to start with: the form sent back with an error, else the saved / source one
    $startLines = old('lines') ?? ($q ? $q->lines->map(fn ($line) => [
        'type'          => $line->line_type,
        'item_id'       => $line->item_id,
        'ledger_id'     => $line->ledger_id,
        'hsn'           => $line->hsn_code,
        'unit_id'       => $line->unit_id,
        'qty'           => (float) $line->qty,
        'rate'          => (float) $line->rate,
        'disc'          => (float) $line->discount,
        'tax'           => (float) $line->tax_percent,
        'specification' => $line->specification,
        'scope'         => $line->scope_of_work,
        'name'          => $line->name,
        'unit_name'     => $line->unit_name,
    ])->values()->all() : []);
    $startTerms = old('terms') ?? ($q ? $q->terms->pluck('text')->all() : []);
  @endphp

  <div class="flex items-center gap-2">
    @include('components.back', ['url' => route($doc['route'] . '.index')])
    <h1 class="text-xl font-bold tracking-tight text-foreground">{{ $record ? 'Edit ' . $doc['label'] . ' ' . $record->docNo() : 'Add ' . $doc['label'] }}</h1>
  </div>

  {{-- Copy details from (Add Quotation): its own GET form; picking one reloads this page with ?copy=id --}}
  @if($copyOptions !== null && !$record)
  <form action="{{ route($doc['route'] . '.create') }}" method="GET" class="mt-4 flex flex-wrap items-center gap-2 rounded-xl border border-border bg-card p-4">
    <label for="copy_from" class="flex items-center gap-2 text-sm font-medium text-foreground">
      <i data-lucide="copy" class="size-4 text-muted-foreground"></i> Copy details from
    </label>
    <select id="copy_from" name="copy" onchange="this.form.submit()" class="h-10 w-full rounded-lg border border-input bg-background px-3 text-sm sm:w-96">
      <option value="">Select {{ strtolower($doc['label']) }}</option>
      @foreach($copyOptions as $option)
        <option value="{{ $option->id }}" @selected($copyFrom?->id == $option->id)>{{ $option->docNo() }} · {{ $option->client->name ?? '-' }} · {{ $option->docDate()?->format('d-m-Y') }} · ₹{{ number_format($option->total_amount, 2) }}</option>
      @endforeach
    </select>
    @if($copyFrom)
      <a href="{{ route($doc['route'] . '.create') }}" class="flex h-10 items-center rounded-lg border border-input px-4 text-sm font-medium text-foreground transition-colors hover:bg-accent">
        Clear
      </a>
    @endif
  </form>

  @if($copyFrom)
  <div class="mt-3 flex items-start gap-2 rounded-lg border border-primary bg-accent px-3 py-3 text-sm text-foreground">
    <i data-lucide="info" class="size-4 shrink-0 text-primary-text"></i>
    <p>
      <span class="font-medium text-primary-text">Copied from {{ $copyFrom->docNo() }}:</span>
      its client, addresses, lines, terms and other details are filled in below. Set the dates, change what is different, and Submit.
      {{ $copyFrom->docNo() }} itself is not changed.
    </p>
  </div>
  @endif
  @endif

  @if($source)
  <div class="mt-3 rounded-lg border border-border px-4 py-2" style="background: color-mix(in oklch, var(--primary) 8%, transparent)">
    <p class="text-sm text-foreground">Made from Quotation <span class="font-semibold">{{ $source->docNo() }}</span>: its client, lines and terms are filled in. Change anything you need, then Submit.</p>
  </div>
  @endif

  {{-- e.g. a Purchase Order opened from an RFQ, with lines it could not fill --}}
  @if(session('warning'))
  <div class="mt-3 rounded-lg border border-border px-4 py-2" style="background: color-mix(in oklch, #f59e0b 12%, transparent)">
    <p class="text-sm text-foreground">{{ session('warning') }}</p>
  </div>
  @endif

  @if($errors->any())
  <div class="mt-3 rounded-lg border border-border px-4 py-2" style="background: color-mix(in oklch, var(--destructive) 10%, transparent)">
    <p class="text-sm text-destructive-text">{{ $errors->first() }}</p>
  </div>
  @endif

  <form id="quotation-form" action="{{ $record ? route($doc['route'] . '.update', $record->id) : route($doc['route'] . '.store') }}" method="POST" enctype="multipart/form-data" data-enter-next class="form-grid mt-4 form-card" novalidate>
    @csrf
    @if($record)
      @method('PUT')
    @endif
    @if($source)
      <input type="hidden" name="quotation_id" value="{{ $source->id }}">
    @endif
    <div class="form-card-head col-full">{{ $record ? 'Edit' : 'Add' }} {{ $doc['label'] }}</div>

    {{-- New Sales Order: pick the quotation it is made from. Picking one opens this page again
         filled from it (client, addresses, lines, terms, Delivery Date = its Completion Date) --}}
    @isset($openQuotations)
    <div class="col-full qt-pick">
      <label for="from_quotation" class="{{ $label }}">Quotation No</label>
      <select id="from_quotation" data-url="{{ route($doc['route'] . '.create') }}" class="{{ $input }}">
        <option value="">Without a quotation</option>
        @foreach($openQuotations as $open)
          <option value="{{ $open->id }}" @selected($source?->id == $open->id)>{{ $open->docNo() }} · {{ $open->client->name ?? '-' }} · ₹{{ number_format($open->total_amount, 2) }} · {{ $open->status }}</option>
        @endforeach
      </select>
      <p class="mt-1 text-xs text-muted-foreground">
        {{ $openQuotations->isEmpty() ? 'No open quotation (every one already has a Sales Order, or is Rejected / Cancelled).' : 'Pick a quotation to fill this Sales Order from it. Only quotations without a Sales Order (and not Rejected / Cancelled) are listed.' }}
      </p>
    </div>
    @endisset

    <!-- No | Date | Second date | Status -->
    <div>
      <label for="quotation_no" class="{{ $label }}">{{ $doc['noLabel'] }}</label>
      {{-- Add page: the number it will get (given on save) --}}
      <input type="text" id="quotation_no" value="{{ $number }}" readonly tabindex="-1" class="{{ $readonly }} font-mono font-semibold text-foreground">
      @if($fromQuotation)
        <p class="mt-1 text-xs text-muted-foreground">From Quotation <a href="{{ route('quotations.show', $fromQuotation->id) }}" target="_blank" class="text-primary-text underline">{{ $fromQuotation->docNo() }}</a></p>
      @endif
    </div>

    <div>
      <label for="quotation_date" class="{{ $label }}">{{ $doc['dateLabel'] }} {!! $required !!}</label>
      @php $dateYear = $record ? \App\Support\FinancialYear::of($record->docDate()) : \App\Support\FinancialYear::selected(); @endphp
      {{-- Only dates of its financial year: the year picked in the header for a new one --}}
      <input type="date" id="quotation_date" name="doc_date" required
        value="{{ old('doc_date', ($record?->docDate() ?? \App\Support\FinancialYear::defaultDate())->format('Y-m-d')) }}"
        min="{{ \App\Support\FinancialYear::start($dateYear)->format('Y-m-d') }}"
        max="{{ \App\Support\FinancialYear::end($dateYear)->format('Y-m-d') }}"
        class="{{ $input }}">
    </div>

    <div>
      <label for="completion_date" class="{{ $label }}">{{ $doc['secondDateLabel'] }} {!! $required !!}</label>
      {{-- From a quotation: its Completion Date --}}
      <input type="date" id="completion_date" name="second_date" required value="{{ old('second_date', $dated?->secondDate()?->format('Y-m-d')) }}" class="{{ $input }}">
    </div>

    <div>
      <label for="quotation_status" class="{{ $label }}">{{ $doc['label'] }} Status {!! $required !!}</label>
      <select id="quotation_status" name="status" required class="{{ $input }}">
        @foreach($doc['statuses'] as $status)
          <option @selected(old('status', $record?->status ?? $doc['defaultStatus']) == $status)>{{ $status }}</option>
        @endforeach
      </select>
    </div>

    <!-- Own Company | Client Company (Supplier / Vendor on a Purchase / Work Order) -->
    <div class="col-2">
      <label for="own_company" class="{{ $label }}">Own Company {!! $required !!}</label>
      <input type="text" id="own_company" value="{{ $company?->company_name }}" readonly tabindex="-1" class="{{ $readonly }}">
    </div>

    <div class="col-2">
      <div class="flex items-center gap-1.5">
        <label for="client" class="{{ $label }}">{{ $doc['party'] }} {!! $required !!}</label>
        @include('components.add-new', ['route' => 'ledgers.create', 'title' => 'Add new ' . $doc['partyShort']])
      </div>
      <select id="client" name="client_ledger_id" required class="{{ $input }}">
        <option value="">Select</option>
        @foreach($customers as $customer)
          <option value="{{ $customer->id }}" @selected(old('client_ledger_id', $q?->client_ledger_id) == $customer->id)>{{ $customer->name }}{{ $customer->gst_no ? ', ' . $customer->gst_no : '' }}</option>
        @endforeach
      </select>
      <p class="mt-1 text-xs text-muted-foreground">Ledgers under {{ implode(' / ', $doc['partyGroups']) }}.</p>
    </div>

    <!-- Place of Supply | GST Type | Billing Address | Shipping Address -->
    <div class="col-full qt-row-address"
      id="client-addresses"
      {{-- Edit page: what is saved, for when it isn't one of the ledger's addresses any more --}}
      data-saved-client="{{ $q?->client_ledger_id }}"
      data-saved-shipping="{{ $q?->shipping_address }}"
      {{-- Only the saved one itself can keep an address that is no longer in the ledger --}}
      data-allow-saved="{{ $record ? 1 : 0 }}"
      data-start-shipping="{{ old('shipping_address_id') }}"
      data-start-place="{{ old('place_of_supply_id', $q?->place_of_supply_id) }}">
      <div>
        <label for="location" class="{{ $label }}">Place of Supply {!! $required !!}</label>
        {{-- The shipping address's state unless another one is picked --}}
        <select id="location" name="place_of_supply_id" required class="{{ $input }}">
          <option value="">Select</option>
          @foreach($states as $state)
            <option value="{{ $state->id }}">{{ $state->name }}</option>
          @endforeach
        </select>
      </div>

      <div>
        <label for="gst_type" class="{{ $label }}">GST Type</label>
        {{-- Only shown: same state as the company = CGST + SGST, another state = IGST --}}
        <input type="text" id="gst_type" value="" readonly tabindex="-1" class="{{ $readonly }}">
      </div>

      <div>
        <label for="billing_address" class="{{ $label }}">Billing Address {!! $required !!}</label>
        {{-- Only shown: the server reads the billing address from the client's ledger --}}
        <select id="billing_address" required class="{{ $input }}">
          <option value="">Select</option>
        </select>
      </div>

      <div>
        <label for="shipping_address" class="{{ $label }}">Shipping Address {!! $required !!}</label>
        <select id="shipping_address" name="shipping_address_id" required class="{{ $input }}">
          <option value="">Select</option>
        </select>
      </div>
    </div>

    {{-- New Purchase Order: the picked supplier's quotes on RFQs (its Final Rates) without a PO yet.
         Picking one opens this page again filled from it (lines at the Final Rates, Supplier Ref No) --}}
    @isset($rateQuotes)
    @php $pickedQuote = old('rate_request_vendor_id'); @endphp
    <div class="col-full">
      <input type="hidden" name="rate_request_vendor_id" value="{{ $pickedQuote }}">
      <label for="rate_quote" class="{{ $label }}">Supplier Quotation (RFQ)</label>
      <select id="rate_quote" data-url="{{ route($doc['route'] . '.create') }}" class="{{ $input }}">
        <option value="">Without a quotation</option>
        @foreach($rateQuotes as $quote)
          <option value="{{ $quote['vendor']->id }}" data-ledger="{{ $quote['vendor']->ledger_id }}" @selected($pickedQuote == $quote['vendor']->id)>
            {{ $quote['vendor']->rateRequest->label() }} · {{ $quote['vendor']->rateRequest->created_at->format('d-m-Y') }} · {{ count($quote['input']['lines']) }} item(s) · ₹{{ number_format($quote['amount'], 2) }}
          </option>
        @endforeach
      </select>
      @error('rate_request_vendor_id')
        <p class="mt-1 text-sm text-destructive-text">{{ $message }}</p>
      @enderror
      <p class="mt-1 text-xs text-muted-foreground" data-rate-quote-hint>Pick the supplier first: its RFQs without a Purchase Order are listed. Picking one fills the items at their Final Rates.</p>
    </div>
    @endisset

    <!-- Payment Terms | Discount Type | PO No | Proforma Invoice (%) -->
    <div>
      <label for="payment_terms" class="{{ $label }}">Payment Terms</label>
      <input type="text" id="payment_terms" name="payment_terms" value="{{ old('payment_terms', $q?->payment_terms) }}" maxlength="255" placeholder="e.g. 30 days" class="{{ $input }}">
    </div>

    <div>
      <label for="discount_type" class="{{ $label }}">Discount Type</label>
      {{-- Shows the Discount box on the line, in % or ₹ --}}
      <select id="discount_type" name="discount_type" class="{{ $input }}">
        <option value="">Select</option>
        <option value="%" @selected(old('discount_type', $q?->discount_type) == '%')>Percentage (%)</option>
        <option value="₹" @selected(old('discount_type', $q?->discount_type) == '₹')>Amount (₹)</option>
      </select>
    </div>

    <div>
      <label for="po_no" class="{{ $label }}">{{ $doc['refLabel'] }}</label>
      <input type="text" id="po_no" name="po_no" value="{{ old('po_no', $dated?->po_no) }}" maxlength="100" placeholder="{{ $doc['refPlaceholder'] }}" class="{{ $input }}">
    </div>

    {{-- Proforma Invoice: Quotation / Sales Order only --}}
    @if($doc['proforma'])
    <div>
      <label for="proforma_percent" class="{{ $label }}">Proforma Invoice (%)</label>
      <select id="proforma_percent" name="proforma_percent" class="{{ $input }}">
        <option value="">Select</option>
        @foreach($proformaPercents as $percent)
          <option value="{{ $percent }}" @selected(old('proforma_percent', $q?->proforma_percent) == $percent)>{{ $percent }}%</option>
        @endforeach
      </select>
    </div>

    <!-- Proforma Invoice Type | Documents -->
    <div>
      <label for="proforma_type" class="{{ $label }}">Proforma Invoice Type</label>
      <select id="proforma_type" name="proforma_type" class="{{ $input }}">
        <option value="">Select</option>
        @foreach($proformaTypes as $proformaType)
          <option @selected(old('proforma_type', $q?->proforma_type) == $proformaType)>{{ $proformaType }}</option>
        @endforeach
      </select>
    </div>
    @endif

    {{-- Without Proforma: the 4th field of the Payment Terms row --}}
    @include('components.documents-field', [
        'label'     => $doc['documentLabel'],
        'class'     => $doc['proforma'] ? 'col-2' : '',
        'documents' => $record?->documents,
        'route'     => $doc['documentRoute'],
    ])

    <!-- ===== Line Item (no names: the script sends the lines) ===== -->
    <div class="col-full qt-section" id="line-item">
      <h2 class="qt-section-title">{{ $doc['label'] }} Line Item</h2>

      <div class="qt-row-6">
        <div>
          <label for="line_type" class="{{ $label }}">Type {!! $required !!}</label>
          {{-- Inventory (Goods): an item of the Items master. Account (Services): a ledger of $doc['serviceGroups'].
               Only the types $doc['lineTypes'] allows (a Purchase Order: Goods, a Work Order: Services) --}}
          <select id="line_type" class="{{ $input }}">
            @foreach(['inventory' => 'Goods', 'account' => 'Services'] as $typeValue => $typeName)
              @if(in_array($typeValue, $doc['lineTypes']))
                <option value="{{ $typeValue }}">{{ $typeName }}</option>
              @endif
            @endforeach
          </select>
        </div>

        <div class="qt-span-2">
          <div class="flex items-center gap-1.5">
            <label for="line_item" class="{{ $label }}" data-line-item-label>Item {!! $required !!}</label>
            <span data-add-for="inventory">@include('components.add-new', ['route' => 'items.create', 'title' => 'Add new item'])</span>
            <span data-add-for="account" hidden>@include('components.add-new', ['route' => 'ledgers.create', 'title' => 'Add new ledger'])</span>
          </div>
          <select id="line_item" class="{{ $input }}">
            <option value="">Select</option>
          </select>
        </div>

        <div>
          <label for="line_hsn" class="{{ $label }}">HSN/SAC Code {!! $required !!}</label>
          <input type="text" id="line_hsn" maxlength="8" inputmode="numeric" placeholder="4 to 8 digits" class="{{ $input }}">
        </div>

        <div>
          <label for="line_unit" class="{{ $label }}">UOM {!! $required !!}</label>
          <select id="line_unit" class="{{ $input }}">
            <option value="">Select</option>
            @foreach($units as $unit)
              <option value="{{ $unit->id }}">{{ $unit->symbol }}</option>
            @endforeach
          </select>
          @if($doc['route'] == 'purchase-orders')
            {{-- Purchase Order: a Goods line in another unit than its item's (it still saves) --}}
            <p data-unit-warning hidden class="mt-1 flex items-start gap-1 text-xs text-foreground">
              <i data-lucide="triangle-alert" class="mt-0.5 size-3.5 shrink-0" style="color: #d97706"></i>
              <span></span>
            </p>
          @endif
        </div>

        <div>
          <label for="line_qty" class="{{ $label }}">Qty {!! $required !!}</label>
          <input type="number" id="line_qty" min="0" step="any" placeholder="0" class="{{ $input }} text-end">
        </div>

        <div>
          <label for="line_rate" class="{{ $label }}">Rate {!! $required !!}</label>
          <input type="number" id="line_rate" min="0" step="0.01" placeholder="0.00" class="{{ $input }} text-end">
        </div>

        <div data-discount-field hidden>
          <label for="line_disc" class="{{ $label }}">Discount (<span data-discount-sign>%</span>)</label>
          <input type="number" id="line_disc" min="0" step="any" placeholder="0" class="{{ $input }} text-end">
        </div>

        <div>
          <label for="line_tax" class="{{ $label }}">Tax (%) {!! $required !!}</label>
          <select id="line_tax" class="{{ $input }}">
            <option value="">Select</option>
            @foreach($taxRates as $rate)
              <option value="{{ $rate }}">{{ $rate }}%</option>
            @endforeach
          </select>
        </div>

        <div>
          <label for="line_amount" class="{{ $label }}">Amount {!! $required !!}</label>
          {{-- Qty x Rate - discount + tax --}}
          <input type="text" id="line_amount" readonly tabindex="-1" placeholder="0.00" class="{{ $readonly }} text-end">
        </div>
      </div>

      <div class="qt-row-2">
        <div>
          <label for="line_spec" class="{{ $label }}">Specification</label>
          <textarea id="line_spec" rows="2" maxlength="1000" placeholder="Brand, size, model ..." class="{{ $textarea }}"></textarea>
        </div>
        <div>
          <label for="line_scope" class="{{ $label }}">Scope of Work</label>
          <textarea id="line_scope" rows="2" maxlength="2000" placeholder="What is included" class="{{ $textarea }}"></textarea>
        </div>
      </div>

      <p data-line-error class="mt-2 text-sm text-destructive-text" hidden></p>

      <div class="mt-3 flex flex-wrap items-center gap-2">
        <button type="button" id="line-add" class="rounded-lg bg-primary px-4 py-2 text-sm font-medium text-primary-foreground transition-colors hover:bg-primary/90">Add Item</button>
        <button type="button" id="line-cancel" class="rounded-lg border border-input px-4 py-2 text-sm font-medium text-foreground transition-colors hover:bg-accent" hidden>Cancel Edit</button>      </div>
    </div>

    <!-- Terms & Condition: pick one of the Terms & Conditions master (or type your own), Add Terms puts it in the list -->
    <div class="col-full">
      <div class="flex items-center gap-1.5">
        <label for="term_input" class="{{ $label }}">Terms &amp; Condition</label>
        {{-- Opens Add Term in a new tab; back on this page the list picks it up by itself (see refreshTerms) --}}
        @include('components.add-new', ['route' => 'terms.create', 'title' => 'Add new term'])
      </div>
      <div class="mt-1.5 flex flex-wrap gap-2">
        <input type="text" id="term_input" list="term-options" data-url="{{ route('terms.options') }}" maxlength="1000" placeholder="Select or type" class="h-10 min-w-0 flex-1 rounded-lg border border-input bg-background px-3 text-sm outline-none focus:border-ring focus:ring-1 focus:ring-ring/20 qt-term-input">
        <datalist id="term-options">
          @foreach($terms as $term)
            <option value="{{ $term }}"></option>
          @endforeach
        </datalist>
        <button type="button" id="term-add" class="qt-button-terms">Add Terms</button>
      </div>
      <p id="term-master-empty" class="mt-1 text-xs text-muted-foreground" @unless($terms->isEmpty()) hidden @endunless>No terms in the master yet: add them in <a href="{{ route('terms.index') }}" target="_blank" class="text-primary-text underline">Terms &amp; Conditions</a>, or type one here.</p>
      <p class="mt-1 text-xs text-muted-foreground">A term typed here is saved in the Terms &amp; Conditions master too, so it can be picked next time.</p>
    </div>

    <!-- The lines -->
    <div class="col-full pv-table-wrap qt-table-wrap">
      <table class="pv-table qt-table">
        <thead>
          <tr>
            <th class="pv-col-act">#</th>
            <th class="qt-col-sr">S.No.</th>
            <th>Type</th>
            <th>Item / Service</th>
            <th>HSN/SAC Code</th>
            <th>UOM</th>
            <th class="pv-col-amount">Qty</th>
            <th class="pv-col-amount">Rate</th>
            <th class="pv-col-amount">Discount</th>
            <th class="pv-col-amount">Taxable</th>
            <th class="pv-col-amount">Tax (%)</th>
            <th class="pv-col-amount">Tax</th>
            <th class="pv-col-amount">Amount</th>
            <th>Specification</th>
            <th>Scope of Work</th>
          </tr>
        </thead>
        <tbody id="line-rows"></tbody>
      </table>
    </div>

    <!-- Totals | Amount in words and Terms -->
    <div class="col-full qt-bottom">
      <div>
        <p class="text-sm font-semibold text-foreground">Amount In Word : <span id="amount-words" class="font-normal">Zero Rupees Only</span></p>

        <h3 class="mt-3 text-base font-semibold text-foreground">Terms &amp; Conditions :-</h3>
        <ol id="term-list" class="qt-terms"></ol>
        <p id="term-empty" class="mt-1 text-sm text-muted-foreground">No terms added.</p>
      </div>

      <div class="qt-totals">
        <div class="qt-total-row"><span>Taxable Amount</span><span data-total="taxable">₹0.00</span></div>
        <div class="qt-total-row" data-tax-row="intra"><span>CGST</span><span data-total="cgst">₹0.00</span></div>
        <div class="qt-total-row" data-tax-row="intra"><span>SGST</span><span data-total="sgst">₹0.00</span></div>
        <div class="qt-total-row" data-tax-row="inter" hidden><span>IGST</span><span data-total="igst">₹0.00</span></div>
        <div class="qt-total-row"><span>Round Off</span><span data-total="round">₹0.00</span></div>
        <div class="qt-total-row qt-grand"><span>Total Amount</span><span data-total="total">₹0.00</span></div>
      </div>
    </div>

    {{-- lines[n][...] and terms[] go here on Submit --}}
    <div id="sent-fields" hidden></div>

    <p id="form-error" class="col-full text-sm text-destructive-text" hidden></p>

    <div class="form-card-foot col-full">
      <button type="submit" id="quotation-submit" class="rounded-lg bg-primary px-4 py-2 text-sm font-medium text-primary-foreground transition-colors hover:bg-primary/90">{{ $record ? 'Update' : 'Submit' }}</button>
      <a href="{{ route($doc['route'] . '.index') }}" class="rounded-lg border border-input px-4 py-2 text-sm font-medium text-foreground transition-colors hover:bg-accent">List</a>
      <a href="{{ route('dashboardUser') }}" class="rounded-lg border border-input px-4 py-2 text-sm font-medium text-foreground transition-colors hover:bg-accent">Exit</a>
    </div>
  </form>

@endsection

@push('scripts')
<script>
  {{-- First: its submit check (photos still being made smaller) must run before the one below that locks Submit --}}
  @include('voucher.document-picker-script')

  (function() {
    var byId = function(id) { return document.getElementById(id); };
    var form = byId("quotation-form");
    // Quotation / Sales Order labels for the messages
    var labels = @json($scriptLabels);
    var partyDetails = @json($partyDetails);
    var items = @json($items);
    var accounts = @json($accounts);
    // Sales Order made from a Quotation: the quotation's lines can only have their Qty changed (Edit),
    // the rest stays as quoted. Lines added here are like any other line
    var qtyOnlyEdit = @json($doc['route'] == 'sales-orders' && $fromQuotation);
    var units = @json($units);
    var companyState = @json($companyStateId ? (string) $companyStateId : '');
    var startLines = @json($startLines);
    var startTerms = @json(array_values($startTerms));

    function money(value) {
      return (value || 0).toLocaleString("en-IN", { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }

    function round(value) {
      return Math.round(value * 100) / 100;
    }

    function num(el) {
      return parseFloat(el.value) || 0;
    }

    function findById(list, id) {
      return list.filter(function(entry) { return String(entry.id) === String(id); })[0];
    }

    // ===== Second date (Completion / Delivery): not before the first =====
    function limitCompletion() {
      byId("completion_date").min = byId("quotation_date").value;
    }
    byId("quotation_date").addEventListener("change", limitCompletion);
    limitCompletion();

    // ===== Client Company: its billing / shipping addresses, and the Location (place of supply) =====
    var client = byId("client");
    var addressBox = byId("client-addresses");
    var billing = byId("billing_address");
    var shipping = byId("shipping_address");
    var tax = "intra";

    // Edit page, same client as saved: the saved shipping address (when it isn't in the ledger any more)
    function savedShipping() {
      return client.value && client.value === addressBox.dataset.savedClient ? addressBox.dataset.savedShipping : "";
    }

    // value: the shipping option to pick (form back with an error), else the saved one by its text
    function fillAddresses(value) {
      var current = partyDetails[client.value];
      var saved = savedShipping();
      billing.innerHTML = "";
      shipping.innerHTML = "";

      if (!current) {
        billing.add(new Option("Select", ""));
        shipping.add(new Option("Select", ""));
      } else {
        billing.add(current.billing ? new Option(current.billing.text, current.billing.id) : new Option("No billing address in this " + labels.partyShort + "'s ledger", ""));

        if (saved && addressBox.dataset.allowSaved === "1" && !current.shipping.some(function(address) { return address.text === saved; }) && !(current.billing && current.billing.text === saved && !current.shipping.length)) {
          shipping.add(new Option("Saved on this " + labels.doc + ": " + saved, "saved"));
        }
        current.shipping.forEach(function(address) {
          shipping.add(new Option(address.text, address.id));
        });
        if (!current.shipping.length && current.billing) {
          shipping.add(new Option("Same as billing address", "billing"));
        }
        if (!shipping.options.length) {
          shipping.add(new Option("No address in this " + labels.partyShort + "'s ledger", ""));
        }

        var match = current.shipping.filter(function(address) { return address.text === saved; })[0];
        if (value && Array.prototype.some.call(shipping.options, function(option) { return option.value === value; })) {
          shipping.value = value;
        } else if (match) {
          shipping.value = String(match.id);
        }
      }

      showLocation();
    }

    // The shipping address's state (else the billing address's); "saved": the saved Location
    function shippingState() {
      var current = partyDetails[client.value];
      if (!current) return "";
      if (shipping.value === "saved") return addressBox.dataset.startPlace || "";
      var picked = findById(current.shipping, shipping.value);
      var address = picked || current.shipping[0] || current.billing;
      return address && address.state_id ? String(address.state_id) : "";
    }

    // Place of Supply follows the shipping address until it is picked by hand
    var placeSelect = byId("location");
    var gstType = byId("gst_type");
    var placePicked = false;

    function showLocation() {
      if (!placePicked) placeSelect.value = shippingState();

      var place = placeSelect.value;
      if (!place || !companyState) {
        tax = "intra";
        gstType.value = "";
      } else if (place === companyState) {
        tax = "intra";
        gstType.value = "CGST + SGST (Intra-state)";
      } else {
        tax = "inter";
        gstType.value = "IGST (Inter-state)";
      }

      renderTotals();
    }

    client.addEventListener("change", function() {
      placePicked = false;
      fillAddresses("");
    });
    shipping.addEventListener("change", function() {
      placePicked = false;
      showLocation();
    });
    placeSelect.addEventListener("change", function() {
      placePicked = true;
      showLocation();
    });

    // ===== Quotation Line Item =====
    var lineType = byId("line_type");
    var lineItem = byId("line_item");
    var hsn = byId("line_hsn");
    var unit = byId("line_unit");
    var qty = byId("line_qty");
    var rate = byId("line_rate");
    var disc = byId("line_disc");
    var lineTax = byId("line_tax");
    var amount = byId("line_amount");
    var spec = byId("line_spec");
    var scope = byId("line_scope");
    var discountType = byId("discount_type");
    var lineError = document.querySelector("[data-line-error]");
    var addButton = byId("line-add");
    var cancelButton = byId("line-cancel");
    var lines = [];
    var editing = -1;

    // Item dropdown: items (Inventory) or Sales Accounts ledgers (Account)
    function fillItems(value) {
      var list = lineType.value === "inventory" ? items : accounts;
      lineItem.innerHTML = "";
      lineItem.add(new Option(list.length ? "Select" : (lineType.value === "inventory" ? "No items yet" : "No " + labels.services + " ledgers yet"), ""));
      list.forEach(function(entry) {
        lineItem.add(new Option(entry.name, entry.id));
      });
      lineItem.value = value ? String(value) : "";

      document.querySelector("[data-line-item-label]").firstChild.textContent = (lineType.value === "inventory" ? "Item " : "Service ");
      document.querySelectorAll("[data-add-for]").forEach(function(el) {
        el.hidden = el.dataset.addFor !== lineType.value;
      });
    }

    // Inventory item picked: its HSN, UOM, GST % and Rate (the item's Sales Rate, or Purchase Rate on a
    // Purchase / Work Order; it can be changed after)
    function fillFromItem() {
      if (lineType.value !== "inventory") return;
      var item = findById(items, lineItem.value);
      if (!item) return;
      if (item.hsn) hsn.value = item.hsn;
      if (item.unit_id) unit.value = String(item.unit_id);
      if (item.gst !== null && lineTax.querySelector('option[value="' + item.gst + '"]')) lineTax.value = String(item.gst);
      if (item.rate !== null && item.rate > 0) rate.value = item.rate.toFixed(2);
      calculate();
    }

    function showDiscount() {
      var on = !!discountType.value;
      document.querySelector("[data-discount-field]").hidden = !on;
      document.querySelector("[data-discount-sign]").textContent = discountType.value || "%";
      if (!on) disc.value = "";
      calculate();
      renderLines();
    }

    // One line's numbers: taxable = qty x rate - discount, tax on that (the server works it out the same way)
    function figures(line) {
      var gross = line.qty * line.rate;
      var discount = line.discType === "%" ? gross * line.disc / 100 : line.disc;
      discount = Math.min(Math.max(discount, 0), gross);
      var taxable = round(gross - discount);
      var taxAmount = round(taxable * line.tax / 100);
      return { discount: round(discount), taxable: taxable, tax: taxAmount, amount: round(taxable + taxAmount) };
    }

    function current() {
      return {
        type: lineType.value,
        itemId: lineItem.value,
        itemName: lineItem.value ? lineItem.options[lineItem.selectedIndex].text : "",
        hsn: hsn.value.trim(),
        unitId: unit.value,
        unitName: unit.value ? unit.options[unit.selectedIndex].text : "",
        qty: num(qty),
        rate: num(rate),
        disc: discountType.value ? num(disc) : 0,
        discType: discountType.value,
        tax: lineTax.value === "" ? null : parseFloat(lineTax.value),
        spec: spec.value.trim(),
        scope: scope.value.trim(),
      };
    }

    function calculate() {
      var line = current();
      amount.value = line.qty && line.rate ? money(figures({ qty: line.qty, rate: line.rate, disc: line.disc, discType: line.discType, tax: line.tax || 0 }).amount) : "";
    }

    function showLineError(text) {
      lineError.textContent = text || "";
      lineError.hidden = !text;
    }

    function clearLine() {
      lineItem.value = "";
      [hsn, qty, rate, disc, spec, scope].forEach(function(el) { el.value = ""; });
      unit.value = "";
      lineTax.value = "";
      amount.value = "";
      editing = -1;
      addButton.textContent = "Add Item";
      cancelButton.hidden = true;
    }

    function addLine() {
      var line = current();
      var problem = "";

      if (!line.itemId) problem = "Pick the " + (line.type === "inventory" ? "item." : "service.");
      else if (!/^\d{4,8}$/.test(line.hsn)) problem = "HSN/SAC Code must be 4 to 8 digits.";
      else if (!line.unitId) problem = "Pick the UOM.";
      else if (line.qty <= 0) problem = "Enter the Qty.";
      else if (line.rate <= 0) problem = "Enter the Rate.";
      else if (line.tax === null) problem = "Pick the Tax (%).";

      if (problem) {
        showLineError(problem);
        return;
      }

      showLineError("");
      if (editing === -1) {
        lines.push(line);
      } else {
        lines[editing] = line;
      }

      clearLine();
      renderLines();
      lineItem.focus();
    }

    function editLine(index) {
      var line = lines[index];
      editing = index;
      lineType.value = line.type;
      fillItems(line.itemId);
      hsn.value = line.hsn;
      unit.value = line.unitId;
      qty.value = line.qty;
      rate.value = line.rate;
      disc.value = line.disc || "";
      lineTax.value = String(line.tax);
      spec.value = line.spec;
      scope.value = line.scope;
      calculate();
      if (typeof checkUnit === "function") checkUnit();

      addButton.textContent = "Update Item";
      cancelButton.hidden = false;
      showLineError("");
      renderLines();
      byId("line-item").scrollIntoView({ behavior: "smooth", block: "start" });
    }

    function removeLine(index) {
      lines.splice(index, 1);
      if (editing === index) clearLine();
      else if (editing > index) editing--;
      renderLines();
    }

    function cell(text, className) {
      var td = document.createElement("td");
      if (className) td.className = className;
      td.textContent = text;
      return td;
    }

    function actionButton(label, className, path, onClick) {
      var button = document.createElement("button");
      button.type = "button";
      button.className = "pv-icon " + className;
      button.title = label;
      button.setAttribute("aria-label", label);
      button.innerHTML = '<svg xmlns="http://www.w3.org/2000/svg" class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">' + path + "</svg>";
      button.addEventListener("click", onClick);
      return button;
    }

    function renderLines() {
      var body = byId("line-rows");
      body.innerHTML = "";

      if (!lines.length) {
        var empty = document.createElement("tr");
        var td = cell("No items yet. Fill the " + labels.doc + " Line Item above and press Add Item.", "pv-empty");
        td.colSpan = 15;
        empty.appendChild(td);
        body.appendChild(empty);
      }

      lines.forEach(function(line, index) {
        // The Discount Type of the quotation applies to every line
        line.discType = discountType.value;
        if (!discountType.value) line.disc = 0;
        var f = figures(line);
        var tr = document.createElement("tr");
        if (index === editing) tr.className = "pv-editing";

        var actions = document.createElement("td");
        actions.className = "pv-col-act";
        // A quotation's line (Sales Order made from it) has no Edit or Delete: only its Qty changes, right in the table
        if (!line.fixed) {
          actions.append(
            actionButton("Edit item " + (index + 1), "pv-icon-edit",
              '<path d="M12 3H5a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"/><path d="M18.375 2.625a1 1 0 0 1 3 3l-9.013 9.014a2 2 0 0 1-.853.505l-2.873.84a.5.5 0 0 1-.62-.62l.84-2.873a2 2 0 0 1 .506-.852z"/>',
              function() { editLine(index); }),
            actionButton("Delete item " + (index + 1), "pv-icon-delete",
              '<path d="M3 6h18"/><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6"/><path d="M8 6V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/>',
              function() { removeLine(index); })
          );
        }
        tr.appendChild(actions);

        tr.appendChild(cell(index + 1, "qt-col-sr"));
        tr.appendChild(cell(line.type === "inventory" ? "Goods" : "Services"));
        tr.appendChild(cell(line.itemName));
        tr.appendChild(cell(line.hsn));
        tr.appendChild(cell(line.unitName));

        var qtyCell = cell(line.fixed ? "" : String(line.qty), "pv-col-amount");
        tr.appendChild(qtyCell);
        tr.appendChild(cell(money(line.rate), "pv-col-amount"));
        var discCell = tr.appendChild(cell(f.discount ? money(f.discount) : "-", "pv-col-amount"));
        var taxableCell = tr.appendChild(cell(money(f.taxable), "pv-col-amount"));
        tr.appendChild(cell(line.tax + "%", "pv-col-amount"));
        var taxCell = tr.appendChild(cell(money(f.tax), "pv-col-amount"));
        var amountCell = tr.appendChild(cell(money(f.amount), "pv-col-amount font-semibold"));

        if (line.fixed) {
          var qtyInput = document.createElement("input");
          qtyInput.type = "number";
          qtyInput.min = "0";
          qtyInput.step = "any";
          qtyInput.value = line.qty;
          qtyInput.setAttribute("aria-label", "Qty of item " + (index + 1));
          qtyInput.className = "h-9 w-24 rounded-lg border border-input bg-background px-2 text-end text-sm outline-none focus:border-ring focus:ring-1 focus:ring-ring/20";
          // Typing a Qty: this row's amounts and the totals change at once (no re-draw, so the box keeps focus)
          qtyInput.addEventListener("input", function() {
            line.qty = parseFloat(qtyInput.value) || 0;
            var n = figures(line);
            discCell.textContent = n.discount ? money(n.discount) : "-";
            taxableCell.textContent = money(n.taxable);
            taxCell.textContent = money(n.tax);
            amountCell.textContent = money(n.amount);
            renderTotals();
          });
          qtyCell.appendChild(qtyInput);
        }
        tr.appendChild(cell(line.spec || "-", "qt-col-text"));
        tr.appendChild(cell(line.scope || "-", "qt-col-text"));
        body.appendChild(tr);
      });

      renderTotals();
    }

    // ===== Totals: CGST + SGST or IGST from the Location, round off, amount in words =====
    function renderTotals() {
      var taxable = 0, taxTotal = 0;
      lines.forEach(function(line) {
        var f = figures(line);
        taxable += f.taxable;
        taxTotal += f.tax;
      });

      var exact = round(taxable + taxTotal);
      var total = Math.round(exact);

      document.querySelectorAll("[data-tax-row]").forEach(function(row) {
        row.hidden = row.dataset.taxRow !== tax;
      });

      var set = function(name, value) {
        // -0.12 -> "-₹0.12"
        document.querySelector('[data-total="' + name + '"]').textContent = (value < -0.004 ? "-₹" : "₹") + money(Math.abs(value));
      };
      set("taxable", taxable);
      set("cgst", taxTotal / 2);
      set("sgst", taxTotal / 2);
      set("igst", taxTotal);
      set("round", total - exact);
      set("total", total);

      byId("amount-words").textContent = words(total);
    }

    // 5664 -> "Five Thousand Six Hundred and Sixty Four Rupees Only" (Indian system: lakh, crore)
    function words(value) {
      var ones = ["", "One", "Two", "Three", "Four", "Five", "Six", "Seven", "Eight", "Nine", "Ten", "Eleven", "Twelve",
        "Thirteen", "Fourteen", "Fifteen", "Sixteen", "Seventeen", "Eighteen", "Nineteen"];
      var tens = ["", "", "Twenty", "Thirty", "Forty", "Fifty", "Sixty", "Seventy", "Eighty", "Ninety"];

      function belowHundred(n) {
        return n < 20 ? ones[n] : tens[Math.floor(n / 10)] + (n % 10 ? " " + ones[n % 10] : "");
      }

      function belowThousand(n, last) {
        var text = [];
        if (n >= 100) text.push(ones[Math.floor(n / 100)] + " Hundred");
        if (n % 100) text.push((n >= 100 || last ? "and " : "") + belowHundred(n % 100));
        return text.join(" ");
      }

      var n = Math.floor(Math.abs(value));
      if (!n) return "Zero Rupees Only";

      var parts = [];
      var crore = Math.floor(n / 10000000); n %= 10000000;
      var lakh = Math.floor(n / 100000); n %= 100000;
      var thousand = Math.floor(n / 1000); n %= 1000;
      var hasBigger = crore || lakh || thousand;

      if (crore) parts.push(belowThousand(crore, false) + " Crore");
      if (lakh) parts.push(belowHundred(lakh) + " Lakh");
      if (thousand) parts.push(belowHundred(thousand) + " Thousand");
      if (n) parts.push(belowThousand(n, hasBigger && n < 100));

      return parts.join(" ").replace(/\s+/g, " ").trim() + " Rupees Only";
    }

    // ===== Terms & Condition =====
    var terms = [];

    function renderTerms() {
      var list = byId("term-list");
      list.innerHTML = "";
      terms.forEach(function(term, index) {
        var li = document.createElement("li");
        var text = document.createElement("span");
        text.textContent = term;
        var remove = document.createElement("button");
        remove.type = "button";
        remove.className = "qt-term-remove";
        remove.title = "Remove term";
        remove.setAttribute("aria-label", "Remove term " + (index + 1));
        remove.innerHTML = '<svg xmlns="http://www.w3.org/2000/svg" class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><path d="M18 6 6 18"/><path d="m6 6 12 12"/></svg>';
        remove.addEventListener("click", function() {
          terms.splice(index, 1);
          renderTerms();
        });
        li.append(text, remove);
        list.appendChild(li);
      });
      byId("term-empty").hidden = terms.length > 0;
    }

    function addTerm() {
      var input = byId("term_input");
      var term = input.value.trim();
      if (!term) return;
      if (terms.indexOf(term) === -1) terms.push(term);
      input.value = "";
      renderTerms();
      input.focus();
    }

    // The Terms & Conditions master again from the server: a term added in another tab
    // (the + next to the label, or another quotation) shows in the list without reloading this page
    function refreshTerms() {
      var input = byId("term_input");
      fetch(input.dataset.url, { headers: { "Accept": "application/json" }, credentials: "same-origin" })
        .then(function(response) { return response.ok ? response.json() : null; })
        .then(function(list) {
          if (!Array.isArray(list)) return;
          var datalist = byId("term-options");
          datalist.innerHTML = "";
          list.forEach(function(text) {
            var option = document.createElement("option");
            option.value = text;
            datalist.appendChild(option);
          });
          byId("term-master-empty").hidden = list.length > 0;
        })
        .catch(function() {});
    }

    // ===== Events =====
    // Coming back to this tab (e.g. after adding a term in the new one), or clicking into the box: fresh list
    window.addEventListener("focus", refreshTerms);
    byId("term_input").addEventListener("focus", refreshTerms);

    // Purchase Order only: warn (not stop) when a Goods line's UOM is not its item's unit,
    // as Material Inward counts the item in its own unit
    var unitWarning = document.querySelector("[data-unit-warning]");

    function checkUnit() {
      if (!unitWarning) return;

      var item = lineType.value === "inventory" ? findById(items, lineItem.value) : null;
      var wrong = item && item.unit_id && unit.value && String(item.unit_id) !== unit.value;

      if (wrong) {
        var itemUnit = findById(units, item.unit_id);
        unitWarning.querySelector("span").textContent = "The unit of " + item.name + " is "
          + (itemUnit ? itemUnit.symbol : "different") + ". Material Inward will count it in that unit.";
      }

      unitWarning.hidden = !wrong;
    }

    lineType.addEventListener("change", function() {
      fillItems("");
      hsn.value = "";
      unit.value = "";
      lineTax.value = "";
      calculate();
      checkUnit();
    });
    lineItem.addEventListener("change", fillFromItem);
    lineItem.addEventListener("change", checkUnit);
    unit.addEventListener("change", checkUnit);
    addButton.addEventListener("click", checkUnit);
    cancelButton.addEventListener("click", checkUnit);
    [qty, rate, disc].forEach(function(el) { el.addEventListener("input", calculate); });
    lineTax.addEventListener("change", calculate);
    discountType.addEventListener("change", showDiscount);
    addButton.addEventListener("click", addLine);
    cancelButton.addEventListener("click", function() {
      clearLine();
      showLineError("");
      renderLines();
    });
    byId("term-add").addEventListener("click", addTerm);
    byId("term_input").addEventListener("keydown", function(e) {
      if (e.key === "Enter") {
        e.preventDefault();
        e.stopPropagation();
        addTerm();
      }
    });

    // The lines and terms as fields the server reads: lines[0][type], ..., terms[]
    function writeSentFields() {
      var box = byId("sent-fields");
      box.innerHTML = "";

      function add(name, value) {
        var input = document.createElement("input");
        input.type = "hidden";
        input.name = name;
        input.value = value === null || value === undefined ? "" : value;
        box.appendChild(input);
      }

      lines.forEach(function(line, index) {
        var key = "lines[" + index + "]";
        add(key + "[type]", line.type);
        add(key + "[item_id]", line.type === "inventory" ? line.itemId : "");
        add(key + "[ledger_id]", line.type === "account" ? line.itemId : "");
        add(key + "[hsn]", line.hsn);
        add(key + "[unit_id]", line.unitId);
        add(key + "[qty]", line.qty);
        add(key + "[rate]", line.rate);
        add(key + "[disc]", line.disc);
        add(key + "[tax]", line.tax);
        add(key + "[specification]", line.spec);
        add(key + "[scope]", line.scope);
      });

      terms.forEach(function(term) {
        add("terms[]", term);
      });
    }

    // Submit: check the required parts here first, then send
    form.addEventListener("submit", function(e) {
      var error = byId("form-error");
      var problem = "";

      if (!byId("quotation_date").value) problem = "Pick the " + labels.date + ".";
      else if (!byId("completion_date").value) problem = "Pick the " + labels.second + ".";
      else if (byId("completion_date").value < byId("quotation_date").value) problem = "The " + labels.second + " can't be before the " + labels.date + ".";
      else if (!client.value) problem = "Pick the " + labels.party + ".";
      else if (!billing.value) problem = "The " + labels.partyShort + " needs a billing address (add it in the " + labels.partyShort + "'s ledger).";
      else if (!placeSelect.value) problem = "Pick the Place of Supply.";
      else if (!lines.length) problem = "Add at least one " + labels.doc + " Line Item.";
      else if (editing !== -1) problem = "Finish the item being changed (Update Item or Cancel Edit) first.";
      else if (lines.some(function(line) { return !(line.qty > 0); })) problem = "Every item needs a Qty more than 0.";

      error.textContent = problem;
      error.hidden = !problem;

      if (problem) {
        e.preventDefault();
        error.scrollIntoView({ behavior: "smooth", block: "center" });
        return;
      }

      writeSentFields();
      // A double click must not save the quotation twice
      byId("quotation-submit").disabled = true;
    });

    // ===== New Purchase Order: only the picked supplier's RFQs; picking one opens the page
    // again filled from it =====
    var rateQuote = byId("rate_quote");
    if (rateQuote) {
      var pickedQuote = rateQuote.value;
      var quoteHint = document.querySelector("[data-rate-quote-hint]");
      var quoteHintText = quoteHint.textContent;

      var showQuotes = function() {
        var count = 0;
        Array.prototype.forEach.call(rateQuote.options, function(option) {
          if (!option.value) return;
          var mine = client.value !== "" && option.dataset.ledger === client.value;
          option.hidden = !mine;
          option.disabled = !mine;
          if (mine) count++;
        });
        if (rateQuote.selectedOptions[0] && rateQuote.selectedOptions[0].disabled) {
          rateQuote.value = "";
          document.querySelector('[name="rate_request_vendor_id"]').value = "";
        }
        quoteHint.textContent = !client.value ? quoteHintText
          : count ? count + " RFQ(s) of this supplier without a Purchase Order. Picking one fills the items at their Final Rates."
          : "This supplier has no RFQ without a Purchase Order.";
      };

      client.addEventListener("change", showQuotes);
      showQuotes();

      rateQuote.addEventListener("change", function() {
        // Without a quotation: the lines stay, the PO is just not tied to the quote
        if (!rateQuote.value) {
          pickedQuote = "";
          document.querySelector('[name="rate_request_vendor_id"]').value = "";
          return;
        }
        // What is filled in now is replaced, so ask first when there are lines
        if (lines.length && !confirm("The lines and details filled in now will be replaced. Continue?")) {
          rateQuote.value = pickedQuote;
          return;
        }
        var url = rateQuote.dataset.url;
        window.location.href = url + "?rate_quote=" + encodeURIComponent(rateQuote.value);
      });
    }

    // ===== New Sales Order: Quotation No picked -> open the page again filled from it =====
    var fromQuotation = byId("from_quotation");
    if (fromQuotation) {
      var pickedQuotation = fromQuotation.value;
      fromQuotation.addEventListener("change", function() {
        // What is filled in now is replaced, so ask first when there are lines
        if (lines.length && !confirm("The lines and details filled in now will be replaced. Continue?")) {
          fromQuotation.value = pickedQuotation;
          return;
        }
        var url = fromQuotation.dataset.url;
        window.location.href = fromQuotation.value ? url + "?quotation=" + encodeURIComponent(fromQuotation.value) : url;
      });
    }

    // ===== Start: the saved quotation, or the form sent back with an error =====
    startLines.forEach(function(line) {
      var isItem = line.type === "inventory";
      var id = isItem ? line.item_id : line.ledger_id;
      var entry = findById(isItem ? items : accounts, id);
      var unitEntry = findById(units, line.unit_id);
      lines.push({
        type: line.type,
        itemId: id ? String(id) : "",
        itemName: entry ? entry.name : (line.name || ""),
        hsn: line.hsn || "",
        unitId: line.unit_id ? String(line.unit_id) : "",
        unitName: unitEntry ? unitEntry.symbol : (line.unit_name || ""),
        qty: parseFloat(line.qty) || 0,
        rate: parseFloat(line.rate) || 0,
        disc: parseFloat(line.disc) || 0,
        discType: discountType.value,
        tax: parseFloat(line.tax) || 0,
        spec: line.specification || "",
        scope: line.scope || "",
        // A line of the quotation (Sales Order made from one): only its Qty can be changed
        fixed: qtyOnlyEdit,
      });
    });
    terms = startTerms.slice();

    fillItems("");
    showDiscount();

    if (client.value) {
      fillAddresses(addressBox.dataset.startShipping);
      // A saved Place of Supply that isn't the shipping address's state: keep it
      var startPlace = addressBox.dataset.startPlace;
      if (startPlace && startPlace !== shippingState()) {
        placePicked = true;
        placeSelect.value = startPlace;
        showLocation();
      }
    }

    renderLines();
    renderTerms();
  })();
</script>
@endpush
