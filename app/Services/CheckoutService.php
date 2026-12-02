<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\CartSizeType;
use App\Models\CartItem;
use App\Models\Coupon;
use App\Models\NewsletterSubscriber;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Notifications\AdminOrderPlaced;
use App\Notifications\OrderPlaced;
use App\ValueObjects\CartOwner;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CheckoutService
{
    public function __construct(
        private readonly PaymentService $paymentService,
        private readonly OrderNotifier $notifier,
        private readonly ShippingRateService $shippingRates,
        private readonly NewsletterService $newsletterService,
    ) {}

    /** @param  array{province_code: string, province_name: string, regency_code: string, regency_name: string, district_code: string, district_name: string, village_code: string, village_name: string, customer_name: string, customer_email: string, customer_phone: string, shipping_address: string, order_notes?: string|null}  $customerData */
    public function placeOrder(CartOwner $owner, array $customerData, ?int $couponId = null): Order
    {
        $quantity = (int) $owner->scope(CartItem::query())->where('is_selected', true)->sum('quantity');

        if ($quantity < 1) {
            throw ValidationException::withMessages(['cart' => 'Keranjang belanja Anda masih kosong.']);
        }

        $order = DB::transaction(function () use ($owner, $customerData, $quantity, $couponId): Order {
            $cartItems = $owner->scope(CartItem::query())
                ->where('is_selected', true)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            if ($cartItems->isEmpty() || (int) $cartItems->sum('quantity') !== $quantity) {
                throw ValidationException::withMessages([
                    'cart' => 'Isi keranjang berubah. Silakan periksa kembali sebelum checkout.',
                ]);
            }

            $products = Product::query()
                ->whereKey($cartItems->pluck('product_id')->unique()->sort()->values())
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            $subtotal = $this->validateAndCalculateSubtotal($cartItems, $products);
            $coupon = $couponId === null ? null : Coupon::query()->whereKey($couponId)->lockForUpdate()->first();

            if ($couponId !== null) {
                $reason = $coupon === null ? 'Kode diskon tidak ditemukan.' : $coupon->invalidReason($subtotal);

                if ($reason !== null) {
                    throw ValidationException::withMessages([
                        'coupon' => $reason,
                    ]);
                }
            }

            $eligibleEmail = $this->newsletterService->eligibleEmail($owner->userId, $customerData['customer_email']);
            $subscriber = $eligibleEmail === null ? null : NewsletterSubscriber::query()
                ->eligibleForFirstOrderDiscount()
                ->where('email', $eligibleEmail)
                ->lockForUpdate()
                ->first();
            if ($subscriber !== null && $this->newsletterService->hasOrderHistory($owner->userId, $eligibleEmail)) {
                $subscriber = null;
            }
            $couponDiscount = $coupon?->discountFor($subtotal) ?? 0;
            $newsletterDiscount = $subscriber === null
                ? 0
                : min(intdiv($subtotal, 10), max(0, $subtotal - $couponDiscount));
            $discountAmount = $couponDiscount + $newsletterDiscount;
            $shipping = $this->shippingRates->quote($customerData['province_code']);
            $order = Order::query()->create([
                ...$owner->orderAttributes(),
                'customer_name' => $customerData['customer_name'],
                'customer_email' => $customerData['customer_email'],
                'customer_phone' => $customerData['customer_phone'],
                'shipping_address' => $customerData['shipping_address'],
                'order_notes' => $customerData['order_notes'] ?? null,
                'province_id' => null,
                'city_id' => null,
                'province_code' => $customerData['province_code'],
                'province_name' => $customerData['province_name'],
                'regency_code' => $customerData['regency_code'],
                'regency_name' => $customerData['regency_name'],
                'district_code' => $customerData['district_code'],
                'district_name' => $customerData['district_name'],
                'village_code' => $customerData['village_code'],
                'village_name' => $customerData['village_name'],
                'shipping_zone' => $shipping['zone']->value,
                'courier' => null,
                'shipping_cost' => $shipping['cost'],
                'subtotal' => $subtotal,
                'coupon_code' => $coupon?->code,
                'discount_amount' => $discountAmount,
                'newsletter_discount_amount' => $newsletterDiscount,
                'grand_total' => $subtotal - $discountAmount + $shipping['cost'],
            ]);

            foreach ($cartItems as $cartItem) {
                $product = $products->get($cartItem->product_id);

                if (! $product instanceof Product) {
                    throw ValidationException::withMessages(['cart' => 'Salah satu produk tidak lagi tersedia.']);
                }

                $order->items()->create([
                    'product_id' => $product->id,
                    'product_name' => $product->name,
                    'product_price' => $this->priceInRupiah((string) $product->price),
                    'quantity' => $cartItem->quantity,
                    'size_type' => $cartItem->size_type,
                    'size_payload' => $this->normalizedSizePayload($cartItem, $product),
                ]);

                // Conditional decrement keeps SQLite (which ignores row locks) from overselling
                // when two checkouts read the same stock before either writes.
                $decremented = Product::query()
                    ->whereKey($product->id)
                    ->where('stock', '>=', $cartItem->quantity)
                    ->decrement('stock', $cartItem->quantity);

                if ($decremented !== 1) {
                    throw ValidationException::withMessages([
                        'cart' => "Stok {$product->name} berubah saat checkout. Silakan periksa kembali.",
                    ]);
                }
            }

            $owner->scope(CartItem::query())->where('is_selected', true)->delete();

            if ($owner->userId !== null) {
                User::query()->whereKey($owner->userId)->update([
                    'address' => $customerData['shipping_address'],
                    'province_code' => $customerData['province_code'],
                    'province_name' => $customerData['province_name'],
                    'regency_code' => $customerData['regency_code'],
                    'regency_name' => $customerData['regency_name'],
                    'district_code' => $customerData['district_code'],
                    'district_name' => $customerData['district_name'],
                    'village_code' => $customerData['village_code'],
                    'village_name' => $customerData['village_name'],
                ]);
            }

            $order->setRelation('items', $order->items()->get());
            $order->update(['snap_token' => $this->paymentService->createSnapToken($order)]);

            if ($newsletterDiscount > 0 && $subscriber !== null) {
                $subscriber->update(['redeemed_at' => now(), 'redeemed_order_id' => $order->id]);
            }

            return $order->refresh()->load('items');
        }, 3);

        $this->notifier->send($order, new OrderPlaced($order));
        $this->notifier->sendToAdmin($order, new AdminOrderPlaced($order));

        return $order;
    }

    /**
     * @param  Collection<int, CartItem>  $cartItems
     * @param  Collection<int, Product>  $products
     */
    private function validateAndCalculateSubtotal(Collection $cartItems, Collection $products): int
    {
        $subtotal = 0;

        foreach ($cartItems as $cartItem) {
            $product = $products->get($cartItem->product_id);

            if (! $product instanceof Product || ! $product->is_active) {
                throw ValidationException::withMessages(['cart' => 'Salah satu produk tidak lagi tersedia.']);
            }

            if ($cartItem->quantity > $product->stock) {
                throw ValidationException::withMessages([
                    'cart' => "Stok {$product->name} tidak mencukupi. Tersedia {$product->stock} item.",
                ]);
            }

            if ($cartItem->size_type === CartSizeType::None
                && (! empty($product->available_sizes) || ! empty($product->available_lengths))) {
                throw ValidationException::withMessages(['cart' => "Pilihan varian {$product->name} perlu diperbarui."]);
            }

            $subtotal += $this->priceInRupiah((string) $product->price) * $cartItem->quantity;
        }

        return $subtotal;
    }

    /** @return array<string, mixed> */
    private function normalizedSizePayload(CartItem $cartItem, Product $product): array
    {
        $payload = $cartItem->size_payload;

        if ($cartItem->size_type === CartSizeType::Standard
            && ($product->available_lengths === null || ! empty($product->available_lengths))
            && empty($payload['length'])) {
            $payload['length'] = 'Medium';
        }

        return $payload;
    }

    private function priceInRupiah(string $price): int
    {
        [$whole, $fraction] = array_pad(explode('.', $price, 2), 2, '0');

        if ((int) str_pad(substr($fraction, 0, 2), 2, '0') !== 0) {
            throw ValidationException::withMessages([
                'cart' => 'Harga produk harus menggunakan nominal Rupiah utuh.',
            ]);
        }

        return (int) $whole;
    }
}
