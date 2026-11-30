<x-layouts.app :title="__('ui.guidance.title')">
    <section class="mx-auto max-w-4xl text-center">
        <h1 class="font-display text-5xl font-semibold leading-tight tracking-[-0.04em] text-[#0C1C39] sm:text-7xl">{{ __('ui.guidance.title') }}</h1>
        <p class="mx-auto mt-6 max-w-2xl text-base leading-7 text-stone-600 sm:text-lg">{{ __('ui.guidance.intro') }}</p>
    </section>

    <section class="mx-auto mt-20 max-w-4xl space-y-20" aria-label="{{ __('ui.guidance.instructions_aria') }}">
        <article class="flex flex-col items-center text-center">
            <div>
                <h2 class="font-display text-4xl font-semibold text-[#0C1C39] sm:text-5xl">{{ __('ui.guidance.measure_1') }}</h2>
            </div>
            <div class="mt-8 grid w-full grid-cols-3 gap-2 sm:gap-3 md:gap-4" data-guidance-image-grid="measure-1">
                @foreach (['A1.webp', 'A2.webp', 'A3.webp'] as $image => $filename)
                    <img class="aspect-[4/3] h-auto w-full rounded-xl border border-[#92A1B5]/40 bg-white object-cover shadow-xl shadow-[#0C1C39]/5" src="{{ asset('images/'.$filename) }}" alt="{{ __('ui.guidance.measure_1_alt', ['number' => $image + 1]) }}" loading="lazy">
                @endforeach
            </div>
            <p class="mt-7 max-w-2xl text-xs leading-6 text-stone-600 md:text-sm md:leading-7">{{ __('ui.guidance.measure_1_copy') }}</p>
        </article>

        <article class="flex flex-col items-center border-t border-[#92A1B5]/30 pt-20 text-center">
            <div>
                <h2 class="font-display text-4xl font-semibold text-[#0C1C39] sm:text-5xl">{{ __('ui.guidance.measure_2') }}</h2>
            </div>
            <div class="mt-8 grid w-full grid-cols-3 gap-2 sm:gap-3 md:gap-4" data-guidance-image-grid="measure-2">
                @foreach (['B1.webp', 'B2.webp', 'B3.webp'] as $image => $filename)
                    <img class="aspect-[4/3] h-auto w-full rounded-xl border border-[#92A1B5]/40 bg-white object-cover shadow-xl shadow-[#0C1C39]/5" src="{{ asset('images/'.$filename) }}" alt="{{ __('ui.guidance.measure_2_alt', ['number' => $image + 1]) }}" loading="lazy">
                @endforeach
            </div>
            <p class="mt-7 max-w-2xl text-xs leading-6 text-stone-600 md:text-sm md:leading-7">{{ __('ui.guidance.measure_2_copy') }}</p>
        </article>
    </section>

    <section class="mx-auto mt-24 max-w-5xl text-center" id="video-panduan">
        <h2 class="font-display text-4xl font-semibold text-[#0C1C39] sm:text-5xl">{{ __('ui.guidance.video_heading') }}</h2>
        <div class="mt-8 aspect-video w-full overflow-hidden rounded-2xl" data-guidance-video>
            <iframe class="block h-full w-full" src="{{ $guidanceVideoUrl }}" title="LAVERIE SIZING GUIDE" loading="lazy" referrerpolicy="strict-origin-when-cross-origin" allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share" allowfullscreen></iframe>
        </div>
        <a class="mt-8 inline-flex min-h-12 items-center justify-center rounded-full bg-[#0C1C39] px-10 text-xs font-semibold uppercase tracking-[0.18em] text-white transition hover:bg-[#192B48]" href="{{ route('measurements.create') }}" data-guidance-input-cta>{{ __('ui.guidance.input_cta') }}</a>
    </section>
</x-layouts.app>