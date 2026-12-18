<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>Invoice {{ $invoice->number }}</title>
<style>
  @page { margin: 36px 40px; }
  body { font-family: 'DejaVu Sans', Helvetica, Arial, sans-serif; color: #18181b; font-size: 12px; line-height: 1.5; margin: 0; }
  .wrap { max-width: 720px; margin: 0 auto; padding: 8px; }
  table { width: 100%; border-collapse: collapse; }
  td, th { vertical-align: top; }
  .muted { color: #52525b; }
  .faint { color: #71717a; font-size: 11px; }
  .label { color: #71717a; font-size: 10px; letter-spacing: 1px; text-transform: uppercase; }
  .title { font-size: 26px; font-weight: bold; letter-spacing: -0.5px; margin: 0; }
  .badge { display: inline-block; padding: 3px 10px; border-radius: 10px; font-size: 11px; font-weight: bold; }
  .paid { background: #e8f3dc; color: #3d7a0c; }
  .due { background: #fdf0d5; color: #8a5a00; }
  .rule { border-top: 3px solid #3d7a0c; margin: 18px 0 22px; }
  .items th { text-align: left; font-size: 10px; letter-spacing: 1px; text-transform: uppercase; color: #71717a; border-bottom: 1px solid #e4e4e7; padding: 8px 0; }
  .items th.num { text-align: right; }
  .items td { border-bottom: 1px solid #f4f4f5; padding: 12px 0; }
  .num { text-align: right; white-space: nowrap; }
  .total td { padding: 6px 0; }
  .total .big { font-size: 16px; font-weight: bold; }
  .box { background: #fafafa; border: 1px solid #f4f4f5; border-radius: 8px; padding: 12px 14px; }
</style>
</head>
<body>
<div class="wrap">
  <table>
    <tr>
      <td><img src="{{ $logo }}" width="170" height="44" alt="Trackr"></td>
      <td class="num">
        <p class="title">Invoice</p>
        <p class="muted" style="margin:2px 0 0;">{{ $invoice->number }}</p>
        <p style="margin:8px 0 0;"><span class="badge {{ $paid ? 'paid' : 'due' }}">{{ $paid ? ($invoice->status === 'paid_late' ? 'Paid late' : 'Paid') : 'Due' }}</span></p>
      </td>
    </tr>
  </table>

  <div class="rule"></div>

  <table>
    <tr>
      <td style="width:50%; padding-right:16px;">
        <p class="label" style="margin:0 0 4px;">From</p>
        <strong>{{ $seller['name'] }}</strong><br>
        @if ($seller['address'])<span class="muted">{!! nl2br(e($seller['address'])) !!}</span><br>@endif
        @if ($seller['email'])<span class="muted">{{ $seller['email'] }}</span><br>@endif
        @if ($seller['tax_id'])<span class="faint">Tax ID: {{ $seller['tax_id'] }}</span>@endif
      </td>
      <td style="width:50%;">
        <p class="label" style="margin:0 0 4px;">Billed to</p>
        <strong>{{ $billedTo['name'] }}</strong><br>
        <span class="muted">{{ $billedTo['email'] }}</span>
      </td>
    </tr>
  </table>

  <table style="margin-top:18px;">
    <tr>
      <td><p class="label" style="margin:0;">Issued</p>{{ $invoice->created_at?->toFormattedDateString() }}</td>
      @if ($paid)
        <td><p class="label" style="margin:0;">Paid</p>{{ $invoice->paid_at?->toFormattedDateString() }}</td>
        <td><p class="label" style="margin:0;">Method</p>{{ $method ?? '—' }}</td>
      @else
        <td><p class="label" style="margin:0;">Due</p>{{ $invoice->due_at?->toFormattedDateString() }}</td>
        <td></td>
      @endif
    </tr>
  </table>

  <table class="items" style="margin-top:22px;">
    <thead><tr><th>Description</th><th class="num">Amount</th></tr></thead>
    <tbody>
      <tr>
        <td>
          <strong>{{ $invoice->plan?->name }} plan</strong> <span class="muted">({{ $billing }})</span>
          @if ($invoice->container)<br><span class="muted">Container: {{ $invoice->container->name }} ({{ $invoice->container->public_id }})</span>@endif
          @if ($period)<br><span class="muted">Period: {{ $period }}</span>@endif
        </td>
        <td class="num">{{ $amount }}</td>
      </tr>
    </tbody>
  </table>

  <table class="total" style="margin-top:10px;">
    <tr><td></td><td class="num muted" style="width:140px;">Total</td><td class="num big" style="width:150px;">{{ $amount }}</td></tr>
    @if ($paid)
      <tr><td></td><td class="num muted">Amount paid</td><td class="num">{{ $amount }}</td></tr>
    @else
      <tr><td></td><td class="num muted">Amount due</td><td class="num">{{ $amount }}</td></tr>
    @endif
  </table>

  @if ($paid && $invoice->reference)
    <div class="box" style="margin-top:22px;"><span class="label">Payment reference</span><br>{{ $invoice->reference }}</div>
  @endif

  <p class="faint" style="margin-top:28px;">
    Thank you for using Trackr.
    @if ($seller['email']) Questions about this invoice? Write to {{ $seller['email'] }}. @endif
  </p>
</div>
</body>
</html>
