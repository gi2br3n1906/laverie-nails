<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Product;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;

class SeoController extends Controller
{
    public function sitemap(): Response
    {
        $xml = Cache::remember('seo.sitemap', now()->addHour(), function (): string {
            $urls = collect([
                ['loc' => route('home'), 'lastmod' => null],
                ['loc' => route('products.index'), 'lastmod' => null],
                ['loc' => route('about'), 'lastmod' => null],
                ['loc' => route('faq'), 'lastmod' => null],
                ['loc' => route('guidance'), 'lastmod' => null],
                ['loc' => route('measurements.create'), 'lastmod' => null],
                ['loc' => route('shipping.policy'), 'lastmod' => null],
                ['loc' => route('privacy'), 'lastmod' => null],
            ]);

            Category::query()->orderBy('id')->each(function (Category $category) use ($urls): void {
                $urls->push(['loc' => route('products.index', ['category' => $category->slug]), 'lastmod' => $category->updated_at]);
            });

            Product::query()->active()->orderBy('id')->each(function (Product $product) use ($urls): void {
                $urls->push(['loc' => route('storefront.products.show', $product), 'lastmod' => $product->updated_at]);
            });

            return view('seo.sitemap', ['urls' => $urls])->render();
        });

        return response($xml, 200, ['Content-Type' => 'application/xml; charset=UTF-8']);
    }

    public function llms(): Response
    {
        $content = Cache::remember('seo.llms', now()->addHour(), function (): string {
            $categories = Category::query()->orderBy('id')->get();
            $products = Product::query()->active()->with('category')->orderBy('name')->get();

            return view('seo.llms', compact('categories', 'products'))->render();
        });

        return response($content, 200, ['Content-Type' => 'text/plain; charset=utf-8']);
    }

    public static function clearCache(): void
    {
        Cache::forget('seo.sitemap');
        Cache::forget('seo.llms');
    }
}
