# Laverie Nails

Laverie Nails creates handmade press-on nails designed for expressive everyday style. Browse the public catalog, review sizing guidance, and contact the brand for fit support.

## Style categories

@foreach ($categories as $category)
- **{{ $category->name }}** — Laverie Nails press-on nail collection. [Browse {{ $category->name }}]({{ route('products.index', ['category' => $category->slug]) }})
@endforeach

## Sizing and measurement

Use the [Sizing page]({{ route('measurements.create') }}) and [Measurement Guide]({{ route('guidance') }}) to record the width of each nail in millimetres. Customers can use saved measurements or choose a standard size when available.

## Shipping policy

Shipping details, delivery zones, and current rates are available on the [Shipping Policy]({{ route('shipping.policy') }}). Orders are prepared after checkout and delivery details are confirmed.

## Active products

@foreach ($products as $product)
- **{{ $product->name }}** — Category: {{ $product->category?->name ?? 'Uncategorized' }}. Price: IDR {{ number_format((float) $product->price, 0, '.', ',') }}. {{ trim(preg_replace('/\s+/', ' ', (string) $product->description)) }} [View product]({{ route('storefront.products.show', $product) }})
@endforeach
