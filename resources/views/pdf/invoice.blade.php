@use('App\Support\Money')
<!DOCTYPE html>
<html lang="en-ZA">
<head>
    <meta charset="utf-8">
    <title>Invoice {{ $invoice->number }}</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 12px; color: #121617; margin: 24px; }
        h1 { font-size: 24px; margin: 0 0 4px; color: #c94d0a; }
        table { width: 100%; border-collapse: collapse; }
        .meta td { vertical-align: top; padding: 0 0 24px; }
        .items th { text-align: left; border-bottom: 1px solid #c94d0a; padding: 8px 0; }
        .items td { border-bottom: 1px solid #e3e6e6; padding: 10px 0; }
        .right { text-align: right !important; }
        .total td { font-weight: bold; font-size: 14px; border-bottom: 0; }
        .muted { color: #5f6b6d; }
    </style>
</head>
<body>
    <img src="data:image/png;base64,{{ base64_encode((string) file_get_contents(public_path('images/logo/therapista.png'))) }}" alt="Therapista" style="height: 58px; margin-bottom: 24px">
    <h1>{{ $company['vat'] ? 'Tax invoice' : 'Invoice' }}</h1>
    <p class="muted">{{ $invoice->number }}</p>
    <table class="meta">
        <tr>
            <td>
                <strong>{{ $company['name'] }}</strong><br>
                @if ($company['address']) {!! nl2br(e($company['address'])) !!}<br> @endif
                @if ($company['vat']) VAT number {{ $company['vat'] }}<br> @endif
                {{ $company['email'] }}
            </td>
            <td>
                <strong>Billed to</strong><br>{{ $invoice->billed_to }}<br>{{ $invoice->billed_email }}
            </td>
            <td class="right">
                <strong>Date</strong><br>{{ $invoice->issued_at->setTimezone('Africa/Johannesburg')->format('j F Y') }}<br>
                @if ($invoice->payment->gateway_payment_id) <span class="muted">Payment {{ $invoice->payment->gateway_payment_id }}</span> @endif
            </td>
        </tr>
    </table>
    <table class="items">
        <tr><th>Description</th><th class="right">Amount</th></tr>
        <tr><td>{{ $invoice->description }}</td><td class="right">{{ Money::format($invoice->subtotal_cents) }}</td></tr>
        @if ($invoice->discount_cents)
            <tr><td>Discounts and credit</td><td class="right">-{{ Money::format($invoice->discount_cents) }}</td></tr>
        @endif
        <tr class="total"><td>Total paid</td><td class="right">{{ Money::format($invoice->total_cents) }}</td></tr>
        @if ($invoice->vat_cents)
            <tr><td class="muted">VAT included</td><td class="right muted">{{ Money::format($invoice->vat_cents) }}</td></tr>
        @endif
    </table>
    <p class="muted" style="margin-top: 32px">This invoice is for a Therapista listing subscription. Consultation fees are paid directly to the practitioner and never form part of it.</p>
</body>
</html>
