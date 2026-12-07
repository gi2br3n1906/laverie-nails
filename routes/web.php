<?php

declare(strict_types=1);

use App\Http\Controllers\Admin\CategoryController;
use App\Http\Controllers\Admin\CouponController;
use App\Http\Controllers\Admin\CustomerController as AdminCustomerController;
use App\Http\Controllers\Admin\HeroBannerController;
use App\Http\Controllers\Admin\OrderController as AdminOrderController;
use App\Http\Controllers\Admin\ProductController as AdminProductController;
use App\Http\Controllers\Admin\SettingController as AdminSettingController;
use App\Http\Controllers\Admin\SizeStandardController;
use App\Http\Controllers\Auth\GoogleAuthController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\RegisterController;
use App\Http\Controllers\CartController;
use App\Http\Controllers\CatalogReviewController;
use App\Http\Controllers\CheckoutController;
use App\Http\Controllers\CustomerPortalController;
use App\Http\Controllers\HasilKlasifikasiController;
use App\Http\Controllers\HealthController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\InformationalPageController;
use App\Http\Controllers\LocaleController;
use App\Http\Controllers\MeasurementHistoryController;
use App\Http\Controllers\NewsletterController;
use App\Http\Controllers\OrderTrackingController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\RegionController;
use App\Http\Controllers\SeoController;
use App\Http\Controllers\StorefrontProductController;
use App\Models\Measurement;
use Illuminate\Support\Facades\Route;

Route::get('/', [HomeController::class, 'index'])->name('home');
Route::get('/locale/{locale}', LocaleController::class)->name('locale.switch');
Route::get('/healthz', HealthController::class)->name('healthz');
Route::post('/newsletter/subscribe', [NewsletterController::class, 'subscribe'])->middleware('throttle:10,1')->name('newsletter.subscribe');
Route::get('/readyz', HealthController::class)->name('readyz');
Route::get('/sitemap.xml', [SeoController::class, 'sitemap'])->name('seo.sitemap');
Route::get('/llms.txt', [SeoController::class, 'llms'])->name('seo.llms');

Route::get('/panduan', [InformationalPageController::class, 'guidance'])->name('guidance');
Route::view('/privacy', 'privacy')->name('privacy');
Route::get('/about', [InformationalPageController::class, 'about'])->name('about');
Route::get('/faq', [InformationalPageController::class, 'faq'])->name('faq');
Route::get('/shipping-policy', [InformationalPageController::class, 'shippingPolicy'])->name('shipping.policy');
Route::view('/input-data', 'measurements.create')->name('measurements.create');
Route::get('/produk', [ProductController::class, 'index'])->name('products.index');
Route::get('/koleksi/{product:slug}', [StorefrontProductController::class, 'show'])->name('storefront.products.show');
Route::get('/cart-state', [CartController::class, 'state'])->name('cart.state');
Route::post('/cart-items', [CartController::class, 'store'])->name('cart.store');
Route::patch('/cart-items/{cartItem}', [CartController::class, 'update'])->name('cart.update');
Route::patch('/cart-items/{cartItem}/selection', [CartController::class, 'selection'])->name('cart.selection');
Route::post('/cart-coupon', [CartController::class, 'applyCoupon'])->name('cart.coupon.apply');
Route::delete('/cart-coupon', [CartController::class, 'removeCoupon'])->name('cart.coupon.remove');
Route::delete('/cart-items/{cartItem}', [CartController::class, 'destroy'])->name('cart.destroy');
Route::get('/checkout', [CheckoutController::class, 'create'])->middleware('auth')->name('checkout.create');
Route::post('/checkout', [CheckoutController::class, 'store'])->middleware(['auth', 'throttle:20,1'])->name('checkout.store');
Route::get('/checkout/{order}/payment', [CheckoutController::class, 'payment'])->name('checkout.payment');
Route::get('/checkout/{order}/status', [CheckoutController::class, 'status'])
    ->middleware('throttle:30,1')
    ->name('checkout.status');
Route::get('/lacak-pesanan', [OrderTrackingController::class, 'create'])->name('orders.track.create');
Route::post('/lacak-pesanan', [OrderTrackingController::class, 'store'])->middleware('throttle:10,1')->name('orders.track.store');

