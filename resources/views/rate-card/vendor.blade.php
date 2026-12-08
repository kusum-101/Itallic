<!doctype html>
<html lang="en">
{{-- The vendor's page of an RFQ request (VendorRateController), opened from its link, no login.
     Only the items, qty and unit are shown (not the client or our prices). A blank rate = don't have it. --}}
@php
  $company = $rateRequest->company;
  $open = $rateRequest->isOpen();
  $qty = fn ($value) => rtrim(rtrim(number_format($value, 3, '.', ''), '0'), '.');
@endphp
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <meta name="robots" content="noindex, nofollow" />
  <title>Fill your rates · {{ $company->company_name ?? config('app.name') }}</title>
  <link rel="icon" href="{{ asset('favicon.ico') }}" />
  <style>
    :root { --ink: #1f2430; --muted: #646b7a; --line: #dfe2e8; --tint: #f4f5f8; --accent: #5b4bd6; --ok: #1d9a55; --bad: #c23b3b; }
    * { box-sizing: border-box; }
    body { margin: 0; background: var(--tint); color: var(--ink); font: 14px/1.5 system-ui, -apple-system, "Segoe UI", Roboto, Arial, sans-serif; }
    .page { max-width: 960px; margin: 24px auto; padding: 24px; background: #fff; border: 1px solid var(--line); border-radius: 12px; }
    h1 { margin: 0; font-size: 20px; }
    .muted { color: var(--muted); }
    .small { font-size: 12px; }
    .head { display: flex; flex-wrap: wrap; justify-content: space-between; gap: 12px; padding-bottom: 16px; border-bottom: 1px solid var(--line); }
    .badge { display: inline-block; padding: 4px 12px; border-radius: 999px; font-size: 12px; font-weight: 600; }
    .badge.open { background: #e3f5ea; color: var(--ok); }
    .badge.closed { background: #fbe7e7; color: var(--bad); }
    .flash { margin: 16px 0 0; padding: 10px 14px; border-radius: 8px; border: 1px solid var(--line); }
    .flash.ok { background: #e3f5ea; color: var(--ok); }
    .flash.bad { background: #fbe7e7; color: var(--bad); }
    .note { margin: 16px 0 0; padding: 10px 14px; background: var(--tint); border-radius: 8px; white-space: pre-line; }
    .wrap { overflow-x: auto; margin-top: 16px; }
    table { width: 100%; border-collapse: collapse; }
    th, td { padding: 10px 8px; border-bottom: 1px solid var(--line); text-align: left; vertical-align: top; }
    th { background: var(--tint); font-size: 12px; text-transform: uppercase; color: var(--muted); }
    .num { text-align: right; white-space: nowrap; }
    input[type=number], input[type=text] { width: 100%; height: 38px; padding: 0 10px; border: 1px solid var(--line); border-radius: 8px; font: inherit; color: inherit; background: #fff; }
    input:focus { outline: 2px solid color-mix(in srgb, var(--accent) 35%, transparent); border-color: var(--accent); }
    input:disabled { background: var(--tint); color: var(--muted); }
    input.rate { min-width: 120px; text-align: right; }
    input.remark { min-width: 180px; }
    .error { margin: 4px 0 0; color: var(--bad); font-size: 12px; }
    .foot { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 12px; margin-top: 20px; }
    .total { font-size: 16px; font-weight: 700; }
    button { height: 42px; padding: 0 22px; border: 0; border-radius: 8px; background: var(--accent); color: #fff; font: inherit; font-weight: 600; cursor: pointer; }
    @media (max-width: 640px) { .page { margin: 0; border-radius: 0; padding: 16px; } }
  </style>
</head>
<body>
  <div class="page">
    <div class="head">
      <div>
        <p class="muted small" style="margin:0">Request for rates from</p>
        <h1>{{ $company->company_name ?? config('app.name') }}</h1>
        <p class="muted" style="margin:4px 0 0">For: <b style="color:var(--ink)">{{ $vendor->name }}</b></p>
      </div>
      <div style="text-align:right">
        <span class="badge {{ $open ? 'open' : 'closed' }}">{{ $open ? 'Open · ' . $rateRequest->timeLeft() : 'Closed' }}</span>
        <p class="muted small" style="margin:6px 0 0">Last date: <b style="color:var(--ink)">{{ $rateRequest->deadline_at->format('d-m-Y h:i A') }}</b></p>
        @if($vendor->submitted_at)
          <p class="muted small" style="margin:2px 0 0">Your last save: {{ $vendor->submitted_at->format('d-m-Y h:i A') }}</p>
        @endif
      </div>
    </div>

    @if(session('success'))
      <p class="flash ok">{{ session('success') }}</p>
    @endif
    @if(session('error'))
      <p class="flash bad">{{ session('error') }}</p>
    @endif
    @if($errors->any())
      <p class="flash bad">Please check the rates marked below.</p>
    @endif

    <p style="margin:16px 0 0">
      @if($open)
        Fill your rate <b>per unit, before GST</b>, for the items you can supply. <b>Enter 0 or leave an item blank</b> if you don't have it.
        You can come back to this link and change your rates until the last date.
      @else
        The last date has passed. Your rates are shown below and can no longer be changed.
      @endif
    </p>

    @if($rateRequest->note)
      <p class="note"><b>Note:</b> {{ $rateRequest->note }}</p>
    @endif

    <form action="{{ route('vendor-rates.store', $vendor->token) }}" method="POST">
      @csrf
      <div class="wrap">
        <table>
          <thead>
            <tr>
              <th>S.No.</th>
              <th>Item</th>
              <th class="num">Qty</th>
              <th>Unit</th>
              <th class="num">Your Rate (₹ / unit)</th>
              <th class="num">Amount</th>
              <th>Remark</th>
            </tr>
          </thead>
          <tbody>
            @foreach($rateRequest->lines as $line)
            @php $saved = $rates->get($line->id); @endphp
            <tr data-line data-qty="{{ (float) $line->qty }}">
              <td class="muted">{{ $loop->iteration }}</td>
              <td><b>{{ $line->name }}</b></td>
              <td class="num">{{ $qty($line->qty) }}</td>
              <td>{{ $line->unit_name }}</td>
              <td class="num">
                <input type="number" class="rate" name="rates[{{ $line->id }}][rate]" value="{{ old("rates.{$line->id}.rate", $saved ? (float) $saved->rate : '') }}" min="0" step="0.01" placeholder="Don't have" aria-label="Rate of {{ $line->name }}" data-rate @disabled(!$open)>
                @error("rates.{$line->id}.rate")
                  <p class="error">{{ $message }}</p>
                @enderror
              </td>
              <td class="num" data-amount>-</td>
              <td>
                <input type="text" class="remark" name="rates[{{ $line->id }}][remark]" value="{{ old("rates.{$line->id}.remark", $saved->remark ?? '') }}" maxlength="255" placeholder="e.g. Brand, delivery days" aria-label="Remark for {{ $line->name }}" @disabled(!$open)>
                @error("rates.{$line->id}.remark")
                  <p class="error">{{ $message }}</p>
                @enderror
              </td>
            </tr>
            @endforeach
          </tbody>
        </table>
      </div>

      <div class="foot">
        <p class="total" style="margin:0">Your total: <span data-total>₹0.00</span> <span class="muted small" style="font-weight:400">(<span data-count>0</span> of {{ $rateRequest->lines->count() }} items)</span></p>
        @if($open)
          <button type="submit">{{ $vendor->submitted_at ? 'Update Rates' : 'Submit Rates' }}</button>
        @endif
      </div>
    </form>
  </div>

  <script>
    // Amount per line (rate x qty) and the total, as the rates are typed
    (function() {
      var rows = document.querySelectorAll("[data-line]");
      var money = function(value) { return "₹" + value.toLocaleString("en-IN", { minimumFractionDigits: 2, maximumFractionDigits: 2 }); };

      function update() {
        var total = 0, count = 0;
        rows.forEach(function(row) {
          var rate = parseFloat(row.querySelector("[data-rate]").value);
          var cell = row.querySelector("[data-amount]");
          if (rate > 0) {
            var amount = Math.round(rate * parseFloat(row.dataset.qty) * 100) / 100;
            cell.textContent = money(amount);
            total += amount;
            count++;
          } else {
            // 0 = doesn't have the item
            cell.textContent = rate === 0 ? "Don't have" : "-";
          }
        });
        document.querySelector("[data-total]").textContent = money(total);
        document.querySelector("[data-count]").textContent = count;
      }

      document.addEventListener("input", update);
      update();
    })();
  </script>
</body>
</html>
