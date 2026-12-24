{{-- Tables and inline styles on purpose: Gmail ignores most other CSS --}}
@php($muted = 'color:#5b6b7b;font-size:14px;')
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Payment successful</title>
</head>
<body style="margin:0;padding:0;background:#f4f7fa;font-family:'Segoe UI',Roboto,Arial,sans-serif;color:#003355;font-size:16px;line-height:1.5;">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f4f7fa;">
        <tr><td align="center" style="padding:32px 12px;">
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:560px;background:#ffffff;border:1px solid #dde3ea;border-radius:10px;">
                <tr><td style="padding:32px;">
                    <p style="margin:0 0 24px;font-size:20px;font-weight:700;">TriadGO</p>
                    <h1 style="margin:0 0 8px;font-size:24px;line-height:1.3;">Payment successful</h1>
                    <p style="margin:0 0 24px;">Hello {{ $order->name }}, we have received your payment of <strong>{{ $order->money($order->total_amount) }}</strong>. The exporter has been notified and prepares your shipment.</p>

                    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="font-size:15px;">
                        @foreach ([
                            'Order' => $order->order_id,
                            'Invoice' => $order->invoice_code,
                            'Paid on' => $order->payment_completed_at?->format('d M Y, H:i T'),
                            'Payment method' => ucwords(str_replace('_', ' ', $order->payment_details['payment_type'] ?? 'Midtrans')),
                        ] as $label => $value)
                            @if ($value)
                                <tr><td style="padding:4px 0;{{ $muted }}">{{ $label }}</td><td align="right" style="padding:4px 0;font-weight:600;">{{ $value }}</td></tr>
                            @endif
                        @endforeach
                    </table>

                    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin-top:20px;border-top:1px solid #dde3ea;font-size:15px;">
                        @foreach ($order->displayItems() as $item)
                            <tr>
                                <td style="padding:12px 12px 12px 0;border-bottom:1px solid #dde3ea;"><strong>{{ $item['name'] }}</strong><br><span style="{{ $muted }}">{{ $order->money($item['price']) }} &times; {{ $item['quantity'] }}</span></td>
                                <td align="right" valign="top" style="padding:12px 0;border-bottom:1px solid #dde3ea;">{{ $order->money($item['total']) }}</td>
                            </tr>
                        @endforeach
                        @foreach (['Subtotal' => $order->subtotal, 'Shipping' => $order->shipping_cost, 'Tax' => $order->tax_amount] as $label => $value)
                            <tr><td style="padding:{{ $loop->first ? '12px' : '4px' }} 0 4px;{{ $muted }}">{{ $label }}</td><td align="right" style="padding:{{ $loop->first ? '12px' : '4px' }} 0 4px;">{{ $order->money($value) }}</td></tr>
                        @endforeach
                        <tr><td style="padding:8px 0;font-weight:700;">Total</td><td align="right" style="padding:8px 0;font-weight:700;">{{ $order->money($order->total_amount) }}</td></tr>
                    </table>

                    <p style="margin:24px 0 0;"><a href="{{ route('transactions.show', $order->order_id) }}" style="display:inline-block;background:#186094;color:#ffffff;text-decoration:none;font-weight:700;padding:13px 24px;border-radius:8px;">View Order</a></p>
                    <p style="margin:24px 0 0;{{ $muted }}">You can follow the ship from port to port on the tracking page of this order.</p>
                </td></tr>
            </table>
            <p style="margin:16px 0 0;font-size:12px;color:#5b6b7b;">TriadGo Global Trade Solutions, Jl. Sudirman No. 123, Jakarta 12345, Indonesia</p>
        </td></tr>
    </table>
</body>
</html>
