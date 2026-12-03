@props(['name', 'shape' => null, 'category', 'coverUrl' => null])

@php
    $href = route('products.index', ['category' => $category]);
@endphp

<a class="group flex w-[32%] shrink-0 snap-start flex-col items-center md:w-auto" href="{{ $href }}" aria-label="{{ $shape ? __('ui.home.shape_aria', ['name' => $name, 'shape' => $shape]) : $name }}" data-homepage-shape-card>
    <span class="flex h-28 w-full items-center justify-center bg-white sm:h-36 md:h-40">
        @if ($coverUrl !== null)
            <img class="max-h-full w-auto object-contain transition-transform duration-200 group-hover:-translate-y-1" src="{{ $coverUrl }}" alt="{{ __('ui.home.shape_image_alt', ['name' => $name]) }}" loading="lazy">
        @else
            <span class="grid h-full w-full place-items-center rounded-2xl bg-stone-100 font-display text-3xl text-stone-400" aria-hidden="true">{{ \Illuminate\Support\Str::substr($name, 0, 1) }}</span>
        @endif
    </span>
    <span class="mt-3 text-center font-serif text-sm text-[#0C1C39] sm:text-base">{{ $name }}</span>
</a>