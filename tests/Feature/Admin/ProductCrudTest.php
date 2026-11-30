<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Enums\UserRole;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\User;
use App\Services\ProductImageOptimizer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ProductCrudTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_admin_can_manage_products(): void
    {
        $this->get('/admin/products')->assertRedirect(route('login'));
        $this->actingAs(User::factory()->create())->get('/admin/products')->assertForbidden();
        $this->actingAs($this->admin())->get('/admin/products')->assertOk()->assertSee('Kelola Produk');
    }

    public function test_admin_can_create_product_with_multiple_ordered_images_and_a_primary_image(): void
    {
        Storage::fake('public');
        $category = Category::factory()->create();

        $this->actingAs($this->admin())->post('/admin/products', [
            'category_id' => $category->id,
            'name' => 'Pearl Muse',
            'description' => 'Hand-painted pearl press-on nails.',
            'price' => '175000.00',
            'stock' => 12,
            'available_sizes' => ['XS', 'M'],
            'available_lengths' => ['Short', 'Long'],
            'is_active' => '1',
            'images' => [
                UploadedFile::fake()->image('front.jpg'),
                UploadedFile::fake()->image('detail.png'),
            ],
            'new_primary_image_index' => 1,
        ])->assertRedirect(route('admin.products.index'));

        $product = Product::query()->sole();
        $images = $product->images()->orderBy('sequence')->get();
        $this->assertSame('pearl-muse', $product->slug);
        $this->assertSame(['XS', 'M'], $product->available_sizes);
        $this->assertSame(['Short', 'Long'], $product->available_lengths);
        $this->assertCount(2, $images);
        $this->assertFalse($images[0]->is_primary);
        $this->assertTrue($images[1]->is_primary);
        $images->each(fn (ProductImage $image) => Storage::disk('public')->assertExists($image->image_path));
    }

    public function test_product_validation_rejects_invalid_business_and_image_data(): void
    {
        Storage::fake('public');

        $this->actingAs($this->admin())->post('/admin/products', [
            'category_id' => 999,
            'name' => '',
            'description' => '',
            'price' => -1,
            'stock' => -1,
            'images' => [UploadedFile::fake()->create('manual.pdf', 50, 'application/pdf')],
        ])->assertSessionHasErrors(['category_id', 'name', 'description', 'price', 'stock', 'images.0']);

        $this->assertDatabaseCount('products', 0);
    }

    public function test_invalid_product_image_and_variant_entries_render_errors_after_redirect(): void
    {
        $createUrl = route('admin.products.create');

        $this->actingAs($this->admin())->from($createUrl)->followingRedirects()->post('/admin/products', [
            'category_id' => Category::factory()->create()->id,
            'name' => 'Pearl Muse',
            'description' => 'A pearl set.',
            'price' => '175000.00',
            'available_sizes' => ['XL'],
            'available_lengths' => ['Extra Long'],
            'images' => [UploadedFile::fake()->create('manual.pdf', 50, 'application/pdf')],
        ])->assertOk()
            ->assertViewIs('admin.products.create')
            ->assertSee('Maksimal 8 gambar per upload, masing-masing 20 MB.')
            ->assertSee('The images.0 field must be an image.')
            ->assertSee('The selected available_sizes.0 is invalid.')
            ->assertSee('The selected available_lengths.0 is invalid.');

        $this->assertDatabaseCount('products', 0);
    }

    public function test_creating_and_updating_products_enforces_the_20_mb_limit_per_image(): void
    {
        Storage::fake('public');
        $product = Product::factory()->create();
        $payload = [
            'category_id' => $product->category_id,
            'name' => 'Pearl Muse',
            'description' => 'A pearl set.',
            'price' => '175000.00',
            'stock' => 0,
        ];
        $this->actingAs($this->admin());

        foreach ([['POST', '/admin/products'], ['PUT', route('admin.products.update', $product)]] as [$method, $url]) {
            $this->json($method, $url, $payload + [
                'images' => [UploadedFile::fake()->image('front.jpg')->size(20481)],
            ])->assertUnprocessable()->assertJsonValidationErrors('images.0');

            $this->call($method, $url, $payload + [
                'images' => [UploadedFile::fake()->image('front.jpg')->size(20480)],
            ])->assertRedirect(route('admin.products.index'))->assertSessionHasNoErrors();

            $payload['name'] = 'Updated Pearl Muse';
        }

        $this->assertDatabaseCount('product_images', 2);
    }

    public function test_admin_upload_resizes_and_compresses_a_large_jpeg_to_webp(): void
    {
        $this->requireWebpSupport();
        $disk = Storage::fake('public');
        $image = UploadedFile::fake()->image('front.jpg', 3000, 2250);

        $this->actingAs($this->admin())->post(route('admin.products.store'), [
            'category_id' => Category::factory()->create()->id,
            'name' => 'Pearl Muse',
            'description' => 'A pearl set.',
            'price' => '175000.00',
            'images' => [$image],
        ])->assertRedirect(route('admin.products.index'))->assertSessionHasNoErrors();

        $path = ProductImage::query()->sole()->image_path;
        $this->assertStringEndsWith('.webp', $path);
        $disk->assertExists($path);
        $this->assertSame([1600, 1200, IMAGETYPE_WEBP], array_slice(getimagesize($disk->path($path)), 0, 3));
        $this->assertLessThan($image->getSize() / 2, $disk->size($path));
    }

    public function test_admin_update_keeps_png_transparency_when_resizing_to_webp(): void
    {
        $this->requireWebpSupport();
        $disk = Storage::fake('public');
        $product = Product::factory()->create();
        $image = UploadedFile::fake()->image('detail.png', 1200, 2400);
        $png = imagecreatetruecolor(1200, 2400);
        imagealphablending($png, false);
        imagesavealpha($png, true);
        imagefill($png, 0, 0, imagecolorallocatealpha($png, 0, 0, 0, 127));
        imagefilledrectangle($png, 300, 600, 900, 1800, imagecolorallocate($png, 120, 60, 90));
        imagepng($png, $image->getPathname());

        $this->actingAs($this->admin())->put(route('admin.products.update', $product), [
            'category_id' => $product->category_id,
            'name' => $product->name,
            'description' => $product->description,
            'price' => $product->price,
            'stock' => $product->stock,
            'images' => [$image],
            'new_primary_image_index' => 0,
        ])->assertRedirect(route('admin.products.index'))->assertSessionHasNoErrors();

        $stored = $product->images()->sole();
        $this->assertTrue($stored->is_primary);
        $this->assertStringEndsWith('.webp', $stored->image_path);
        $webp = imagecreatefromwebp($disk->path($stored->image_path));
        $this->assertSame([800, 1600], [imagesx($webp), imagesy($webp)]);
        $this->assertSame(127, imagecolorsforindex($webp, imagecolorat($webp, 0, 0))['alpha']);
        $this->assertSame(0, imagecolorsforindex($webp, imagecolorat($webp, 400, 800))['alpha']);
    }

    public function test_admin_upload_keeps_the_original_when_optimization_is_unavailable(): void
    {
        $disk = Storage::fake('public');
        $image = UploadedFile::fake()->image('front.jpg');
        $this->mock(ProductImageOptimizer::class)->shouldReceive('webp')->once()->andReturnNull();

        $this->actingAs($this->admin())->post(route('admin.products.store'), [
            'category_id' => Category::factory()->create()->id,
            'name' => 'Pearl Muse',
            'description' => 'A pearl set.',
            'price' => '175000.00',
            'images' => [$image],
        ])->assertRedirect(route('admin.products.index'))->assertSessionHasNoErrors();

        $path = ProductImage::query()->sole()->image_path;
        $this->assertSame('products/'.$image->hashName(), $path);
        $this->assertSame(file_get_contents($image->getPathname()), $disk->get($path));
    }

    public function test_admin_can_create_product_with_a_duplicate_name_and_an_image_without_stock_or_status(): void
    {
        $disk = Storage::fake('public');
        $existing = Product::factory()->create(['name' => 'Pearl Muse', 'slug' => 'pearl-muse']);
        $this->assertFalse($disk->directoryExists('products'));

        $this->actingAs($this->admin())->post(route('admin.products.store'), [
            'category_id' => $existing->category_id,
            'name' => 'Pearl Muse',
            'description' => 'A second pearl set.',
            'price' => '175000.00',
            'images' => [UploadedFile::fake()->image('front.jpg')],
        ])->assertRedirect(route('admin.products.index'))->assertSessionHasNoErrors();

        $product = Product::query()->where('slug', 'pearl-muse-2')->sole();
        $this->assertSame(0, $product->stock);
        $this->assertFalse($product->is_active);
        $image = $product->images()->sole();
        $this->assertTrue($image->is_primary);
        $disk->assertExists($image->image_path);

        $this->put(route('admin.products.update', $product), [
            'category_id' => $product->category_id,
            'name' => $product->name,
            'description' => $product->description,
            'price' => $product->price,
            'stock' => $product->stock,
        ])->assertRedirect(route('admin.products.index'))->assertSessionHasNoErrors();
        $this->assertSame('pearl-muse-2', $product->refresh()->slug);
    }

    public function test_product_upload_directory_failure_returns_a_validation_error(): void
    {
        $disk = Storage::fake('public');
        $disk->put('products', 'file blocking the upload directory');
        $payload = [
            'category_id' => Category::factory()->create()->id,
            'name' => 'Pearl Muse',
            'description' => 'A pearl set.',
            'price' => '175000.00',
            'images' => [UploadedFile::fake()->image('front.jpg')],
        ];

        $this->actingAs($this->admin())->post(route('admin.products.store'), $payload, ['Accept' => 'application/json'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('images');

        $this->from(route('admin.products.create'))->post(route('admin.products.store'), $payload)
            ->assertRedirect(route('admin.products.create'))
            ->assertSessionHasErrors('images');
        $this->get(route('admin.products.create'))->assertOk()->assertSee('Folder gambar produk tidak dapat dibuat.');

        $this->assertDatabaseCount('products', 0);
        $this->assertDatabaseCount('product_images', 0);
    }

    public function test_a_single_file_instead_of_an_image_array_returns_validation_errors(): void
    {
        $this->actingAs($this->admin())->post(route('admin.products.store'), [
            'category_id' => Category::factory()->create()->id,
            'name' => 'Pearl Muse',
            'description' => 'A pearl set.',
            'price' => '175000.00',
            'images' => UploadedFile::fake()->image('front.jpg'),
            'new_primary_image_index' => 0,
        ], ['Accept' => 'application/json'])->assertUnprocessable()->assertJsonValidationErrors('images');

        $this->assertDatabaseCount('products', 0);
    }

    public function test_failed_image_write_cleans_up_earlier_uploads(): void
    {
        $disk = Storage::fake('public');
        $first = UploadedFile::fake()->image('front.jpg');
        $second = UploadedFile::fake()->image('detail.jpg');
        $disk->makeDirectory('products/'.$second->hashName());
        $disk->makeDirectory('products/'.pathinfo($second->hashName(), PATHINFO_FILENAME).'.webp');

        $this->actingAs($this->admin())->post(route('admin.products.store'), [
            'category_id' => Category::factory()->create()->id,
            'name' => 'Pearl Muse',
            'description' => 'A pearl set.',
            'price' => '175000.00',
            'images' => [$first, $second],
        ], ['Accept' => 'application/json'])->assertUnprocessable()->assertJsonValidationErrors('images');

        $disk->assertMissing('products/'.$first->hashName());
        $disk->assertMissing('products/'.pathinfo($first->hashName(), PATHINFO_FILENAME).'.webp');
        $this->assertDatabaseCount('products', 0);
        $this->assertDatabaseCount('product_images', 0);
    }

    public function test_admin_can_update_product_and_select_an_existing_primary_image(): void
    {
        Storage::fake('public');
        $product = Product::factory()->create(['is_active' => true]);
        $first = ProductImage::factory()->for($product)->primary()->create(['sequence' => 0]);
        $second = ProductImage::factory()->for($product)->create(['sequence' => 1]);

        $this->actingAs($this->admin())->put('/admin/products/'.$product->id, [
            'category_id' => $product->category_id,
            'name' => 'Updated Product',
            'description' => 'Updated description.',
            'price' => '190000',
            'stock' => 4,
            'available_sizes' => ['S', 'L'],
            'primary_image_id' => $second->id,
        ])->assertRedirect(route('admin.products.index'));

        $this->assertFalse($product->refresh()->is_active);
        $this->assertSame('updated-product', $product->slug);
        $this->assertSame(['S', 'L'], $product->available_sizes);
        $this->assertFalse($first->refresh()->is_primary);
        $this->assertTrue($second->refresh()->is_primary);
    }

    public function test_product_form_exposes_canonical_available_size_checkboxes(): void
    {
        Category::factory()->create();

        $content = $this->actingAs($this->admin())->get(route('admin.products.create'))
            ->assertOk()
            ->getContent();

        foreach (['XS', 'S', 'M', 'L'] as $size) {
            $this->assertStringContainsString('name="available_sizes[]"', $content);
            $this->assertStringContainsString('value="'.$size.'"', $content);
        }
    }

    public function test_admin_can_delete_one_image_and_primary_falls_back_to_the_first_remaining_image(): void
    {
        Storage::fake('public');
        $product = Product::factory()->create();
        Storage::disk('public')->put('products/primary.jpg', 'primary');
        Storage::disk('public')->put('products/remaining.jpg', 'remaining');
        $primary = ProductImage::factory()->for($product)->primary()->create(['image_path' => 'products/primary.jpg', 'sequence' => 0]);
        $remaining = ProductImage::factory()->for($product)->create(['image_path' => 'products/remaining.jpg', 'sequence' => 1]);

        $this->actingAs($this->admin())->delete('/admin/products/'.$product->id.'/images/'.$primary->id)
            ->assertRedirect(route('admin.products.edit', $product));

        Storage::disk('public')->assertMissing('products/primary.jpg');
        Storage::disk('public')->assertExists('products/remaining.jpg');
        $this->assertTrue($remaining->refresh()->is_primary);
    }

    public function test_deleting_product_removes_all_database_images_and_files(): void
    {
        Storage::fake('public');
        $product = Product::factory()->create();
        Storage::disk('public')->put('products/one.jpg', 'one');
        Storage::disk('public')->put('products/two.jpg', 'two');
        ProductImage::factory()->for($product)->primary()->create(['image_path' => 'products/one.jpg']);
        ProductImage::factory()->for($product)->create(['image_path' => 'products/two.jpg']);

        $this->actingAs($this->admin())->delete('/admin/products/'.$product->id)
            ->assertRedirect(route('admin.products.index'));

        $this->assertModelMissing($product);
        $this->assertDatabaseCount('product_images', 0);
        Storage::disk('public')->assertMissing(['products/one.jpg', 'products/two.jpg']);
    }

    private function requireWebpSupport(): void
    {
        if (! function_exists('imagewebp') || ! (gd_info()['WebP Support'] ?? false)) {
            $this->markTestSkipped('GD WebP support is required.');
        }
    }

    private function admin(): User
    {
        return User::factory()->withRole(UserRole::Admin)->create();
    }
}
