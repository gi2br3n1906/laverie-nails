<?php

declare(strict_types=1);

namespace Tests\Feature\Frontend;

use App\Models\Category;
use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class SeoDiscoveryTest extends TestCase
{
    use RefreshDatabase;

    public function test_sitemap_is_valid_xml_and_contains_public_categories_and_active_products(): void
    {
        $category = Category::factory()->create(['name' => 'Ethereal', 'slug' => 'ethereal']);
        $product = Product::factory()->for($category)->create(['name' => 'SEO Pearl Set']);
        Product::factory()->inactive()->create(['name' => 'SEO Hidden']);

        $response = $this->get(route('seo.sitemap'))->assertOk()
            ->assertHeader('Content-Type', 'application/xml; charset=UTF-8');

        $xml = simplexml_load_string($response->getContent());
        $this->assertNotFalse($xml);
        $locations = array_map('strval', $xml->xpath('//*[local-name()="loc"]'));
        $this->assertContains(route('products.index', ['category' => $category->slug]), $locations);
        $this->assertContains(route('storefront.products.show', $product), $locations);
        $this->assertNotContains(route('storefront.products.show', Product::query()->where('name', 'SEO Hidden')->first()), $locations);
    }

    public function test_llms_file_contains_categories_and_active_products_and_is_invalidated(): void
    {
        $category = Category::factory()->create(['name' => 'Romantic', 'slug' => 'romantic']);
        $product = Product::factory()->for($category)->create(['name' => 'SEO Romantic Set', 'description' => 'A soft romantic set.']);

        $this->get(route('seo.llms'))->assertOk()
            ->assertHeader('Content-Type', 'text/plain; charset=utf-8')
            ->assertSee($category->name)
            ->assertSee($product->name)
            ->assertSee('IDR');

        Cache::shouldReceive('forget')->with('seo.llms')->once();
        Cache::shouldReceive('forget')->with('seo.sitemap')->once();
        $category->update(['name' => 'Updated Romantic']);
    }

    public function test_robots_file_and_product_page_include_crawler_directives_and_schema(): void
    {
        $category = Category::factory()->create();
        $product = Product::factory()->for($category)->create(['name' => 'Structured Product']);

        $robots = file_get_contents(public_path('robots.txt'));
        $this->assertIsString($robots);
        $this->assertStringContainsString('User-agent: Google-Extended', $robots);
        $this->assertStringContainsString('User-agent: OAI-SearchBot', $robots);
        $this->assertStringContainsString('Disallow: /checkout', $robots);
        $this->assertStringContainsString('Sitemap: https://laverie.web.id/sitemap.xml', $robots);

        $this->get(route('storefront.products.show', $product))->assertOk()
            ->assertSee('application/ld+json', false)
            ->assertSee('"@type":"Product"', false)
            ->assertSee('"priceCurrency":"IDR"', false)
            ->assertSee('"brand":{"@type":"Brand","name":"Laverie Nails"}', false)
            ->assertSee('rel="canonical"', false)
            ->assertSee('property="og:title"', false);
    }
}
