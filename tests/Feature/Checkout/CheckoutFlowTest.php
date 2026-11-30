<?php

declare(strict_types=1);

namespace Tests\Feature\Checkout;

use App\Enums\FulfillmentStatus;
use App\Enums\PaymentStatus;
use App\Models\CartItem;
use App\Models\Coupon;
use App\Models\NewsletterSubscriber;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class CheckoutFlowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('services.midtrans', [
            'server_key' => 'midtrans-server-secret',
            'client_key' => 'midtrans-client-key',
            'snap_url' => 'https://midtrans.test/snap/v1/transactions',
            'snap_js_url' => 'https://midtrans.test/snap/snap.js',
            'is_production' => false,
        ]);
    }

    public function test_authenticated_checkout_revalidates_totals_creates_snapshots_deducts_stock_and_clears_only_its_cart(): void
    {
        $this->fakeGateways();
        $user = User::factory()->create();
        $product = Product::factory()->create([
            'name' => 'Azure Whisper',
            'price' => '250000.00',
            'stock' => 8,
        ]);
        $otherProduct = Product::factory()->create(['stock' => 4]);

        $this->actingAs($user)->post('/cart-items', $this->cartPayload($product, 2))->assertRedirect('/');
        $cartItem = CartItem::query()->where('user_id', $user->id)->sole();
        CartItem::query()->create([
            'user_id' => null,
            'session_id' => 'another-browser',
            'product_id' => $otherProduct->id,
            'quantity' => 1,
            'size_type' => 'standard',
            'size_payload' => ['size' => 'S'],
            'size_signature' => hash('sha256', 'other-cart'),
        ]);

        $response = $this->actingAs($user)->post('/checkout', $this->checkoutPayload());

        $order = Order::query()->sole();
        $response->assertRedirect(route('checkout.payment', $order));
        $this->assertMatchesRegularExpression('/^ORD-\d{8}-[0-9A-HJKMNP-TV-Z]{26}$/', $order->id);
        $this->assertSame($user->id, $order->user_id);
        $this->assertNull($order->guest_id);
        $this->assertNull($order->courier);
        $this->assertNull($order->province_id);
        $this->assertNull($order->city_id);
        $this->assertSame('31', $order->province_code);
        $this->assertSame('DKI Jakarta', $order->province_name);
        $this->assertSame('31.74', $order->regency_code);
        $this->assertSame('31.74.09', $order->district_code);
        $this->assertSame('31.74.09.1002', $order->village_code);
        $this->assertSame('java', $order->shipping_zone);
        $this->assertSame(15000, $order->shipping_cost);
        $this->assertSame(500000, $order->subtotal);
        $this->assertSame(515000, $order->grand_total);
        $this->assertSame(PaymentStatus::Pending, $order->payment_status);
        $this->assertSame(FulfillmentStatus::Pending, $order->fulfillment_status);
        $this->assertSame('snap-token-for-order', $order->snap_token);
        $this->assertSame('Please pack the adhesive tabs separately.', $order->order_notes);
        $this->assertSame(1, $order->items()->count());
        $this->assertDatabaseHas('order_items', [
            'order_id' => $order->id,
            'product_id' => $product->id,
            'product_name' => 'Azure Whisper',
            'product_price' => 250000,
            'quantity' => 2,
            'size_type' => 'standard',
        ]);
        $this->assertSame(['size' => 'M', 'length' => 'Medium'], $order->items()->sole()->size_payload);
        $this->assertSame(6, $product->refresh()->stock);
        $this->assertDatabaseMissing('cart_items', ['id' => $cartItem->id]);
        $this->assertDatabaseHas('cart_items', ['session_id' => 'another-browser']);
        $this->assertDatabaseHas('users', [
            'id' => $user->id,
            'address' => 'Jl. Melati No. 7, RT 01/RW 02, 12950',
            'province_code' => '31',
            'regency_code' => '31.74',
            'district_code' => '31.74.09',
            'village_code' => '31.74.09.1002',
        ]);

        Http::assertSent(fn (Request $request): bool => $request->url() === 'https://midtrans.test/snap/v1/transactions'
            && $request->hasHeader('Authorization', 'Basic '.base64_encode('midtrans-server-secret:'))
            && $request['transaction_details']['order_id'] === $order->id
            && $request['transaction_details']['gross_amount'] === 515000
            && count($request['item_details']) === 2
            && array_sum(array_map(fn (array $item): int => $item['price'] * $item['quantity'], $request['item_details'])) === 515000
            && $request['item_details'][0]['price'] === 250000
            && str_starts_with((string) ($request['callbacks']['finish'] ?? ''), route('checkout.payment', $order))
            && collect($request['item_details'])->contains(fn (array $item): bool => ($item['id'] ?? null) === 'SHIPPING' && $item['price'] === 15000));
    }

    public function test_a_second_checkout_submission_is_rejected_while_the_first_is_processing(): void
    {
        $this->fakeGateways();
        $user = User::factory()->create();
        $product = Product::factory()->create(['stock' => 3]);

        $this->actingAs($user)->post('/cart-items', $this->cartPayload($product, 1));

        $lock = Cache::lock('checkout:user:'.$user->id, 10);
        $this->assertTrue($lock->get());

        try {
            $this->actingAs($user)
                ->post('/checkout', $this->checkoutPayload())
                ->assertSessionHasErrors('cart');
        } finally {
            $lock->release();
        }

        $this->assertDatabaseCount('orders', 0);
        $this->assertSame(3, $product->refresh()->stock);
        $this->assertDatabaseHas('cart_items', ['user_id' => $user->id]);
    }

    public function test_checkout_charges_shipping_from_province_and_ignores_client_supplied_shipping_fields(): void
    {
        $this->fakeGateways();
        $user = User::factory()->create();
        $product = Product::factory()->create(['price' => '209000.00', 'stock' => 7]);
        $this->actingAs($user)->post('/cart-items', $this->cartPayload($product));

        $this->actingAs($user)->post('/checkout', [
            ...$this->checkoutPayload(),
            'shipping_cost' => 1,
            'shipping_option' => 'jne:FREE',
        ])->assertRedirect();

        $order = Order::query()->sole();
        $this->assertNull($order->courier);
        $this->assertSame(15000, $order->shipping_cost);
        $this->assertSame('java', $order->shipping_zone);
        $this->assertSame(224000, $order->grand_total);
        Http::assertSent(fn (Request $request): bool => $request->url() === 'https://midtrans.test/snap/v1/transactions'
            && $request['transaction_details']['order_id'] === $order->id
            && $request['transaction_details']['gross_amount'] === 224000
            && collect($request['item_details'])->contains(fn (array $item): bool => ($item['id'] ?? null) === 'SHIPPING' && $item['price'] === 15000));
    }

    public function test_checkout_uses_the_outside_java_rate_for_a_non_java_province(): void
    {
        $this->fakeGateways();
        $user = User::factory()->create();
        $product = Product::factory()->create(['price' => '100000.00', 'stock' => 3]);
        $this->actingAs($user)->post('/cart-items', $this->cartPayload($product));

        $this->actingAs($user)->post('/checkout', [
            ...$this->checkoutPayload(),
            'province_code' => '51',
            'province_name' => 'Bali',
            'regency_code' => '51.01',
            'regency_name' => 'Kabupaten Jembrana',
            'district_code' => '51.01.01',
            'district_name' => 'Negara',
            'village_code' => '51.01.01.2001',
            'village_name' => 'Gilimanuk',
        ])->assertRedirect();

        $order = Order::query()->sole();
        $this->assertSame('outside_java', $order->shipping_zone);
        $this->assertSame(20000, $order->shipping_cost);
        $this->assertSame(120000, $order->grand_total);
        Http::assertSent(fn (Request $request): bool => $request->url() === 'https://midtrans.test/snap/v1/transactions'
            && $request['transaction_details']['gross_amount'] === 120000
            && collect($request['item_details'])->contains(fn (array $item): bool => ($item['id'] ?? null) === 'SHIPPING' && $item['price'] === 20000));
    }

    public function test_checkout_applies_percentage_coupon_and_matches_the_snap_item_total(): void
    {
        $this->fakeGateways();
        $this->actingAs(User::factory()->create());
        $product = Product::factory()->create(['price' => '250000.00', 'stock' => 5]);
        Coupon::query()->create([
            'code' => 'SAVE10',
            'discount_type' => 'percentage',
            'discount_percentage' => 10,
            'is_active' => true,
        ]);

        $this->post('/cart-items', $this->cartPayload($product, 2));
        $this->postJson('/cart-coupon', ['code' => 'SAVE10'])->assertOk();
        $this->post('/checkout', $this->checkoutPayload())->assertRedirect();

        $order = Order::query()->sole();
        $this->assertSame('SAVE10', $order->coupon_code);
        $this->assertSame(50000, $order->discount_amount);
        $this->assertSame(500000, $order->subtotal);
        $this->assertSame(15000, $order->shipping_cost);
        $this->assertSame(465000, $order->grand_total);

        Http::assertSent(function (Request $request) use ($order): bool {
            if ($request->url() !== 'https://midtrans.test/snap/v1/transactions') {
                return false;
            }

            $items = $request['item_details'];
            $itemTotal = array_sum(array_map(
                fn (array $item): int => $item['price'] * $item['quantity'],
                $items,
            ));
            $discount = collect($items)->firstWhere('id', 'DISCOUNT');

            return $request['transaction_details']['order_id'] === $order->id
                && $request['transaction_details']['gross_amount'] === $order->grand_total
                && $itemTotal === $order->grand_total
                && $discount === [
                    'id' => 'DISCOUNT',
                    'price' => -50000,
                    'quantity' => 1,
                    'name' => 'Diskon (SAVE10)',
                ];
        });
    }

    public function test_newsletter_subscriber_gets_ten_percent_on_first_order_only(): void
    {
        $this->fakeGateways();
        $user = User::factory()->create(['email' => 'alya@example.com']);
        $subscriber = NewsletterSubscriber::query()->create([
            'email' => $user->email,
            'user_id' => $user->id,
            'subscribed_at' => now(),
        ]);
        $product = Product::factory()->create(['price' => '200000.00', 'stock' => 5]);
        $this->actingAs($user)->post('/cart-items', $this->cartPayload($product));

        $this->get('/checkout')->assertOk()
            ->assertSee('data-newsletter-discount', false)
            ->assertSee('Newsletter First Order Discount (10%)')
            ->assertSee('−Rp 20.000');
        $this->post('/checkout', $this->checkoutPayload())->assertRedirect();

        $firstOrder = Order::query()->sole();
        $this->assertSame(200000, $firstOrder->subtotal);
        $this->assertSame(20000, $firstOrder->newsletter_discount_amount);
        $this->assertSame(195000, $firstOrder->grand_total);
        $this->assertNotNull($subscriber->refresh()->redeemed_at);
        $this->assertSame($firstOrder->id, $subscriber->redeemed_order_id);

        $product->update(['stock' => 5]);
        $this->actingAs($user)->post('/cart-items', $this->cartPayload($product));
        $this->get('/checkout')->assertOk()->assertDontSee('data-newsletter-discount', false);
        $this->post('/checkout', $this->checkoutPayload())->assertRedirect();

        $secondOrder = Order::query()->whereKeyNot($firstOrder->id)->sole();
        $this->assertSame(0, $secondOrder->newsletter_discount_amount);
        $this->assertSame(215000, $secondOrder->grand_total);
    }

    public function test_subscribing_after_an_existing_order_does_not_activate_first_order_discount(): void
    {
        $user = User::factory()->create(['email' => 'alya@example.com']);
        Order::factory()->create([
            'user_id' => $user->id,
            'customer_email' => $user->email,
            'payment_status' => PaymentStatus::Paid,
        ]);

        $this->actingAs($user)->postJson(route('newsletter.subscribe'), ['email' => ' ALYA@EXAMPLE.COM '])
            ->assertOk()->assertJsonPath('status', __('ui.flash.newsletter_already_subscribed'));
        $this->assertDatabaseHas('newsletter_subscribers', ['email' => 'alya@example.com', 'user_id' => $user->id]);
        $this->assertSame('alya@example.com', session('newsletter_email'));

        $product = Product::factory()->create(['price' => '200000.00', 'stock' => 2]);
        $this->post('/cart-items', $this->cartPayload($product));
        $this->get('/checkout')->assertOk()->assertDontSee('data-newsletter-discount', false);
    }

    public function test_first_order_discount_is_calculated_against_the_full_product_subtotal_and_combines_with_a_coupon(): void
    {
        $this->fakeGateways();
        $user = User::factory()->create(['email' => 'alya@example.com']);
        NewsletterSubscriber::query()->create([
            'email' => $user->email,
            'user_id' => $user->id,
            'subscribed_at' => now(),
        ]);
        $product = Product::factory()->create(['price' => '100000.00', 'stock' => 4]);
        $this->actingAs($user)->post('/cart-items', $this->cartPayload($product, 2));
        Coupon::query()->create([
            'code' => 'SAVE10',
            'discount_type' => 'percentage',
            'discount_percentage' => 10,
            'is_active' => true,
        ]);
        $this->postJson('/cart-coupon', ['code' => 'SAVE10'])->assertOk();

        $this->get('/checkout')->assertOk()
            ->assertSee('Newsletter First Order Discount (10%)')
            ->assertSee('data-order-discount="40000"', false)
            ->assertSee('−Rp 20.000')
            ->assertSee('Discount (SAVE10)')
            ->assertSee('data-newsletter-discount', false);
        $this->post('/checkout', $this->checkoutPayload())->assertRedirect();

        $order = Order::query()->sole();
        $this->assertSame(200000, $order->subtotal);
        $this->assertSame(40000, $order->discount_amount);
        $this->assertSame(20000, $order->newsletter_discount_amount);
        $this->assertSame(175000, $order->grand_total);
        Http::assertSent(fn (Request $request): bool => $request['transaction_details']['gross_amount'] === $order->grand_total
            && array_sum(array_map(fn (array $item): int => $item['price'] * $item['quantity'], $request['item_details'])) === $order->grand_total
            && str_contains(collect($request['item_details'])->firstWhere('id', 'DISCOUNT')['name'], 'Newsletter First Order Discount'));
    }

    public function test_failed_orders_do_not_disqualify_newsletter_first_order_discount(): void
    {
        $this->fakeGateways();
        $user = User::factory()->create(['email' => 'alya@example.com']);
        Order::factory()->create([
            'user_id' => $user->id,
            'customer_email' => $user->email,
            'payment_status' => PaymentStatus::Failed,
        ]);
        NewsletterSubscriber::query()->create([
            'email' => $user->email,
            'user_id' => $user->id,
            'subscribed_at' => now(),
        ]);
        $product = Product::factory()->create(['price' => '100000.00', 'stock' => 2]);
        $this->actingAs($user)->post('/cart-items', $this->cartPayload($product));

        $this->get('/checkout')->assertOk()->assertSee('Newsletter First Order Discount (10%)');
        $this->post('/checkout', $this->checkoutPayload())->assertRedirect();
        $this->assertSame(10000, Order::query()->where('newsletter_discount_amount', '>', 0)->sole()->newsletter_discount_amount);
    }

    public function test_newsletter_subscription_normalizes_deduplicates_and_attaches_during_registration(): void
    {
        $this->from(route('home'))->post(route('newsletter.subscribe'), ['email' => '  ALYA@EXAMPLE.COM  '])
            ->assertRedirect(route('home'))->assertSessionHas('newsletter_email', 'alya@example.com')
            ->assertSessionHas('newsletter_status', __('ui.flash.newsletter_discount_active'));
        $this->assertDatabaseHas('newsletter_subscribers', ['email' => 'alya@example.com', 'user_id' => null]);

        $this->postJson(route('newsletter.subscribe'), ['email' => 'alya@example.com'])->assertOk();
        $this->assertDatabaseCount('newsletter_subscribers', 1);

        $this->post('/register', [
            'name' => 'Alya Putri',
            'email' => 'alya@example.com',
            'password' => 'Password123!',
            'password_confirmation' => 'Password123!',
        ])->assertRedirect();
        $user = User::query()->where('email', 'alya@example.com')->sole();
        $this->assertSame($user->id, NewsletterSubscriber::query()->sole()->user_id);
    }

    public function test_session_newsletter_email_qualifies_a_signed_in_customer_at_checkout(): void
    {
        $this->fakeGateways();
        NewsletterSubscriber::query()->create(['email' => 'alya@example.com', 'subscribed_at' => now()]);
        $user = User::factory()->create(['email' => 'account@example.com']);
        $product = Product::factory()->create(['price' => '100000.00', 'stock' => 1]);
        $this->actingAs($user)->withSession(['newsletter_email' => 'alya@example.com'])
            ->post('/cart-items', $this->cartPayload($product));
        $this->withSession(['newsletter_email' => 'alya@example.com'])->post('/checkout', [
            ...$this->checkoutPayload(),
            'customer_email' => 'alya@example.com',
        ])->assertRedirect();
        $this->assertSame(10000, Order::query()->sole()->newsletter_discount_amount);
    }

    public function test_checkout_applies_a_fixed_coupon_and_snapshots_the_discount(): void
    {
        $this->fakeGateways();
        $this->actingAs(User::factory()->create());
        $product = Product::factory()->create(['price' => '200000.00', 'stock' => 3]);
        Coupon::query()->create([
            'code' => 'POTONG25',
            'discount_type' => 'fixed',
            'discount_percentage' => 0,
            'discount_amount' => 25000,
            'is_active' => true,
        ]);

        $this->post('/cart-items', $this->cartPayload($product));
        $this->postJson('/cart-coupon', ['code' => 'POTONG25'])->assertOk();
        $this->getJson('/cart-state')
            ->assertJsonPath('data.coupon.discount_label', 'Rp 25.000')
            ->assertJsonPath('data.discount', 2500000)
            ->assertJsonPath('data.total', 17500000);
        $this->post('/checkout', $this->checkoutPayload())->assertRedirect();

        $order = Order::query()->sole();
        Coupon::query()->where('code', 'POTONG25')->delete();
        $order = $order->fresh();
        $this->assertSame('POTONG25', $order->coupon_code);
        $this->assertSame(25000, $order->discount_amount);
        $this->assertSame(190000, $order->grand_total);
        Http::assertSent(fn (Request $request): bool => str_contains($request->url(), 'midtrans.test')
            && collect($request['item_details'])->contains(fn (array $item): bool => $item['id'] === 'DISCOUNT'
                && $item['price'] === -25000
                && $item['name'] === 'Diskon (POTONG25)'));
    }

    public function test_checkout_revalidates_coupon_expiry_and_minimum_order_amount(): void
    {
        $this->fakeGateways();
        $this->actingAs(User::factory()->create());
        $product = Product::factory()->create(['price' => '200000.00', 'stock' => 4]);
        $coupon = Coupon::query()->create([
            'code' => 'SAVE10',
            'discount_type' => 'percentage',
            'discount_percentage' => 10,
            'minimum_order_amount' => 100000,
            'is_active' => true,
        ]);
        $this->post('/cart-items', $this->cartPayload($product));
        $this->postJson('/cart-coupon', ['code' => 'SAVE10'])->assertOk();

        $coupon->update(['minimum_order_amount' => 300000]);
        $this->from('/checkout')->post('/checkout', $this->checkoutPayload())
            ->assertRedirect('/checkout')
            ->assertSessionHasErrors(['coupon']);
        $this->assertDatabaseCount('orders', 0);
        Http::assertNotSent(fn (Request $request): bool => str_contains($request->url(), 'midtrans.test'));

        $coupon->update(['minimum_order_amount' => 0, 'expires_at' => now()->subMinute()]);
        $this->from('/checkout')->post('/checkout', $this->checkoutPayload())
            ->assertRedirect('/checkout')
            ->assertSessionHasErrors(['coupon']);
        $this->assertDatabaseCount('orders', 0);

        $coupon->update(['expires_at' => null, 'is_active' => false]);
        $this->from('/checkout')->post('/checkout', $this->checkoutPayload())
            ->assertRedirect('/checkout')
            ->assertSessionHasErrors(['coupon']);
        $this->assertDatabaseCount('orders', 0);
    }

    public function test_checkout_only_carries_selected_items_and_leaves_unselected_in_cart(): void
    {
        $this->fakeGateways();
        $this->actingAs(User::factory()->create());
        $selectedProduct = Product::factory()->create(['price' => '200000.00', 'stock' => 5]);
        $skippedProduct = Product::factory()->create(['price' => '90000.00', 'stock' => 5]);

        $this->post('/cart-items', $this->cartPayload($selectedProduct, 1));
        $this->post('/cart-items', [
            'product_id' => $skippedProduct->id,
            'quantity' => 1,
            'size_type' => 'standard',
            'standard_size' => 'S',
        ]);

        $skipped = CartItem::query()->where('product_id', $skippedProduct->id)->sole();
        $this->patchJson("/cart-items/{$skipped->id}/selection", ['is_selected' => false])->assertOk();

        $response = $this->post('/checkout', $this->checkoutPayload());

        $order = Order::query()->sole();
        $response->assertRedirect(route('checkout.payment', $order));
        $this->assertSame(200000, $order->subtotal);
        $this->assertSame(1, $order->items()->count());
        $this->assertSame($selectedProduct->id, $order->items()->sole()->product_id);
        $this->assertSame(4, $selectedProduct->refresh()->stock);
        $this->assertSame(5, $skippedProduct->refresh()->stock);
        $this->assertDatabaseHas('cart_items', ['id' => $skipped->id, 'is_selected' => false]);
    }

    public function test_authenticated_checkout_records_the_user_without_a_guest_owner(): void
    {
        $this->fakeGateways();
        $user = User::factory()->create();
        $product = Product::factory()->create(['price' => '125000.00', 'stock' => 3]);
        $this->actingAs($user)->post('/cart-items', $this->cartPayload($product));

        $this->actingAs($user)->post('/checkout', $this->checkoutPayload())->assertRedirect();

        $order = Order::query()->sole();
        $this->assertSame($user->id, $order->user_id);
        $this->assertNull($order->guest_id);
        $this->assertSame(0, $user->cartItems()->count());
        $this->assertSame('Jl. Melati No. 7, RT 01/RW 02, 12950', $user->refresh()->address);
        $this->assertSame('31', $user->province_code);
    }

    public function test_stock_change_after_cart_creation_rejects_checkout_without_partial_writes(): void
    {
        $this->fakeGateways();
        $this->actingAs(User::factory()->create());
        $product = Product::factory()->create(['price' => '200000.00', 'stock' => 3]);
        $this->post('/cart-items', $this->cartPayload($product, 2));
        $product->update(['stock' => 1]);

        $this->from('/checkout')->post('/checkout', $this->checkoutPayload())
            ->assertRedirect('/checkout')
            ->assertSessionHasErrors(['cart']);

        $this->assertDatabaseCount('orders', 0);
        $this->assertDatabaseCount('order_items', 0);
        $this->assertDatabaseCount('cart_items', 1);
        $this->assertSame(1, $product->refresh()->stock);
        Http::assertNotSent(fn (Request $request): bool => str_contains($request->url(), 'midtrans.test'));
    }

    public function test_midtrans_failure_rolls_back_order_items_stock_and_cart_deletion(): void
    {
        $this->fakeGateways(failPayment: true);
        $this->actingAs(User::factory()->create());
        $product = Product::factory()->create(['price' => '200000.00', 'stock' => 3]);
        $this->post('/cart-items', $this->cartPayload($product, 2));
        $this->withoutExceptionHandling();

        try {
            $this->post('/checkout', $this->checkoutPayload());
            $this->fail('Midtrans failure should bubble as an HTTP client exception.');
        } catch (RequestException) {
            // Expected: the surrounding database transaction must roll back.
        }

        $this->assertDatabaseCount('orders', 0);
        $this->assertDatabaseCount('order_items', 0);
        $this->assertDatabaseCount('cart_items', 1);
        $this->assertSame(3, $product->refresh()->stock);
    }

    public function test_checkout_rejects_an_inconsistent_region_hierarchy(): void
    {
        $this->actingAs(User::factory()->create());

        $this->from('/checkout')->post('/checkout', [
            ...$this->checkoutPayload(),
            'province_code' => '31',
            'province_name' => 'DKI Jakarta',
            'regency_code' => '32.01',
            'district_code' => '32.01.01',
            'village_code' => '32.01.01.2001',
        ])->assertRedirect('/checkout')
            ->assertSessionHasErrors(['regency_code']);

        $this->from('/checkout')->post('/checkout', [
            ...$this->checkoutPayload(),
            'province_name' => 'Jawa Barat',
        ])->assertRedirect('/checkout')
            ->assertSessionHasErrors(['province_name']);

        $this->assertDatabaseCount('orders', 0);
    }

    public function test_payment_page_is_visible_only_to_the_order_owner(): void
    {
        $guestId = 'legacy-guest-session';
        $order = Order::factory()->create(['guest_id' => $guestId]);

        $this->withSession(['cart.guest_id' => $guestId])
            ->get(route('checkout.payment', $order))
            ->assertOk()
            ->assertSee($order->id);
        $this->withSession(['cart.guest_id' => 'different-browser'])
            ->get(route('checkout.payment', $order))
            ->assertNotFound();
    }

    public function test_authenticated_payment_page_is_hidden_from_other_users_and_guests(): void
    {
        $this->fakeGateways();
        $owner = User::factory()->create();
        $intruder = User::factory()->create();
        $product = Product::factory()->create(['stock' => 2]);
        $this->actingAs($owner)->post('/cart-items', $this->cartPayload($product));
        $this->actingAs($owner)->post('/checkout', $this->checkoutPayload());
        $order = Order::query()->sole();

        $this->actingAs($owner)->get(route('checkout.payment', $order))->assertOk();
        $this->actingAs($intruder)->get(route('checkout.payment', $order))->assertNotFound();
        $this->app['auth']->forgetGuards();
        $this->get(route('checkout.payment', $order))->assertNotFound();
    }

    public function test_order_and_item_snapshots_survive_customer_and_product_deletion(): void
    {
        $this->fakeGateways();
        $user = User::factory()->create();
        $product = Product::factory()->create(['name' => 'Permanent Memory', 'stock' => 2]);
        $this->actingAs($user)->post('/cart-items', $this->cartPayload($product));
        $this->actingAs($user)->post('/checkout', $this->checkoutPayload());
        $order = Order::query()->sole();

        $user->delete();
        $product->delete();

        $this->assertDatabaseHas('orders', ['id' => $order->id, 'user_id' => null]);
        $this->assertDatabaseHas('order_items', [
            'order_id' => $order->id,
            'product_id' => null,
            'product_name' => 'Permanent Memory',
        ]);
    }

    /** @return array<string, int|string> */
    private function cartPayload(Product $product, int $quantity = 1): array
    {
        return [
            'product_id' => $product->id,
            'quantity' => $quantity,
            'size_type' => 'standard',
            'standard_size' => 'M',
        ];
    }

    /** @return array<string, string> */
    private function checkoutPayload(): array
    {
        return [
            'customer_name' => 'Alya Putri',
            'customer_email' => 'alya@example.com',
            'customer_phone' => '081234567890',
            'shipping_address' => 'Jl. Melati No. 7, RT 01/RW 02, 12950',
            'order_notes' => 'Please pack the adhesive tabs separately.',
            'province_code' => '31',
            'province_name' => 'DKI Jakarta',
            'regency_code' => '31.74',
            'regency_name' => 'Kota Administrasi Jakarta Selatan',
            'district_code' => '31.74.09',
            'district_name' => 'Setiabudi',
            'village_code' => '31.74.09.1002',
            'village_name' => 'Kuningan Barat',
        ];
    }

    private function fakeGateways(bool $failPayment = false): void
    {
        Http::fake(function (Request $request) use ($failPayment) {
            if ($request->url() === 'https://midtrans.test/snap/v1/transactions') {
                return $failPayment
                    ? Http::response(['error_messages' => ['Gateway unavailable']], 503)
                    : Http::response(['token' => 'snap-token-for-order', 'redirect_url' => 'https://midtrans.test/pay']);
            }

            return Http::response(['message' => 'Unexpected request'], 500);
        });
    }
}
