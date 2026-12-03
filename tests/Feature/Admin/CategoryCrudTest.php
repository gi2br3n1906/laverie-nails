<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Enums\UserRole;
use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CategoryCrudTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_admin_can_manage_categories(): void
    {
        $this->get('/admin/categories')->assertRedirect(route('login'));
        $this->actingAs(User::factory()->create())->get('/admin/categories')->assertForbidden();
        $this->actingAs($this->admin())->get('/admin/categories')->assertOk()->assertSee('Kelola Kategori');
    }

    public function test_admin_can_create_update_and_delete_a_category_with_generated_slug(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->post('/admin/categories', ['name' => 'Soft Glam'])
            ->assertRedirect(route('admin.categories.index'));

        $category = Category::query()->sole();
        $this->assertSame('soft-glam', $category->slug);

        $this->actingAs($admin)->put('/admin/categories/'.$category->id, ['name' => 'Modern Muse'])
            ->assertRedirect(route('admin.categories.index'));
        $this->assertSame('modern-muse', $category->refresh()->slug);

        $this->actingAs($admin)->delete('/admin/categories/'.$category->id)
            ->assertRedirect(route('admin.categories.index'));
        $this->assertModelMissing($category);
    }

    public function test_renaming_a_category_updates_both_shop_menus_and_resolves_slug_collisions(): void
    {
        $category = Category::factory()->create(['name' => 'Classy', 'slug' => 'classy']);
        Category::factory()->create(['name' => 'Existing style', 'slug' => 'ethereal']);
        $toolkit = Category::factory()->create(['name' => 'Toolkit', 'slug' => 'toolkit', 'show_in_style_showcase' => false]);
        $product = Product::factory()->for($category)->create(['name' => 'Pearl Set']);
        $oldUrl = route('products.index', ['category' => 'classy']);

        $this->get(route('home'))->assertOk()->assertSee($oldUrl, false);
        $this->actingAs($this->admin())->put(route('admin.categories.update', $category), ['name' => 'Ethereal'])
            ->assertRedirect(route('admin.categories.index'))->assertSessionHasNoErrors();

        $this->assertSame('ethereal-2', $category->refresh()->slug);
        $newUrl = route('products.index', ['category' => 'ethereal-2']);
        $html = $this->get(route('products.index'))->assertOk()->assertDontSee($oldUrl, false)->getContent();

        foreach (['navigation', 'footer'] as $location) {
            $this->assertSame(1, preg_match('/data-shop-category-links="'.$location.'">(.*?)<\/div>/s', $html, $menu));
            preg_match_all('/href="([^"]+)">([^<]+)<\/a>/', $menu[1], $links);
            $this->assertSame([
                route('home').'#pretty-picks',
                $newUrl,
                route('products.index', ['category' => 'ethereal']),
                route('products.index', ['category' => $toolkit->slug]),
            ], array_slice($links[1], 0, 4));
            $this->assertSame(['Pretty Picks', 'Ethereal', 'Existing style', 'Toolkit'], array_slice($links[2], 0, 4));
        }

        $this->get($newUrl)->assertOk()->assertSee($product->name);
        $this->get($oldUrl)->assertUnprocessable();
    }

    public function test_category_name_and_slug_must_be_unique(): void
    {
        Category::factory()->create(['name' => 'Classy', 'slug' => 'classy']);

        $this->actingAs($this->admin())->post('/admin/categories', ['name' => 'Classy'])
            ->assertSessionHasErrors('name');

        $this->assertDatabaseCount('categories', 1);
    }

    public function test_admin_can_upload_replace_and_remove_a_transparent_cover_used_on_the_homepage(): void
    {
        if (! function_exists('imagewebp') || ! (gd_info()['WebP Support'] ?? false)) {
            $this->markTestSkipped('GD WebP support is required.');
        }

        $disk = Storage::fake('public');
        $this->actingAs($this->admin());
        $this->get(route('admin.categories.create'))->assertOk()
            ->assertSee('enctype="multipart/form-data"', false)
            ->assertSee('accept="image/png,image/jpeg,image/webp"', false);

        $png = UploadedFile::fake()->image('classy.png', 1000, 500);
        $image = imagecreatetruecolor(1000, 500);
        imagealphablending($image, false);
        imagesavealpha($image, true);
        imagefill($image, 0, 0, imagecolorallocatealpha($image, 0, 0, 0, 127));
        imagefilledrectangle($image, 250, 125, 750, 375, imagecolorallocate($image, 140, 50, 80));
        imagepng($image, $png->getPathname());

        $this->post(route('admin.categories.store'), ['name' => 'Classy', 'cover_image' => $png])
            ->assertRedirect(route('admin.categories.index'))->assertSessionHasNoErrors();
        $category = Category::query()->sole();
        $original = $category->cover_image_path;
        $this->assertStringStartsWith('categories/', $original);
        $this->assertStringEndsWith('.webp', $original);
        $disk->assertExists($original);
        $this->assertCoverPixels($disk->path($original));

        Product::factory()->for($category)->create(['is_active' => true]);
        $originalSrc = 'src="'.$disk->url($original).'"';
        $this->get(route('home'))->assertOk()->assertSee($originalSrc, false)
            ->assertDontSee('src="'.asset('images/styles/classy.webp').'"', false);
        $this->get(route('admin.categories.index'))->assertOk()->assertSee($originalSrc, false);
        $this->get(route('admin.categories.edit', $category))->assertOk()
            ->assertSee('enctype="multipart/form-data"', false)
            ->assertSee($originalSrc, false)->assertSee('name="remove_cover_image"', false);

        $updateUrl = route('admin.categories.update', $category);
        $this->put($updateUrl, ['name' => 'Classy'])->assertSessionHasNoErrors();
        $this->assertSame($original, $category->refresh()->cover_image_path);

        $webp = UploadedFile::fake()->image('replacement.webp', 1000, 500);
        imagewebp($image, $webp->getPathname(), 85);
        $this->post($updateUrl, ['_method' => 'PUT', 'name' => 'Classy', 'cover_image' => $webp])
            ->assertRedirect(route('admin.categories.index'))->assertSessionHasNoErrors();
        $replacement = $category->refresh()->cover_image_path;
        $this->assertNotSame($original, $replacement);
        $this->assertStringEndsWith('.webp', $replacement);
        $disk->assertMissing($original)->assertExists($replacement);
        $this->assertCoverPixels($disk->path($replacement));
        $this->get(route('home'))->assertOk()->assertSee('src="'.$disk->url($replacement).'"', false)
            ->assertDontSee($originalSrc, false);

        $this->put($updateUrl, ['name' => 'Classy', 'remove_cover_image' => '1'])
            ->assertRedirect(route('admin.categories.index'))->assertSessionHasNoErrors();
        $this->assertNull($category->refresh()->cover_image_path);
        $disk->assertMissing($replacement);
        $this->get(route('home'))->assertOk()->assertSee('src="'.asset('images/styles/classy.webp').'"', false);
    }

    public function test_deleting_a_category_removes_its_uploaded_cover(): void
    {
        $disk = Storage::fake('public');
        $path = 'categories/cover.webp';
        $disk->put($path, 'cover');
        $category = Category::factory()->create(['cover_image_path' => $path]);

        $this->actingAs($this->admin())->delete(route('admin.categories.destroy', $category))
            ->assertRedirect(route('admin.categories.index'));

        $this->assertModelMissing($category);
        $disk->assertMissing($path);
    }

    public function test_cover_upload_rejects_invalid_types_and_files_over_10_mb(): void
    {
        $disk = Storage::fake('public');
        $this->actingAs($this->admin())->postJson(route('admin.categories.store'), [
            'name' => 'Soft Glam',
            'cover_image' => UploadedFile::fake()->create('document.pdf', 20, 'application/pdf'),
        ])->assertUnprocessable()->assertJsonValidationErrors('cover_image');

        $category = Category::factory()->create();
        $this->putJson(route('admin.categories.update', $category), [
            'name' => $category->name,
            'cover_image' => UploadedFile::fake()->image('cover.jpg')->size(10241),
        ])->assertUnprocessable()->assertJsonValidationErrors('cover_image');

        $this->assertSame([], $disk->allFiles('categories'));
        $this->assertNull($category->refresh()->cover_image_path);
    }

    private function assertCoverPixels(string $path): void
    {
        $this->assertSame([600, 300, IMAGETYPE_WEBP], array_slice(getimagesize($path), 0, 3));
        $image = imagecreatefromwebp($path);
        $this->assertSame(127, imagecolorsforindex($image, imagecolorat($image, 0, 0))['alpha']);
        $this->assertSame(0, imagecolorsforindex($image, imagecolorat($image, 300, 150))['alpha']);
    }

    private function admin(): User
    {
        return User::factory()->withRole(UserRole::Admin)->create();
    }
}
