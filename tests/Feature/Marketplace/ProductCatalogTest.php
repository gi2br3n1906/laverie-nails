<?php

declare(strict_types=1);

namespace Tests\Feature\Marketplace;

use App\Models\Category;
use App\Models\Product;
use Database\Seeders\SizeStandardSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProductCatalogTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_marketplace_exposes_only_active_laverie_catalogs(): void
    {
        Product::factory()->create(['name' => 'PUBLIC-LAVERIE-CATALOG']);
        Product::factory()->inactive()->create(['name' => 'INACTIVE-CATALOG']);

        $this->get(route('products.index'))
            ->assertOk()
            ->assertSee('Our Collection')
            ->assertSee('Handpainted press on nails designed to match every mood, occasion, and style')
            ->assertSee('>All Styles</a>', false)
            ->assertDontSee('Official Laverie collection')
            ->assertDontSee('Koleksi Press-On Nails')
            ->assertSee('PUBLIC-LAVERIE-CATALOG')
            ->assertSee('data-product-catalog-grid', false)
            ->assertSee('grid-cols-2 gap-3 sm:gap-5 md:grid-cols-3 lg:grid-cols-4', false)
            ->assertSee('text-[0.5rem] leading-none tracking-normal', false)
            ->assertDontSee('INACTIVE-CATALOG');
    }

    public function test_size_query_filters_exactly_to_the_requested_canonical_size(): void
    {
        Product::factory()->create(['name' => 'SIZE-M', 'available_sizes' => ['M', 'L']]);
        Product::factory()->create(['name' => 'SIZE-S', 'available_sizes' => ['S']]);

        $this->get(route('products.index', ['size' => 'M']))
            ->assertOk()
            ->assertSee('SIZE-M')
            ->assertDontSee('SIZE-S');

        $this->get(route('products.index', ['size' => 'XL']))
            ->assertUnprocessable();
    }

    public function test_shop_all_lists_main_products_and_uses_available_sizes_for_recommendations(): void
    {
        $matching = Product::factory()->create(['name' => 'SHOP-ALL-M', 'available_sizes' => ['M']]);
        Product::factory()->create(['name' => 'SHOP-ALL-HIDDEN', 'available_sizes' => ['S'], 'is_active' => false]);

        $this->get(route('products.index', ['size' => 'M']))
            ->assertOk()
            ->assertSee('SHOP-ALL-M')
            ->assertDontSee('SHOP-ALL-HIDDEN')
            ->assertSee(route('storefront.products.show', $matching), false);
    }

    public function test_search_query_filters_products_by_name_or_description(): void
    {
        Product::factory()->create([
            'name' => 'Lover Matte Classic',
            'description' => 'soft pink with subtle sheen',
        ]);
        Product::factory()->create([
            'name' => 'Moon White',
            'description' => 'a perfect match for office vibes',
        ]);

        $this->get(route('products.index', ['search' => 'Lover']))
            ->assertOk()
            ->assertSee('Lover Matte Classic')
            ->assertDontSee('Moon White');

        $this->get(route('products.index', ['search' => 'office']))
            ->assertOk()
            ->assertSee('Moon White')
            ->assertDontSee('Lover Matte Classic');
    }

    public function test_can_filter_products_by_category_and_size_together(): void
    {
        $classy = Category::factory()->create(['name' => 'Classy', 'slug' => 'classy']);
        $minimal = Category::factory()->create(['name' => 'Minimal', 'slug' => 'minimal']);

        Product::factory()->create([
            'name' => 'CLASSY-SHORT',
            'category_id' => $classy->id,
            'available_sizes' => ['S'],
        ]);
        Product::factory()->create([
            'name' => 'CLASSY-LONG',
            'category_id' => $classy->id,
            'available_sizes' => ['M'],
        ]);
        Product::factory()->create([
            'name' => 'MINIMAL-S',
            'category_id' => $minimal->id,
            'available_sizes' => ['S'],
        ]);

        $this->get(route('products.index', ['category' => $classy->slug, 'size' => 'S']))
            ->assertOk()
            ->assertSee('CLASSY-SHORT')
            ->assertDontSee('CLASSY-LONG')
            ->assertDontSee('MINIMAL-S');
    }

    public function test_empty_or_special_character_search_queries_do_not_crash_filtering(): void
    {
        Product::factory()->create(['name' => 'SOFT SHINE']);

        $this->get(route('products.index', ['search' => '']))
            ->assertOk()
            ->assertSee('Our Collection');

        $this->get(route('products.index', ['search' => '%%%__']))
            ->assertOk()
            ->assertSee('Our Collection');
    }

    public function test_catalog_does_not_render_size_pills_but_size_query_still_filters(): void
    {
        Product::factory()->create(['name' => 'PILL-M', 'available_sizes' => ['M']]);
        Product::factory()->create(['name' => 'PILL-S', 'available_sizes' => ['S']]);

        // UI no longer exposes the size pill navigation...
        $this->get(route('products.index'))
            ->assertOk()
            ->assertSee('Filter Category')
            ->assertDontSee('aria-label="Filter ukuran"', false)
            ->assertDontSee('>Ukuran</p>', false);

        // ...but the backend still honours ?size= for recommendation links.
        $this->get(route('products.index', ['size' => 'M']))
            ->assertOk()
            ->assertSee('PILL-M')
            ->assertDontSee('PILL-S');
    }

    public function test_inactive_products_cannot_be_opened_directly(): void
    {
        $inactive = Product::factory()->inactive()->create();

        $this->get(route('storefront.products.show', $inactive))->assertNotFound();
    }

    public function test_product_page_defaults_to_standard_size(): void
    {
        $product = Product::factory()->create(['is_active' => true, 'stock' => 5]);

        $this->get(route('storefront.products.show', $product))
            ->assertOk()
            ->assertSee('value="standard" checked', false);
    }

    public function test_product_page_only_reveals_the_panel_for_the_selected_size_type(): void
    {
        $product = Product::factory()->create(['is_active' => true, 'stock' => 5]);

        $html = preg_replace('/\s+/', ' ', $this->get(route('storefront.products.show', $product))->assertOk()->getContent());

        $this->assertStringContainsString('data-size-panel="standard"', $html);
        $this->assertStringNotContainsString('data-size-panel="standard" hidden', $html);
        $this->assertStringContainsString('data-size-panel="custom" hidden', $html);
    }

    public function test_standard_measurement_result_links_to_matching_products_and_custom_keeps_whatsapp(): void
    {
        $this->seed(SizeStandardSeeder::class);

        $standard = $this->post(route('measurements.store'), [
            'right_hand_data' => $this->hand(16, 11.5, 13, 12, 9.5),
        ]);

        $standard
            ->assertOk()
            ->assertSee(route('products.index', ['size' => 'M']), false)
            ->assertSee('view M press on nails')
            ->assertDontSee('consult here');

        $custom = $this->post(route('measurements.store'), [
            'right_hand_data' => $this->hand(25, 25, 25, 25, 25),
        ]);

        $custom
            ->assertOk()
            ->assertSee('consult here')
            ->assertDontSee(route('products.index', ['size' => 'Custom']), false);
    }

    public function test_sizing_result_renders_up_to_four_matching_main_product_recommendations(): void
    {
        $this->seed(SizeStandardSeeder::class);
        Product::factory()->create(['name' => 'RESULT-MATCH', 'available_sizes' => ['M']]);
        Product::factory()->create(['name' => 'RESULT-NO-MATCH', 'available_sizes' => ['S']]);

        $this->post(route('measurements.store'), [
            'right_hand_data' => $this->hand(16, 11.5, 13, 12, 9.5),
        ])->assertOk()
            ->assertSee('Recommended for your size')
            ->assertSee('RESULT-MATCH')
            ->assertDontSee('RESULT-NO-MATCH');
    }

    public function test_product_page_shows_whatsapp_consultation_when_a_real_number_is_configured(): void
    {
        config(['laverie.contact.whatsapp_number' => '6281234567890']);

        $product = Product::factory()->create(['is_active' => true, 'stock' => 5]);

        $this->get(route('storefront.products.show', $product))
            ->assertOk()
            ->assertSee('Chat with a nailist on WhatsApp')
            ->assertSee('https://wa.me/6281234567890', false);
    }

    public function test_product_gallery_renders_clean_single_and_multi_image_markup(): void
    {
        $single = Product::factory()->create(['name' => 'SINGLE-GALLERY']);
        $single->images()->create(['image_path' => 'products/single.jpg', 'is_primary' => true, 'sequence' => 0]);
        $multiple = Product::factory()->create(['name' => 'MULTI-GALLERY']);
        $multiple->images()->createMany([
            ['image_path' => 'products/one.jpg', 'is_primary' => true, 'sequence' => 0],
            ['image_path' => 'products/two.jpg', 'is_primary' => false, 'sequence' => 1],
        ]);

        $this->get(route('storefront.products.show', $single))->assertOk()
            ->assertDontSee('data-product-gallery', false)
            ->assertDontSee('aria-label="Foto sebelumnya"', false);
        $this->get(route('storefront.products.show', $multiple))->assertOk()
            ->assertSee('data-product-gallery', false)
            ->assertSee('aria-label="Foto sebelumnya"', false)
            ->assertSee('aria-label="Thumbnail foto"', false)
            ->assertSee('snap-x snap-mandatory', false);
    }

    /** @return array{jempol: float, telunjuk: float, tengah: float, manis: float, kelingking: float} */
    private function hand(float $jempol, float $telunjuk, float $tengah, float $manis, float $kelingking): array
    {
        return compact('jempol', 'telunjuk', 'tengah', 'manis', 'kelingking');
    }
}
