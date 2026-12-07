<?php

declare(strict_types=1);

namespace Tests\Feature\Frontend;

use App\Models\CatalogReview;
use App\Models\Category;
use App\Models\HeroBanner;
use App\Models\Product;
use App\Models\ProductImage;
use App\Services\MarketplaceService;
use Database\Seeders\PresentationCatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class HomepageTest extends TestCase
{
    use RefreshDatabase;

    public function test_homepage_renders_premium_storefront_sections_in_sequence(): void
    {
        $product = Product::factory()->create();
        CatalogReview::factory()->for($product)->create([
            'comment' => 'The fit feels effortless and elegant.',
        ]);

        $response = $this->get(route('home'));

        $response->assertOk()
            ->assertSeeInOrder([
                'FIND YOUR PERFECT FIT ⭐',
                'Laverie Nails',
                'Nail It, Fit It, Wear It',
                'perfect fit, stunning nails',
                'OUR COLLECTION',
                'SIZING',
                'SALON QUALITY LOOKS',
                'ZERO NAIL DAMAGE',
                'REUSABLE',
                'AFFORDABLE',
                '100% HAND PAINTED',
                'Pretty Picks',
                'Shop by Style',
                'Our Collection',
                'Handpainted press on nails designed to match every mood, occasion, and style',
                'Speak to Us',
                'Real reviews from those who trust Laverie for salon quality nails at home',
            ])

            ->assertSee('images/hero-banner.png', false)
            ->assertSee('/images/hero-banner.png?v=', false)
            ->assertSee('data-overlay-navigation="true"', false)
            ->assertDontSee('data-homepage-navbar-contrast', false)
            ->assertSee('data-homepage-hero-indicators', false)
            ->assertSee('data-hero-carousel', false)
            ->assertSee('aria-roledescription="carousel"', false)
            ->assertSee('data-homepage-hero-ctas', false)
            ->assertSee('data-homepage-featured-sets', false)
            ->assertSee('data-homepage-size-grid', false)
            ->assertSee('Verified')
            ->assertSee('data-homepage-announcement', false)
            ->assertSee('data-homepage-navbar', false)
            ->assertSee('data-homepage-hero', false)
            ->assertDontSee('Featured Sets')
            ->assertDontSee('FIND YOUR SIGNATURE LOOK')
            ->assertDontSee('MADE FOR EVERY MOOD');

        $content = $response->getContent();
        preg_match('/<section[^>]*data-homepage-hero[^>]*>(.*?)<\/section>/s', $content, $heroMatch);

        $this->assertNotEmpty($heroMatch);
        $this->assertStringContainsString('items-end', $heroMatch[0]);
        $this->assertStringContainsString('text-white', $heroMatch[0]);
        $this->assertStringContainsString('drop-shadow-lg', $heroMatch[0]);
        $this->assertStringNotContainsString('from-[#0C1C39]/50', $heroMatch[0]);
        $this->assertStringNotContainsString('data-homepage-navbar-contrast', $heroMatch[0]);
        $this->assertStringContainsString('data-homepage-hero-indicators', $heroMatch[0]);
        $this->assertStringContainsString('data-homepage-hero-ctas', $heroMatch[0]);
        $this->assertSame(1, preg_match_all('/\sdata-hero-slide(?:\s|>)/', $heroMatch[0]));
        $this->assertSame(1, substr_count($heroMatch[0], 'data-hero-indicator='));
        $this->assertStringContainsString('aria-current="true"', $heroMatch[0]);
        $this->assertStringNotContainsString('bg-white/65', $heroMatch[0]);
        $this->assertStringContainsString('>OUR COLLECTION<', $heroMatch[0]);
        $this->assertStringContainsString('>SIZING<', $heroMatch[0]);
        $this->assertStringContainsString('font-script text-[2rem]', $heroMatch[0]);
        $this->assertStringContainsString('sm:text-6xl', $heroMatch[0]);
        $this->assertStringContainsString('aspect-[4/3]', $heroMatch[0]);
        $this->assertStringContainsString('sm:aspect-[16/10]', $heroMatch[0]);
        $this->assertStringNotContainsString('whitespace-nowrap', $heroMatch[0]);
        $this->assertStringContainsString('-mt-1 text-xs', $heroMatch[0]);
        $this->assertStringContainsString('sm:text-base', $heroMatch[0]);
        $this->assertStringContainsString(route('products.index'), $heroMatch[0]);
        $this->assertStringContainsString(route('measurements.create'), $heroMatch[0]);
        $this->assertSame(1, substr_count($content, '>SIZING<'));
        $this->assertStringContainsString(route('products.index', ['category' => $product->category->slug]), $content);
        $this->assertStringContainsString('tracking-wide', $content);
        $this->assertStringNotContainsString('Shop By Style', $content);
        $this->assertDoesNotMatchRegularExpression('/<section[^>]*class="[^"]*border-(?:t|y)[^"]*"[^>]*aria-labelledby="shape-heading"/', $content);
        $this->assertMatchesRegularExpression('/<section[^>]*class="[^"]*bg-\[#0C1C39\][^"]*text-white[^"]*"[^>]*data-homepage-benefits>/', $content);

        $carouselScript = file_get_contents(resource_path('js/hero-carousel.js'));
        $this->assertIsString($carouselScript);
        $this->assertStringContainsString("indicator.addEventListener('click'", $carouselScript);
        $this->assertStringContainsString('window.setInterval', $carouselScript);
        $this->assertStringContainsString('prefers-reduced-motion: reduce', $carouselScript);
    }

    public function test_homepage_mobile_carousels_return_to_original_desktop_grids(): void
    {
        Product::factory()->create();
        $content = $this->get(route('home'))->assertOk()->getContent();

        preg_match('/<div[^>]*data-homepage-size-grid[^>]*>/', $content, $prettyPicks);
        preg_match('/<div[^>]*class="[^"]*md:grid md:grid-cols-5[^"]*"[^>]*>/', $content, $styles);
        preg_match('/<section[^>]*aria-labelledby="reviews-heading"[^>]*>.*?(<div[^>]*md:grid md:grid-cols-3[^>]*>)/s', $content, $reviews);
        preg_match('/<div[^>]*class="[^"]*md:grid-cols-4 md:gap-x-6[^"]*"/', $content, $collection);

        $this->assertNotEmpty($prettyPicks);
        $this->assertNotEmpty($styles);
        $this->assertNotEmpty($reviews);
        $this->assertNotEmpty($collection);

        foreach ([$prettyPicks[0], $styles[0], $reviews[0]] as $scrollContainer) {
            $this->assertStringContainsString('flex', $scrollContainer);
            $this->assertStringContainsString('overflow-x-auto', $scrollContainer);
            $this->assertStringContainsString('snap-x snap-mandatory scroll-smooth gap-4', $scrollContainer);
            $this->assertStringContainsString('[&::-webkit-scrollbar]:hidden', $scrollContainer);
            $this->assertStringContainsString('md:overflow-visible', $scrollContainer);
        }

        $this->assertStringContainsString('w-[68%] shrink-0 snap-start', $content);
        $this->assertStringContainsString('w-[60%] shrink-0 snap-start', $content);
        $this->assertStringContainsString('sm:w-[42%]', $content);
        $this->assertStringContainsString('md:w-auto md:overflow-visible md:p-5', $content);
        $this->assertStringContainsString('w-[32%] shrink-0 snap-start', $content);
        $this->assertStringContainsString('md:grid-cols-5 md:gap-6', $styles[0]);
        $this->assertStringContainsString('md:grid-cols-3 md:gap-5', $reviews[0]);
        $this->assertStringContainsString('grid grid-cols-2 gap-x-4 gap-y-10 md:grid-cols-4 md:gap-x-6', $collection[0]);
        $this->assertStringContainsString('text-xs leading-relaxed', $content);
        $this->assertStringContainsString('sm:text-sm', $content);
        $this->assertStringContainsString('line-clamp-3', $content);
    }

    public function test_homepage_footer_contains_shop_brand_help_center_social_and_newsletter_content(): void
    {
        $this->get(route('home'))
            ->assertOk()
            ->assertSee('SHOP')
            ->assertSee('BRAND')
            ->assertSee('HELP CENTER')
            ->assertSee('data-global-footer-layout', false)
            ->assertSee('data-footer-top-row', false)
            ->assertSee('data-footer-bottom-row', false)
            ->assertSee('data-footer-section="shop"', false)
            ->assertSee('data-footer-section="brand"', false)
            ->assertSee('data-footer-section="help-center"', false)
            ->assertSee('data-footer-section="newsletter"', false)
            ->assertSee('Sizing')
            ->assertSee('Measurement guide')
            ->assertSee('Pretty Picks')
            ->assertSee('About Us')
            ->assertSee('NEWSLETTER')
            ->assertSee('Sign up to save measurement history and get 10% off for your first order.')
            ->assertSee('placeholder="sign up"', false)
            ->assertSee('action="'.route('newsletter.subscribe').'"', false)
            ->assertSee('name="email" type="email"', false)
            ->assertSee('required>', false)
            ->assertSee('aria-label="WhatsApp"', false)
            ->assertSee('data-social-icon="whatsapp"', false)
            ->assertSee('aria-label="Instagram"', false)
            ->assertSee('data-social-icon="instagram"', false)
            ->assertSee('aria-label="TikTok"', false)
            ->assertSee('data-social-icon="tiktok"', false)
            ->assertDontSee('>Discover<', false)
            ->assertDontSee('>Account<', false);

        $content = $this->get(route('home'))->getContent();
        preg_match('/<div[^>]*data-footer-bottom-row[^>]*>/', $content, $footerBottomRow);

        $this->assertNotEmpty($footerBottomRow);
        $this->assertStringNotContainsString('border-t', $footerBottomRow[0]);
    }

    public function test_homepage_displays_only_active_products_with_rating_and_price(): void
    {
        $active = Product::factory()->create([
            'name' => 'LAVERIE-ACTIVE-SET',
            'price' => '179000',
            'available_sizes' => ['M'],
        ]);
        Product::factory()->inactive()->create(['name' => 'LAVERIE-HIDDEN-SET']);
        CatalogReview::factory()->for($active)->create(['rating' => 5]);

        $this->get(route('home'))
            ->assertOk()
            ->assertSee('LAVERIE-ACTIVE-SET')
            ->assertSee('Rp 179.000')
            ->assertSee('5.0')
            ->assertDontSee('LAVERIE-HIDDEN-SET');
    }

    public function test_featured_sets_renders_five_square_centered_product_slots_without_duplicate_sizing_cta(): void
    {
        Product::factory()->count(5)->sequence(
            ['name' => 'Pure Angelic', 'price' => '160000'],
            ['name' => 'Blue Whisper', 'price' => '165000'],
            ['name' => 'Pearl Muse', 'price' => '170000'],
            ['name' => 'Soft Petal', 'price' => '175000'],
            ['name' => 'Midnight Dew', 'price' => '180000'],
        )->create();

        $content = $this->get(route('home'))->assertOk()->getContent();

        $this->assertSame(0, substr_count($content, 'data-homepage-size-product'));
        $this->assertStringContainsString('lg:grid-cols-5', $content);
        $this->assertStringContainsString('aspect-square', $content);
        $this->assertStringContainsString('text-center', $content);
        $this->assertStringContainsString('Pure Angelic', $content);
        $this->assertStringContainsString('Rp 160.000', $content);
        $this->assertStringContainsString('Pretty Picks', $content);
        $this->assertStringNotContainsString('data-homepage-find-size', $content);
        $this->assertSame(1, substr_count($content, '>SIZING<'));
    }

    public function test_homepage_has_no_inline_styles_and_keeps_json_ld_in_head(): void
    {
        $content = $this->get(route('home'))->assertOk()->getContent();

        $this->assertDoesNotMatchRegularExpression('/\sstyle\s*=/i', $content);
        $this->assertMatchesRegularExpression('/<script type="application\/ld\+json">.*?<\/script>/s', $content);
    }

    public function test_homepage_uses_only_active_database_banners_in_sequence_order(): void
    {
        Storage::fake('public');
        HeroBanner::factory()->create(['image_path' => 'banners/second.jpg', 'sequence' => 20]);
        HeroBanner::factory()->create(['image_path' => 'banners/first.jpg', 'sequence' => 10]);
        HeroBanner::factory()->create(['image_path' => 'banners/about.jpg', 'placement' => 'about_us', 'sequence' => 1]);
        HeroBanner::factory()->create(['image_path' => 'banners/faq.jpg', 'placement' => 'faq', 'sequence' => 2]);
        HeroBanner::factory()->inactive()->create(['image_path' => 'banners/hidden.jpg', 'sequence' => 1]);

        $this->get(route('home'))
            ->assertOk()
            ->assertSeeInOrder([
                Storage::disk('public')->url('banners/first.jpg'),
                Storage::disk('public')->url('banners/second.jpg'),
            ], false)
            ->assertDontSee('banners/hidden.jpg', false)
            ->assertDontSee('banners/about.jpg', false)
            ->assertDontSee('banners/faq.jpg', false)
            ->assertDontSee('/images/hero-banner.png?v=', false);
    }

    public function test_homepage_falls_back_to_the_static_banner_when_no_active_banner_exists(): void
    {
        HeroBanner::factory()->inactive()->create();

        $response = $this->get(route('home'))
            ->assertOk()
            ->assertSee('/images/hero-banner.png?v=', false);

        $this->assertSame(1, preg_match_all('/\sdata-hero-slide(?:\s|>)/', $response->getContent()));
        $this->assertSame(1, substr_count($response->getContent(), 'data-hero-indicator='));
    }

    public function test_shop_by_style_contains_all_style_categories_including_empty_and_inactive_categories(): void
    {
        $visible = Category::factory()->create(['name' => 'Editorial Classy']);
        Product::factory()->for($visible)->create();
        $inactiveOnly = Category::factory()->create(['name' => 'Hidden Coquette']);
        Product::factory()->for($inactiveOnly)->inactive()->create();
        Category::factory()->create(['name' => 'Empty Y2K']);

        $html = $this->get(route('home'))->assertOk()->getContent();
        $this->assertSame(1, preg_match('/<section[^>]*aria-labelledby="shape-heading".*?<\/section>/s', $html, $section));
        $this->assertStringContainsString('Editorial Classy', $section[0]);
        $this->assertStringNotContainsString('images/styles/'.$visible->slug.'.webp', $section[0]);
        $this->assertStringContainsString(route('products.index', ['category' => $visible->slug]), $section[0]);
        $this->assertStringContainsString('Hidden Coquette', $section[0]);
        $this->assertStringContainsString('Empty Y2K', $section[0]);
    }

    public function test_shop_by_style_does_not_render_categories_marked_as_non_style(): void
    {
        $toolkit = Category::factory()->create(['name' => 'Tools', 'slug' => 'tools', 'show_in_style_showcase' => false]);

        $html = $this->get(route('home'))->assertOk()->getContent();
        $this->assertSame(1, preg_match('/<section[^>]*aria-labelledby="shape-heading".*?<\/section>/s', $html, $section));
        $this->assertStringNotContainsString($toolkit->name, $section[0]);
    }

    public function test_shop_by_style_uses_first_available_product_photo_or_a_placeholder(): void
    {
        $disk = Storage::fake('public');
        $category = Category::factory()->create(['name' => 'Ethereal', 'slug' => 'ethereal']);
        Product::factory()->for($category)->create();
        Product::factory()->for($category)->create()->images()->create(['image_path' => 'products/missing.webp', 'sequence' => 0]);
        $product = Product::factory()->for($category)->create();
        $product->images()->create(['image_path' => 'products/ethereal.webp', 'sequence' => 0]);
        $disk->put('products/ethereal.webp', 'photo');
        $empty = Category::factory()->create(['name' => 'Futuristic', 'slug' => 'futuristic']);
        Product::factory()->for($empty)->create();

        $this->assertSame($disk->url('products/ethereal.webp'), $category->coverUrl());
        $this->assertNull($empty->coverUrl());
        $html = $this->get(route('home'))->assertOk()->getContent();
        $this->assertSame(1, preg_match('/<section[^>]*aria-labelledby="shape-heading".*?<\/section>/s', $html, $section));
        $this->assertStringContainsString('src="'.$disk->url('products/ethereal.webp').'"', $section[0]);
        $this->assertStringNotContainsString('products/missing.webp', $section[0]);
        $this->assertStringNotContainsString('images/styles/futuristic.webp', $section[0]);
        $this->assertStringContainsString('aria-hidden="true">F</span>', $section[0]);
    }

    public function test_shop_by_style_uses_transparent_local_webp_assets_and_places_labels_below_images(): void
    {
        $category = Category::factory()->create(['name' => 'Classy', 'slug' => 'classy']);
        Product::factory()->for($category)->create();
        $content = $this->get(route('home'))->assertOk()->getContent();
        preg_match('/<section[^>]*aria-labelledby="shape-heading".*?<\/section>/s', $content, $section);

        $this->assertNotEmpty($section);
        $this->assertStringContainsString('md:grid-cols-5', $section[0]);
        $this->assertStringContainsString('flex w-[32%] shrink-0 snap-start', $section[0]);
        $this->assertStringContainsString('h-28 w-full items-center justify-center bg-white sm:h-36 md:h-40', $section[0]);
        $this->assertStringContainsString('max-h-full w-auto object-contain transition-transform duration-200 group-hover:-translate-y-1', $section[0]);
        $this->assertStringContainsString('mt-3 text-center font-serif text-sm text-[#0C1C39] sm:text-base', $section[0]);
        $this->assertStringNotContainsString('rounded-full', $section[0]);
        $this->assertStringNotContainsString('object-cover', $section[0]);
        $this->assertStringContainsString('images/styles/classy.webp', $section[0]);
    }

    public function test_our_collection_uses_latest_active_products_and_supports_missing_image_fallback(): void
    {
        Storage::fake('public');
        $older = Product::factory()->create(['name' => 'Editorial Older', 'price' => '125000']);
        ProductImage::factory()->for($older)->primary()->create(['image_path' => 'products/older.jpg']);
        $latest = Product::factory()->create(['name' => 'Editorial Latest', 'price' => '195000']);
        Product::factory()->inactive()->create(['name' => 'Editorial Hidden']);

        $content = $this->get(route('home'))
            ->assertOk()
            ->assertSeeInOrder(['Editorial Latest', 'Editorial Older'])
            ->assertSee('Rp 195.000')
            ->assertSee('data-product-image-fallback', false)
            ->assertDontSee('Editorial Hidden')
            ->getContent();

        $this->assertSame(2, substr_count($content, 'data-homepage-product-card'));
    }

    public function test_demo_reviews_are_clearly_labeled_on_the_homepage(): void
    {
        Storage::fake('public');
        $this->seed(PresentationCatalogSeeder::class);

        $content = $this->get(route('home'))
            ->assertOk()
            ->assertSee('data-homepage-reviews-demo', false)
            ->assertSee('Sample reviews for catalog preview—not real customer reviews.')
            ->assertSee('Alya (Demo)')
            ->assertSee('data-review-demo', false)
            ->assertSee('Detail mutiaranya terlihat cantik dan ukurannya pas; nyaman dipakai seharian.')
            ->assertDontSee('Your story belongs here')
            ->assertDontSee('Verified')
            ->getContent();

        $this->assertSame(3, substr_count($content, 'data-homepage-review-card'));
        $this->assertSame(3, substr_count($content, 'data-review-demo'));

        $seededProduct = app(MarketplaceService::class)->mainProducts(null)->firstWhere('slug', 'demo-presentation-pearl-muse');
        $this->assertNotNull($seededProduct);
        $this->assertSame(0, $seededProduct->reviews_count);
        $this->assertNull($seededProduct->reviews_avg_rating);
    }

    public function test_non_style_toolkit_category_stays_in_shop_but_not_homepage_showcase(): void
    {
        $toolkit = Category::factory()->create(['name' => 'Toolkit', 'slug' => 'toolkit', 'show_in_style_showcase' => false]);
        Product::factory()->for($toolkit)->create(['name' => 'Nail Toolkit']);

        $html = $this->get(route('home'))->assertOk()->assertSee('>Toolkit</a>', false)->getContent();
        $this->assertSame(1, preg_match('/<section[^>]*aria-labelledby="shape-heading".*?<\/section>/s', $html, $section));
        $this->assertStringNotContainsString('Toolkit', $section[0]);
        $this->get(route('products.index', ['category' => 'toolkit']))->assertOk()
            ->assertSee('Nail Toolkit');
    }
}
