@props([
    'name',
    'id' => null,
    'accept' => 'image/*',
    'multiple' => false,
    'required' => false,
    'existingUrl' => null,
    'hint' => null,
])

@php
    $id ??= preg_replace('/[^\w-]+/', '-', rtrim($name, '[]'));
    $imagesOnly = collect(explode(',', $accept))->every(fn ($type) => str_starts_with(trim($type), 'image/'));
    $buttonText = $imagesOnly ? ($multiple ? 'Pilih Beberapa Gambar' : 'Pilih Gambar') : 'Pilih File';
@endphp

<div class="mt-2" x-data="fileUpload" data-file-upload>
    <div class="relative flex flex-col items-center gap-2 rounded-2xl border border-dashed border-slate-300 bg-slate-50/80 px-4 py-5 text-center transition-colors hover:bg-slate-100/80 focus-within:ring-2 focus-within:ring-[#0C1C39] focus-within:ring-offset-2"
        :class="dragging && 'border-[#0C1C39] bg-slate-100 ring-2 ring-[#0C1C39]'"
        @dragover.prevent="dragging = true"
        @dragleave="dragging = false"
        @drop.prevent="drop($event)">
        <svg class="size-6 text-[#0C1C39]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <path d="M12 16V4m-5 5 5-5 5 5M4 16v3a1 1 0 0 0 1 1h14a1 1 0 0 0 1-1v-3" />
        </svg>
        <span class="rounded-full bg-[#0C1C39] px-4 py-2 text-xs font-semibold text-white" aria-hidden="true">{{ $buttonText }}</span>
        <span class="text-xs text-slate-600" id="{{ $id }}-drop-instruction">atau seret file ke sini</span>
        @if ($hint)
            <p class="text-xs text-slate-600" id="{{ $id }}-hint">{{ $hint }}</p>
        @endif
        <input {{ $attributes->class(['absolute inset-0 z-10 h-full w-full cursor-pointer opacity-0']) }}
            type="file" name="{{ $name }}" id="{{ $id }}" accept="{{ $accept }}" @if ($multiple) multiple @endif @required($required)
            aria-describedby="{{ $id }}-drop-instruction{{ $hint ? ' '.$id.'-hint' : '' }}"
            x-ref="input" @change="sync()">
    </div>

    <p class="text-sm text-rose-700" :class="dropError && 'mt-2'" role="alert" x-text="dropError"></p>

    @if ($existingUrl)
        <figure class="mt-3 w-fit" x-show="files.length === 0">
            <img class="max-h-36 max-w-full rounded-xl bg-slate-50 object-contain" src="{{ $existingUrl }}" alt="">
            <figcaption class="mt-1 text-xs text-slate-600">Gambar saat ini</figcaption>
        </figure>
    @endif

    <template x-if="files.length">
        <div class="mt-3">
            <div class="mb-2 flex items-center justify-between gap-2">
                <p class="text-xs text-slate-600" role="status" x-text="`${files.length} file dipilih`"></p>
                <button type="button" class="rounded-full border border-slate-300 px-3 py-1 text-xs font-semibold text-[#0C1C39] hover:bg-slate-100" @click="reset()">Ganti / Reset</button>
            </div>
            <ul @class(['grid gap-3', 'grid-cols-2 sm:grid-cols-3' => $multiple, 'max-w-48' => ! $multiple])>
                <template x-for="(file, index) in files" :key="index">
                    <li class="min-w-0 rounded-xl border border-slate-200 bg-white p-2">
                        <template x-if="file.url">
                            <img class="aspect-square w-full rounded-xl bg-slate-50 object-cover" :src="file.url" alt="">
                        </template>
                        <p class="mt-1 break-all text-xs font-semibold text-[#0C1C39]" x-text="file.name"></p>
                        <p class="text-xs text-slate-600" x-text="file.size"></p>
                    </li>
                </template>
            </ul>
        </div>
    </template>
</div>
