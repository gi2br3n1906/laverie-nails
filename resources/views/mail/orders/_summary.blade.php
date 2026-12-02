@component('mail::table')
| Produk | Ukuran | Qty | Subtotal |
|:-------|:-------|:---:|---------:|
@foreach ($order->items as $item)
| {{ $item->product_name }} | {{ $item->size_type === \App\Enums\CartSizeType::None ? '-' : ($item->size_type === \App\Enums\CartSizeType::Standard ? 'Size '.($item->size_payload['size'] ?? '-') : 'Custom') }} | {{ $item->quantity }} | Rp {{ number_format($item->product_price * $item->quantity, 0, ',', '.') }} |
@endforeach
@endcomponent

Subtotal: Rp {{ number_format($order->subtotal, 0, ',', '.') }}<br>
Ongkos kirim: {{ $order->shipping_cost > 0 ? 'Rp '.number_format($order->shipping_cost, 0, ',', '.') : ($order->shipping_zone ? 'Gratis' : 'Dibayar langsung kepada kurir saat paket diterima') }}<br>
@if ($order->discount_amount > 0)
@if ($order->coupon_code && $order->discount_amount > $order->newsletter_discount_amount)
Diskon ({{ $order->coupon_code }}): −Rp {{ number_format($order->discount_amount - $order->newsletter_discount_amount, 0, ',', '.') }}<br>
@endif
@if ($order->newsletter_discount_amount > 0)
{{ __('ui.checkout.newsletter_discount') }}: −Rp {{ number_format($order->newsletter_discount_amount, 0, ',', '.') }}<br>
@endif
@if ($order->newsletter_discount_amount === 0 && ! $order->coupon_code)
Diskon: −Rp {{ number_format($order->discount_amount, 0, ',', '.') }}<br>
@endif
@endif
**Total: Rp {{ number_format($order->grand_total, 0, ',', '.') }}**