Route::prefix('wilayah')->name('regions.')->middleware('throttle:120,1')->group(function (): void {
    Route::get('/provinces', [RegionController::class, 'provinces'])->name('provinces');
    Route::get('/regencies/{province}', [RegionController::class, 'regencies'])->name('regencies');
    Route::get('/districts/{regency}', [RegionController::class, 'districts'])->name('districts');
    Route::get('/villages/{district}', [RegionController::class, 'villages'])->name('villages');
});

Route::post('/hasil-klasifikasi', [HasilKlasifikasiController::class, 'store'])
    ->name('measurements.store');

Route::middleware('guest')->group(function (): void {
    Route::get('/register', [RegisterController::class, 'create'])->name('register');
    Route::post('/register', [RegisterController::class, 'store'])->middleware('throttle:6,1');

    Route::get('/login', [LoginController::class, 'create'])->name('login');
    Route::post('/login', [LoginController::class, 'store']);

    Route::get('/auth/google/redirect', [GoogleAuthController::class, 'redirect'])
        ->middleware('throttle:20,1')
        ->name('auth.google.redirect');
    Route::get('/auth/google/callback', [GoogleAuthController::class, 'callback'])
        ->middleware('throttle:20,1')
        ->name('auth.google.callback');
});

Route::middleware('auth')->group(function (): void {
    Route::post('/logout', [LoginController::class, 'destroy'])->name('logout');
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile/information', [ProfileController::class, 'updateInformation'])->name('profile.information.update');
    Route::put('/profile/password', [ProfileController::class, 'updatePassword'])->name('profile.password.update');
    Route::patch('/profile/address', [ProfileController::class, 'updateAddress'])->name('profile.address.update');
    Route::post('/koleksi/{product:slug}/ulasan', [CatalogReviewController::class, 'store'])->name('storefront.products.reviews.store');

    Route::prefix('riwayat')->name('history.')->group(function (): void {
        Route::get('/', [MeasurementHistoryController::class, 'index'])
            ->can('viewAny', Measurement::class)
            ->name('index');
        Route::get('/{measurement}', [MeasurementHistoryController::class, 'show'])
            ->can('view', 'measurement')
            ->name('show');
        Route::get('/{measurement}/print', [MeasurementHistoryController::class, 'print'])
            ->can('print', 'measurement')
            ->name('print');
        Route::delete('/{measurement}', [MeasurementHistoryController::class, 'destroy'])
            ->can('delete', 'measurement')
            ->name('destroy');
    });
});

Route::middleware(['auth', 'role:user'])->group(function (): void {
    Route::get('/dashboard/orders/{order}', [CustomerPortalController::class, 'show'])->name('dashboard.orders.show');
    Route::patch('/dashboard/measurements', [CustomerPortalController::class, 'updateMeasurements'])->name('dashboard.measurements.update');
});

Route::get('/dashboard', [CustomerPortalController::class, 'index'])->middleware('auth')->name('dashboard');

Route::redirect('/admin', '/admin/orders');

Route::prefix('admin')->name('admin.')->middleware(['cloudflare.admin.sso', 'role:admin'])->group(function (): void {
    Route::get('/dashboard', [HomeController::class, 'adminDashboard'])->name('dashboard');
    Route::resource('size-standards', SizeStandardController::class);

    Route::resource('banners', HeroBannerController::class)->except('show');
    Route::resource('categories', CategoryController::class)->except('show');
    Route::resource('coupons', CouponController::class)->except('show');
    Route::delete('products/{product}/images/{image}', [AdminProductController::class, 'destroyImage'])
        ->name('products.images.destroy');
    Route::resource('products', AdminProductController::class)->except('show');
    Route::resource('orders', AdminOrderController::class)->only(['index', 'show', 'update']);
    Route::resource('customers', AdminCustomerController::class)->only('index');

    Route::get('settings', [AdminSettingController::class, 'edit'])->name('settings.edit');
    Route::patch('settings', [AdminSettingController::class, 'update'])->name('settings.update');
});
