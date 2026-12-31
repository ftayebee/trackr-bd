<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>Invoice {{ $invoice->number }}</title>
<style>
  /* One A4 page (794 x 1123 px at 96 dpi), laid out with tables and absolute positions: dompdf has no flexbox or grid.
     Colours are trackr.bd's: navy (the wordmark), lime (the logo badge, as a fill only), a leaf green for accent text. */
  @foreach ($fonts as $font)
  @font-face { font-family: '{{ $font['family'] }}'; font-weight: {{ $font['weight'] }}; font-style: normal; src: url('{{ $font['src'] }}') format('truetype'); }
  @endforeach
  @page { margin: 0; size: A4; }
  html, body { margin: 0; padding: 0; }
  body { font-family: 'Inter', 'DejaVu Sans', Helvetica, Arial, sans-serif; color: #1c2b51; font-size: 11.5px; line-height: 1.5; background: #ffffff; }
  .page { position: relative; width: 794px; height: 1122px; margin: 0 auto; overflow: hidden; background: #ffffff; }
  .display { font-family: 'Space Grotesk', 'Inter', 'DejaVu Sans', sans-serif; }
  table { width: 100%; border-collapse: collapse; }
  td, th { vertical-align: top; padding: 0; }
  p { margin: 0; }
  .label { font-size: 9px; letter-spacing: 1.6px; text-transform: uppercase; color: #3f6f0a; font-weight: 700; }
  .muted { color: #44609f; }
  .faint { color: #6582c7; font-size: 10px; }
  .strong { font-weight: 600; color: #0b1530; }
  .num { text-align: right; white-space: nowrap; }

  /* Header */
  .header { position: absolute; top: 0; left: 0; width: 794px; height: 172px; background: #0b1530; }
  .header-rule { position: absolute; top: 172px; left: 0; width: 794px; height: 4px; background: #a7f101; }
  .header-grid { position: absolute; top: 40px; left: 56px; width: 682px; }
  .header-grid td { vertical-align: top; }
  .tagline { margin-top: 14px; font-size: 10.5px; color: #c0cfee; }
  .contact { margin-top: 3px; font-size: 10px; color: #93abdf; }
  .doc-title { font-size: 30px; font-weight: 700; letter-spacing: 2px; line-height: 1; color: #ffffff; text-align: right; }
  .doc-no { margin-top: 10px; font-size: 12px; color: #c0cfee; text-align: right; }
  .doc-no strong { color: #ffffff; font-weight: 600; }
  .doc-status { margin-top: 10px; text-align: right; }
  .pill { display: inline-block; padding: 3px 12px; border-radius: 10px; font-size: 9.5px; font-weight: 700; letter-spacing: 1.2px; text-transform: uppercase; }
  .pill-paid { background: #a7f101; color: #0b1530; }
  .pill-due { background: #ffb74a; color: #0b1530; }
  /* On screen (the app's invoice page) the A4 sheet shrinks to fit a phone; the PDF ignores screen rules. */
  @media screen and (max-width: 793px) { .page { zoom: 0.87; } }
  @media screen and (max-width: 690px) { .page { zoom: 0.74; } }
  @media screen and (max-width: 587px) { .page { zoom: 0.61; } }
  @media screen and (max-width: 483px) { .page { zoom: 0.5; } }
  @media screen and (max-width: 396px) { .page { zoom: 0.42; } }
  @media screen and (max-width: 333px) { .page { zoom: 0.36; } }
  @media screen and (max-width: 285px) { .page { zoom: 0.3; } }

  /* Parties */
  .parties { position: absolute; top: 212px; left: 56px; width: 682px; }
  .party-name { font-size: 15px; font-weight: 700; color: #0b1530; margin-top: 6px; }

  /* Facts strip */
  .facts { position: absolute; top: 316px; left: 56px; width: 682px; background: #f0f4fc; border-left: 4px solid #a7f101; }
  .facts td { padding: 12px 16px; border-right: 1px solid #dfe7f7; }
  .facts td:last-child { border-right: 0; }
  .facts .v { font-size: 12px; font-weight: 600; color: #0b1530; margin-top: 3px; }

  /* Line items */
  .items { position: absolute; top: 396px; left: 56px; width: 682px; }
  .items th { background: #0b1530; color: #ffffff; font-size: 9.5px; letter-spacing: 1.4px; text-transform: uppercase; font-weight: 700; padding: 11px 14px; text-align: left; }
  .items th.num { text-align: right; }
  .items th.accent { background: #142142; }
  .items td { padding: 14px; border-bottom: 1px solid #dfe7f7; }
  .items tr.row td { background: #f7f9fd; }
  .items .idx { width: 26px; color: #6582c7; font-weight: 700; }
  .items .item-title { font-size: 13.5px; font-weight: 700; color: #0b1530; }
  .items .detail { color: #44609f; font-size: 10.5px; margin-top: 3px; }
  .items .amount { font-size: 12.5px; font-weight: 600; color: #0b1530; }
  .items .included td { background: #ffffff; padding: 9px 14px; color: #44609f; font-size: 10.5px; }
  .dot { display: inline-block; width: 6px; height: 6px; border-radius: 3px; background: #a7f101; margin-right: 6px; }

  /* Payment + totals */
  .lower { position: absolute; top: 632px; left: 56px; width: 682px; }
  .pay-box { border: 1px solid #dfe7f7; padding: 14px 16px; }
  .pay-box td { padding: 2px 0; font-size: 10.5px; }
  .pay-box td.k { color: #44609f; width: 92px; }
  .pay-box td.v { color: #0b1530; font-weight: 600; }
  .paylink { color: #3f6f0a; font-weight: 600; text-decoration: none; }
  .totals td { padding: 6px 0; font-size: 11.5px; }
  .totals td.k { color: #44609f; }
  .totals td.v { text-align: right; color: #0b1530; font-weight: 600; }
  .total-box { background: #0b1530; margin-top: 8px; }
  .total-box td { padding: 13px 16px; vertical-align: middle; }
  .total-box .k { color: #c0cfee; font-size: 10px; letter-spacing: 1.8px; text-transform: uppercase; font-weight: 700; }
  .total-box .v { color: #a7f101; font-size: 19px; font-weight: 700; text-align: right; white-space: nowrap; }
  .notes { margin-top: 26px; }
  .notes p { color: #44609f; font-size: 10px; margin-top: 3px; }
  .notes p.label { color: #3f6f0a; font-size: 9px; margin-top: 0; }
  .thanks { font-size: 15px; font-weight: 700; color: #0b1530; letter-spacing: 0.4px; }

  /* Corner art + footer */
  .corner { position: absolute; right: 0; bottom: 82px; }
  .footer { position: absolute; left: 0; bottom: 0; width: 794px; height: 82px; background: #0b1530; }
  .footer-lime { position: absolute; left: 0; bottom: 82px; width: 220px; height: 4px; background: #a7f101; }
  .footer table { position: absolute; top: 22px; left: 56px; width: 682px; }
  .footer td { color: #ffffff; font-size: 10.5px; border-left: 2px solid #a7f101; padding-left: 12px; }
  .footer .k { display: block; color: #a7f101; font-size: 8.5px; letter-spacing: 1.6px; text-transform: uppercase; font-weight: 700; margin-bottom: 2px; }
</style>
</head>
<body>
<div class="page">
  <div class="header">
    <table class="header-grid">
      <tr>
        <td style="width:60%;">
          <img src="{{ $logo }}" width="203" height="44" alt="Trackr BD">
          <p class="tagline">Server-side Google Tag Manager hosting on your own domain</p>
          <p class="contact">{{ $website }}@if ($seller['email']) &nbsp;·&nbsp; {{ $seller['email'] }}@endif</p>
        </td>
        <td style="width:40%;">
          <p class="doc-title display">INVOICE</p>
          <p class="doc-no">No. <strong>{{ $invoice->number }}</strong></p>
          <p class="doc-status"><span class="{{ $paid ? 'badge paid' : 'badge due' }}"></span><span class="pill {{ $paid ? 'pill-paid' : 'pill-due' }}">{{ $paid ? ($invoice->status === 'paid_late' ? 'Paid late' : 'Paid') : 'Due' }}</span></p>
        </td>
      </tr>
    </table>
  </div>
  <div class="header-rule"></div>

  <table class="parties">
    <tr>
      <td style="width:50%; padding-right:24px;">
        <p class="label">Billed to</p>
        <p class="party-name display">{{ $billedTo['name'] }}</p>
        <p class="muted">{{ $billedTo['email'] }}</p>
      </td>
      <td style="width:50%;">
        <p class="label">From</p>
        <p class="party-name display">{{ $seller['name'] }}</p>
        @if ($seller['address'])<p class="muted">{!! nl2br(e($seller['address'])) !!}</p>@endif
        @if ($seller['email'])<p class="muted">{{ $seller['email'] }}</p>@endif
        @if ($seller['tax_id'])<p class="faint">Tax ID: {{ $seller['tax_id'] }}</p>@endif
      </td>
    </tr>
  </table>

  <table class="facts">
    <tr>
      <td style="width:25%;"><p class="label">Issued</p><p class="v">{{ $invoice->created_at?->toFormattedDateString() }}</p></td>
      @if ($paid)
        <td style="width:25%;"><p class="label">Paid</p><p class="v">{{ $invoice->paid_at?->toFormattedDateString() ?? '—' }}</p></td>
      @else
        <td style="width:25%;"><p class="label">Due</p><p class="v">{{ $invoice->due_at?->toFormattedDateString() ?? '—' }}</p></td>
      @endif
      <td style="width:25%;"><p class="label">Billing</p><p class="v">{{ $billing }}</p></td>
      <td style="width:25%;"><p class="label">Amount</p><p class="v">{{ $amount }}</p></td>
    </tr>
  </table>

  <table class="items">
    <thead>
      <tr>
        <th class="idx">#</th>
        <th>Description</th>
        <th style="width:110px;">Billing</th>
        <th class="num accent" style="width:130px;">Amount</th>
      </tr>
    </thead>
    <tbody>
      <tr class="row">
        <td class="idx">01</td>
        <td>
          <p class="item-title display">{{ $invoice->plan?->name }} plan</p>
          @if ($invoice->container)<p class="detail">Container: {{ $invoice->container->name }} ({{ $invoice->container->public_id }})</p>@endif
          @if ($period)<p class="detail">Period: {{ $period }}</p>@endif
        </td>
        <td style="color:#1c2b51;">{{ $billing }}</td>
        <td class="num amount">{{ $subtotal }}</td>
      </tr>
      @if ($includes)
        <tr class="included">
          <td></td>
          <td colspan="3">
            @foreach ($includes as $line)
              <span style="white-space:nowrap; margin-right:16px;"><span class="dot"></span>{{ $line }}</span>
            @endforeach
          </td>
        </tr>
      @endif
    </tbody>
  </table>

  <table class="lower">
    <tr>
      <td style="width:56%; padding-right:30px;">
        <p class="label" style="margin-bottom:8px;">Payment</p>
        <div class="pay-box">
          <table>
            @if ($paid)
              <tr><td class="k">Paid on</td><td class="v">{{ $invoice->paid_at?->toFormattedDateString() ?? '—' }}</td></tr>
              @if ($method)<tr><td class="k">Method</td><td class="v">{{ $method }}</td></tr>@endif
              @if ($invoice->reference)<tr><td class="k">Reference</td><td class="v">{{ $invoice->reference }}</td></tr>@endif
              @if ($invoice->period_end?->isFuture() && $invoice->subscription?->status === 'active')<tr><td class="k">Next bill</td><td class="v">{{ $invoice->period_end->toFormattedDateString() }}</td></tr>@endif
            @else
              <tr><td class="k">Due by</td><td class="v">{{ $invoice->due_at?->toFormattedDateString() ?? '—' }}</td></tr>
              <tr><td class="k">Pay online</td><td class="v"><a class="paylink" href="{{ $payUrl }}">{{ $payLabel }}</a></td></tr>
              @if ($payMethods)<tr><td class="k">Pay with</td><td class="v">{{ $payMethods }}</td></tr>@endif
            @endif
          </table>
        </div>

        <div class="notes">
          <p class="label">Notes</p>
          <p>All amounts are in Bangladeshi taka (BDT). Your plan never bills extra for going over its limit.</p>
          <p>This invoice is computer-generated and needs no signature.</p>
          @if ($seller['email'])<p>Questions about this invoice? Write to {{ $seller['email'] }}.</p>@endif
        </div>
      </td>
      <td style="width:44%;">
        <table class="totals">
          <tr><td class="k">Subtotal</td><td class="v">{{ $subtotal }}</td></tr>
          @if ($discount)
            <tr><td class="k">Coupon {{ $invoice->coupon_code }}</td><td class="v">&minus; {{ $discount }}</td></tr>
          @endif
          <tr><td class="k">{{ $paid ? 'Amount paid' : 'Amount due' }}</td><td class="v">{{ $amount }}</td></tr>
        </table>
        <table class="total-box">
          <tr><td class="k">Total</td><td class="v display">{{ $amount }}</td></tr>
        </table>
        <p class="thanks display" style="margin-top:28px;">Thank you for your business.</p>
        <p class="faint" style="margin-top:2px;">Your tags, on your domain. Delivered server-side.</p>
      </td>
    </tr>
  </table>

  <img class="corner" src="{{ $corner }}" width="220" height="150" alt="">
  <div class="footer-lime"></div>
  <div class="footer">
    <table>
      <tr>
        <td style="width:28%;"><span class="k">Website</span>{{ $website }}</td>
        @if ($seller['email'])
          <td style="width:34%;"><span class="k">Email</span>{{ $seller['email'] }}</td>
        @endif
        <td style="width:38%;"><span class="k">Address</span>{{ $seller['address'] ? \Illuminate\Support\Str::limit(preg_replace('/\s*\n\s*/', ', ', $seller['address']), 52) : 'Dhaka, Bangladesh' }}</td>
      </tr>
    </table>
  </div>
</div>
</body>
</html>
