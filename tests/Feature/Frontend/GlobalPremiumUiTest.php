<?php

declare(strict_types=1);

namespace Tests\Feature\Frontend;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GlobalPremiumUiTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_and_auth_pages_share_the_premium_announcement_and_navbar(): void
    {
        foreach ([route('guidance'), route('measurements.create'), route('products.index'), route('login')] as $url) {
            $content = $this->get($url)
                ->assertOk()
                ->assertSee('data-homepage-announcement', false)
                ->assertSee('data-homepage-navbar', false)
                ->assertSee('data-overlay-navigation="false"', false)
                ->assertDontSee('data-language-switcher', false)
                ->assertSee('Laverie Nails')
                ->getContent();

            preg_match('/<header[^>]*data-homepage-navbar[^>]*>/', $content, $navbar);

            $this->assertNotEmpty($navbar);
            $this->assertStringContainsString('sticky top-0 z-50', $navbar[0]);
            $this->assertStringContainsString('bg-white', $navbar[0]);
            $this->assertStringNotContainsString('border-b', $navbar[0]);
            $this->assertStringNotContainsString('shadow', $navbar[0]);
        }
    }

    public function test_only_homepage_uses_the_transparent_white_overlay_navigation(): void
    {
        $content = $this->get(route('home'))->assertOk()->getContent();

        $this->assertStringContainsString('data-overlay-navigation="true"', $content);
        $this->assertMatchesRegularExpression('/<header[^>]*class="[^"]*sticky top-0 z-50[^"]*text-white[^"]*"[^>]*data-homepage-navbar/s', $content);
        $this->assertMatchesRegularExpression('/<header[^>]*class="[^"]*-mb-16[^"]*sm:-mb-20[^"]*"[^>]*data-homepage-navbar/s', $content);
        $this->assertMatchesRegularExpression('/<header[^>]*class="[^"]*bg-transparent[^\"]*"[^>]*data-homepage-navbar/s', $content);
        $this->assertStringNotContainsString('data-navbar-blend', $content);
        $this->assertStringNotContainsString('data-homepage-navbar-contrast', $content);
        $this->assertStringContainsString('data-navbar-scrolled="false"', $content);

        $navbarScript = file_get_contents(resource_path('js/storefront-navbar.js'));
        $this->assertIsString($navbarScript);
        $this->assertStringContainsString('window.scrollY > 0', $navbarScript);
        $this->assertStringContainsString('navbarScrolled', $navbarScript);
        $this->assertMatchesRegularExpression('/grid-cols-\[1fr_auto_1fr\]/', $content);
        $this->assertStringNotContainsString('data-language-switcher', $content);
        $this->assertMatchesRegularExpression('/data-navbar-left.*?aria-label="Open menu".*?data-navbar-brand/s', $content);
        $this->assertMatchesRegularExpression('/data-navbar-brand[^>]*>Laverie Nails<\/a>.*?data-navbar-right/s', $content);
        $this->assertMatchesRegularExpression('/font-logo[^>]*text-white[^>]*>Laverie Nails<\/a>/', $content);
        $this->assertMatchesRegularExpression('/<button[^>]*class="[^"]*text-white[^"]*"[^>]*aria-label="Search products"/', $content);
        $this->assertMatchesRegularExpression('/<button[^>]*class="[^"]*text-white[^"]*"[^>]*aria-label="Shopping bag"/', $content);
        $this->assertMatchesRegularExpression('/<summary[^>]*class="[^"]*text-white[^"]*"[^>]*aria-label="Open menu"/', $content);
        $this->assertSame(3, preg_match_all('/<svg[^>]*class="[^"]*drop-shadow-lg[^"]*"[^>]*data-navbar-icon="(?:menu|search|cart)"/', $content));
        $this->assertStringContainsString('>Sizing</a>', $content);
        $this->assertStringNotContainsString('>Find your size</a>', $content);

        preg_match('/<div[^>]*data-hamburger-links[^>]*>(.*?)<div[^>]*data-hamburger-account-menu/s', $content, $menu);
        preg_match('/<footer\b.*?<\/footer>/s', $content, $footer);

        $this->assertNotEmpty($menu);
        $this->assertNotEmpty($footer);
        $this->assertStringNotContainsString('locale.switch', $menu[1]);
        $this->assertStringNotContainsString('locale.switch', $footer[0]);
    }

    public function test_hamburger_contains_the_five_expected_store_links_when_no_categories_exist(): void
    {
        $content = $this->get(route('home'))->assertOk()->getContent();
        preg_match('/<div[^>]*data-hamburger-links[^>]*>(.*?)<div[^>]*data-hamburger-account-menu/s', $content, $menu);

        $this->assertNotEmpty($menu);
        $this->assertMatchesRegularExpression('/Pretty Picks.*All products.*Measurement guide.*Sizing.*About Us/s', $menu[1]);
        $this->assertSame(5, preg_match_all('/<a\b/', $menu[1]));
        $this->assertStringNotContainsString('data-shop-category-links="navigation"', $menu[1]);
        $this->assertStringNotContainsString('FAQ', $menu[1]);
        $this->assertStringNotContainsString('Shipping Policy', $menu[1]);
    }

    public function test_search_and_cart_buttons_are_visible_and_accessible_on_the_light_navbar(): void
    {
        $content = $this->get(route('products.index'))->assertOk()->getContent();

        $this->assertStringContainsString('data-navbar-search-panel', $content);
        $this->assertStringContainsString('id="navbar-search-input"', $content);
        $this->assertStringContainsString('name="search"', $content);
        $this->assertStringContainsString('aria-controls="navbar-search-panel"', $content);

        preg_match('/<button\b[^>]*data-navbar-search-button[^>]*>/', $content, $searchButton);
        preg_match('/<button\b[^>]*data-navbar-cart-button[^>]*>/', $content, $cartButton);

        $this->assertNotEmpty($searchButton, 'The search button should have a stable selector.');
        $this->assertNotEmpty($cartButton, 'The cart button should have a stable selector.');
        $this->assertStringContainsString('size-11', $searchButton[0]);
        $this->assertStringContainsString('text-[#0C1C39]', $searchButton[0]);
        $this->assertStringContainsString('hover:bg-[#EAF0F6]', $searchButton[0]);
        $this->assertStringContainsString('focus-visible:outline-2', $searchButton[0]);
        $this->assertStringContainsString('size-11', $cartButton[0]);
        $this->assertStringContainsString('text-[#0C1C39]', $cartButton[0]);
        $this->assertStringContainsString('bg-[#EAF0F6]', $cartButton[0]);
        $this->assertStringContainsString('border-[#92A1B5]/50', $cartButton[0]);
        $this->assertStringContainsString('hover:bg-[#DDE6F0]', $cartButton[0]);
        $this->assertStringContainsString('focus-visible:outline-2', $cartButton[0]);
    }

    public function test_authenticated_and_admin_pages_share_the_premium_chrome(): void
    {
        $user = User::factory()->create();
        $admin = User::factory()->withRole(UserRole::Admin)->create();

        $this->actingAs($user)->get(route('dashboard'))
            ->assertOk()
            ->assertSee('data-homepage-announcement', false)
            ->assertSee('data-homepage-navbar', false);

        $this->actingAs($admin)->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('data-homepage-announcement', false)
            ->assertSee('data-homepage-navbar', false);
    }

    public function test_key_journey_pages_render_without_bright_pink_or_red_utility_classes(): void
    {
        foreach ([route('guidance'), route('measurements.create'), route('products.index'), route('login')] as $url) {
            $content = $this->get($url)->assertOk()->getContent();

            $this->assertDoesNotMatchRegularExpression('/(?:rose|pink|red)-(?:50|100|200|300|400|500|600|700|800|900|950)/', $content);
        }
    }

    public function test_key_pages_use_blue_white_tokens_without_true_black_primary_utilities(): void
    {
        foreach ([route('home'), route('guidance'), route('measurements.create'), route('products.index'), route('login')] as $url) {
            $content = $this->get($url)->assertOk()->getContent();

            $this->assertStringContainsString('#0C1C39', $content);
            $this->assertDoesNotMatchRegularExpression('/\b(?:bg|text|border)-black\b/', $content);
        }
    }

    public function test_login_card_does_not_repeat_the_laverie_brand_above_its_heading(): void
    {
        $content = $this->get(route('login'))->assertOk()->getContent();

        $this->assertDoesNotMatchRegularExpression('/<header[^>]*>\s*<p[^>]*>Laverie Nails<\/p>\s*<h1[^>]*>Welcome back<\/h1>/s', $content);
    }
}
