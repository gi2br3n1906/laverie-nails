<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\CatalogSize;
use App\Models\Product;
use App\Policies\CatalogReviewPolicy;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class StorefrontProductController extends Controller
{
    public function show(Request $request, Product $product): View
    {
        abort_unless($product->is_active, 404);

        $product->load(['category', 'primaryImage', 'images', 'reviews.user'])
            ->loadAvg(['reviews as reviews_avg_rating' => fn ($query) => $query->where('is_demo', false)], 'rating');

        $product->setRelation('images', $product->images->filter(fn ($image) => filled($image->image_path))->values());

        return view('storefront.products.show', [
            'product' => $product,
            'standardSizes' => CatalogSize::cases(),
            'savedMeasurements' => $request->user()?->default_size_payload,
            'canReview' => $request->user() !== null && app(CatalogReviewPolicy::class)->create($request->user(), $product),
        ]);
    }
}
