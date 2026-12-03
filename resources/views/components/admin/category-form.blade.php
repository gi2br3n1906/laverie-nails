@props(['category' => null])

<div>
    <label class="text-sm font-semibold" for="name">Nama kategori</label>
    <input class="mt-2 w-full rounded-2xl border border-stone-200 bg-white px-4 py-3 outline-none focus:border-stone-500 focus:ring-4 focus:ring-stone-200" id="name" name="name" value="{{ old('name', $category?->name) }}" required maxlength="100">
    <p class="mt-2 text-xs text-stone-500">Slug URL dibuat otomatis dari nama kategori.</p>
    <x-input-error :messages="$errors->get('name')" />
    <x-input-error :messages="$errors->get('slug')" />
</div>

<div class="mt-6">
    <label class="flex items-start gap-3 text-sm font-semibold">
        <input class="mt-1 size-4" name="show_in_style_showcase" type="checkbox" value="1" @checked(old('show_in_style_showcase', $category?->show_in_style_showcase ?? true))>
        <span>Tampilkan di section Shop by Style (Beranda)</span>
    </label>
    <p class="mt-2 text-xs leading-5 text-stone-500">Jika tidak dicentang, kategori tetap tampil di katalog utama (/shop), tetapi tidak muncul di beranda. Gunakan untuk kategori non-style seperti Toolkit.</p>
</div>

<div class="mt-6">
    <label class="text-sm font-semibold" for="cover_image">Gambar cover kategori</label>
    <x-file-upload name="cover_image" accept="image/png,image/jpeg,image/webp"
        :existing-url="$category?->cover_image_path ? $category->coverUrl() : null" hint="JPG, PNG, atau WebP, maksimal 10 MB." />
    <x-input-error :messages="$errors->get('cover_image')" />
    @if ($category?->cover_image_path)
        <label class="mt-3 flex items-center gap-2 text-sm">
            <input name="remove_cover_image" type="checkbox" value="1" @checked(old('remove_cover_image'))>
            Hapus cover yang diunggah
        </label>
    @endif
    <x-input-error :messages="$errors->get('remove_cover_image')" />
</div>