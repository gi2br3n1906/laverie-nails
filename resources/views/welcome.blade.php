<x-layouts.storefront :title="__('ui.home.title')" overlay-navigation :json-ld="[
    '@context' => 'https://schema.org',
    '@graph' => [
        ['@type' => 'Organization', 'name' => 'Laverie Nails', 'url' => url('/')],
        ['@type' => 'WebSite', 'name' => 'Laverie Nails', 'url' => url('/'), 'potentialAction' => [
            '@type' => 'SearchAction', 'target' => route('products.index').'?search={search_term_string}', 'query-input' => 'required name=search_term_string',
        ]],
    ],
]">
    @php
        $heroBannerPath = 'images/hero-banner.png';
        $heroBannerVersion = substr(hash_file('sha256', public_path($heroBannerPath)), 0, 12);
        $heroSlides = $heroBanners->map(fn ($banner): array => [
            'url' => Storage::disk('public')->url($banner->image_path),
            'alt' => 'Laverie hero banner '.$banner->sequence,
            'versioned' => false,
        ]);

        if ($heroSlides->isEmpty()) {
            $heroSlides = collect([[
                'url' => asset($heroBannerPath),
                'alt' => __('ui.home.hero_alt'),
                'versioned' => true,
            ]]);
        }
    @endphp

    <section class="relative isolate flex aspect-[4/3] items-end justify-center overflow-hidden bg-[#EAF0F6] sm:aspect-[16/10] md:aspect-auto md:min-h-[44rem] lg:min-h-[48rem]" aria-label="{{ __('ui.home.hero_aria') }}" aria-roledescription="carousel" tabindex="0" data-homepage-hero data-hero-carousel>
        <div class="absolute inset-0 -z-20" data-hero-slides>
            @foreach ($heroSlides as $slide)
                <div @class(['absolute inset-0 transition-opacity duration-700 ease-out', 'opacity-100' => $loop->first, 'pointer-events-none opacity-0' => ! $loop->first]) aria-hidden="{{ $loop->first ? 'false' : 'true' }}" aria-label="{{ __('ui.home.slide_label', ['current' => $loop->iteration, 'total' => count($heroSlides)]) }}" data-hero-slide>
                    <img class="h-full w-full object-cover object-left sm:object-center" src="{{ $slide['url'] }}{{ $slide['versioned'] ? '?v='.$heroBannerVersion : '' }}" alt="{{ $slide['alt'] }}" @if (! $loop->first) loading="lazy" @endif>
                </div>
            @endforeach
        </div>
        <div class="mx-auto flex h-full w-full max-w-screen-2xl flex-col justify-end px-5 pb-5 pt-20 text-center text-white sm:px-8 sm:pb-8 lg:px-12 lg:pb-10">
            <div class="mx-auto max-w-4xl drop-shadow-lg">
                <h1 class="font-script text-[2rem] leading-[1.05] text-white sm:text-6xl lg:text-8xl">{{ __('ui.home.hero_title') }}</h1>
                <p class="-mt-1 text-xs font-semibold tracking-[0.2em] text-white sm:-mt-2 sm:text-base sm:tracking-[0.25em]">{{ __('ui.home.hero_subtitle') }}</p>
                <div class="mt-5 flex flex-col justify-center gap-2 sm:mt-7 sm:flex-row sm:gap-3" data-homepage-hero-ctas>
                    <a class="inline-flex min-h-10 items-center justify-center rounded-full bg-[#0C1C39] px-6 text-[0.65rem] font-semibold uppercase tracking-[0.14em] text-white transition hover:bg-[#192B48] sm:min-h-11 sm:px-8 sm:text-xs sm:tracking-[0.16em]" href="{{ route('products.index') }}">{{ __('ui.home.cta_collection') }}</a>
                    <a class="inline-flex min-h-10 items-center justify-center rounded-full border border-white bg-white/10 px-6 text-[0.65rem] font-semibold uppercase tracking-[0.14em] text-white backdrop-blur-sm transition hover:bg-white hover:text-[#0C1C39] sm:min-h-11 sm:px-8 sm:text-xs sm:tracking-[0.16em]" href="{{ route('measurements.create') }}">{{ __('ui.home.cta_sizing') }}</a>
                </div>
            </div>
            <div class="mt-5 flex items-center justify-center gap-3 sm:mt-7" aria-label="{{ __('ui.home.hero_choose_slide') }}" data-homepage-hero-indicators>
                @foreach ($heroSlides as $slide)
                    <button @class(['size-2.5 rounded-full border border-white transition', 'bg-white' => $loop->first, 'bg-white/30 hover:bg-white/70' => ! $loop->first]) type="button" aria-label="{{ __('ui.home.hero_show_slide', ['number' => $loop->iteration]) }}" aria-current="{{ $loop->first ? 'true' : 'false' }}" data-hero-indicator="{{ $loop->index }}"></button>
                @endforeach
            </div>
        </div>
    </section>

    <section class="overflow-x-auto bg-[#0C1C39] text-white" aria-label="{{ __('ui.home.benefits_aria') }}" data-homepage-benefits>
        <div class="mx-auto flex max-w-screen-2xl divide-x divide-white/20 lg:grid lg:grid-cols-5">
            <x-storefront.benefit :title="__('ui.home.benefit_salon')" icon="star" />
                        <x-storefront.benefit :title="__('ui.home.benefit_damage')" icon="shield" />
                        <x-storefront.benefit :title="__('ui.home.benefit_reusable')" icon="reuse" />
                        <x-storefront.benefit :title="__('ui.home.benefit_affordable')" icon="value" />
                        <x-storefront.benefit :title="__('ui.home.benefit_painted')" icon="painted" />
        </div>
    </section>

    @php
        $sizeProducts = $catalogs->take(5);
    @endphp

    <section id="pretty-picks" class="bg-white px-5 py-16 sm:px-8 sm:py-20 lg:px-12" aria-labelledby="featured-sets-heading" data-homepage-featured-sets>
        <div class="mx-auto max-w-screen-2xl">
            <div class="text-center">
                <h2 class="font-display text-4xl font-semibold tracking-wide text-[#0C1C39] sm:text-6xl" id="featured-sets-heading">{{ __('ui.home.pretty_picks') }}</h2>
            </div>

            <div class="mt-12 flex snap-x snap-mandatory scroll-smooth gap-4 overflow-x-auto overflow-y-hidden pb-2 [&::-webkit-scrollbar]:hidden [-ms-overflow-style:none] [scrollbar-width:none] md:grid md:grid-cols-3 md:gap-x-6 md:gap-y-10 md:overflow-visible md:pb-0 lg:grid-cols-5" data-homepage-size-grid>
                @forelse ($sizeProducts as $catalog)
                    <x-storefront.product-card :product="$catalog" :badge="__('ui.home.pretty_pick_badge')" :homepage-card="false" scroll-card="pretty-picks" />
                @empty
                    @for ($card = 0; $card < 5; $card++)<x-storefront.size-product-placeholder />@endfor
                @endforelse

                @if ($sizeProducts->isNotEmpty() && $sizeProducts->count() < 5)
                    @for ($card = $sizeProducts->count(); $card < 5; $card++)<x-storefront.size-product-placeholder />@endfor
                @endif
            </div>
        </div>
    </section>

    <section class="bg-white px-5 py-16 sm:px-8 sm:py-24 lg:px-12" aria-labelledby="shape-heading">
        <div class="mx-auto max-w-screen-2xl">
            <div class="text-center"><h2 class="font-display text-4xl tracking-wide text-[#0C1C39] sm:text-6xl" id="shape-heading">{{ __('ui.home.shop_by_style') }}</h2></div>
            <div class="mx-auto mt-12 flex max-w-5xl snap-x snap-mandatory scroll-smooth gap-4 overflow-x-auto overflow-y-hidden pb-2 [&::-webkit-scrollbar]:hidden [-ms-overflow-style:none] [scrollbar-width:none] md:grid md:grid-cols-5 md:gap-6 md:overflow-visible md:pb-0">
                @foreach ($styleCategories as $category)
                    <x-storefront.shape-card :name="$category->name" :category="$category->slug" :cover-url="$category->coverUrl()" />
                @endforeach
            </div>
        </div>
    </section>

    <section class="mx-auto max-w-screen-2xl px-5 py-16 sm:px-8 sm:py-24 lg:px-12" id="collection" aria-labelledby="collections-heading">
        <div class="mx-auto max-w-4xl text-center"><h2 class="font-display text-4xl leading-tight tracking-wide text-[#0C1C39] sm:text-6xl" id="collections-heading">{{ __('ui.home.collection_heading') }}</h2><p class="mx-auto mt-5 max-w-3xl text-sm leading-7 text-stone-600 sm:text-base">{{ __('ui.home.collection_copy') }}</p></div>
        <div class="mt-10 grid grid-cols-2 gap-x-4 gap-y-10 md:grid-cols-4 md:gap-x-6">
            @forelse ($editorialProducts as $product)
                <x-storefront.product-card :product="$product" />
            @empty
                @for ($card = 0; $card < 4; $card++)<x-storefront.product-placeholder />@endfor
            @endforelse
        </div>
        <div class="mt-12 text-center"><a class="inline-flex min-h-12 items-center justify-center rounded-full bg-[#0C1C39] px-9 text-xs font-semibold uppercase tracking-[0.15em] text-white transition hover:bg-[#192B48]" href="{{ route('products.index') }}">{{ __('ui.home.explore_all') }}</a></div>
    </section>

    <section class="bg-[#EAF0F6] px-5 py-16 sm:px-8 sm:py-24 lg:px-12" aria-labelledby="reviews-heading">
        <div class="mx-auto max-w-screen-2xl">
            @php($hasDemoReviews = $reviews->contains(fn ($review) => $review->is_demo))
            <div class="text-center"><h2 class="mx-auto font-script text-6xl leading-none text-[#0C1C39] sm:text-8xl" id="reviews-heading">{{ __('ui.home.reviews_heading') }}</h2><p class="mx-auto mt-5 max-w-2xl text-sm leading-7 text-stone-600 sm:text-base" @if ($hasDemoReviews) data-homepage-reviews-demo @endif>{{ $hasDemoReviews ? __('ui.home.reviews_demo') : __('ui.home.reviews_real') }}</p></div>
            <div class="mt-12 flex snap-x snap-mandatory scroll-smooth gap-4 overflow-x-auto overflow-y-hidden pb-2 [&::-webkit-scrollbar]:hidden [-ms-overflow-style:none] [scrollbar-width:none] md:grid md:grid-cols-3 md:gap-5 md:overflow-visible md:pb-0">
                @forelse ($reviews as $review)
                    <x-storefront.review-card
                        :initials="str($review->user->name)->substr(0, 2)->upper()"
                        :name="$review->user->name"
                        :title="__('ui.home.review_title', ['product' => $review->product->name])"
                        :text="$review->comment"
                        :tone="$loop->iteration === 2 ? 'sand' : ($loop->iteration === 3 ? 'sage' : 'rose')"
                        :is-demo="$review->is_demo"
                        scroll-card
                    />
                @empty
                    @for ($card = 0; $card < 3; $card++)<x-storefront.review-placeholder />@endfor
                @endforelse
            </div>
        </div>
    </section>
</x-layouts.storefront>