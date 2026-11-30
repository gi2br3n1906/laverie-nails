<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Product;
use App\Models\ProductImage;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use League\Flysystem\FilesystemException;
use Throwable;

class ProductService
{
    private const DISK = 'public';

    private const IMAGE_DIRECTORY = 'products';

    public function __construct(
        private readonly ConnectionInterface $database,
        private readonly ProductImageOptimizer $imageOptimizer,
    ) {}

    /**
     * @param  array<string, mixed>  $attributes
     * @param  list<UploadedFile>  $images
     */
    public function create(array $attributes, array $images, ?int $primaryIndex): Product
    {
        $attributes['slug'] = $this->uniqueSlug($attributes['name']);
        $paths = $this->storeImages($images);

        try {
            return $this->database->transaction(function () use ($attributes, $paths, $primaryIndex): Product {
                $product = Product::query()->create($attributes);
                $selectedIndex = $paths === [] ? null : ($primaryIndex ?? 0);

                foreach ($paths as $index => $path) {
                    $product->images()->create([
                        'image_path' => $path,
                        'is_primary' => $index === $selectedIndex,
                        'sequence' => $index,
                    ]);
                }

                return $product->load(['category', 'images']);
            });
        } catch (UniqueConstraintViolationException $exception) {
            $this->discardImages($paths);

            if (Product::query()->where('slug', $attributes['slug'])->exists()) {
                throw ValidationException::withMessages(['slug' => 'Slug produk baru saja digunakan. Silakan simpan ulang.']);
            }

            throw $exception;
        } catch (Throwable $exception) {
            $this->discardImages($paths);
            throw $exception;
        }
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @param  list<UploadedFile>  $images
     */
    public function update(
        Product $product,
        array $attributes,
        array $images,
        ?int $primaryImageId,
        ?int $newPrimaryIndex,
    ): Product {
        $paths = $this->storeImages($images);

        try {
            return $this->database->transaction(function () use (
                $product,
                $attributes,
                $paths,
                $primaryImageId,
                $newPrimaryIndex,
            ): Product {
                $product->update($attributes);
                $nextSequence = ((int) $product->images()->max('sequence')) + 1;
                $newImages = collect();

                foreach ($paths as $index => $path) {
                    $newImages->push($product->images()->create([
                        'image_path' => $path,
                        'is_primary' => false,
                        'sequence' => $nextSequence + $index,
                    ]));
                }

                $targetId = $newPrimaryIndex !== null
                    ? $newImages->get($newPrimaryIndex)?->id
                    : $primaryImageId;

                if ($targetId !== null) {
                    $this->setPrimaryImage($product, (int) $targetId);
                } elseif (! $product->images()->where('is_primary', true)->exists()) {
                    $fallbackId = $product->images()->orderBy('sequence')->orderBy('id')->value('id');
                    if ($fallbackId !== null) {
                        $this->setPrimaryImage($product, (int) $fallbackId);
                    }
                }

                return $product->refresh()->load(['category', 'images']);
            });
        } catch (Throwable $exception) {
            $this->discardImages($paths);
            throw $exception;
        }
    }

    public function deleteImage(Product $product, ProductImage $image): void
    {
        abort_unless($image->product_id === $product->id, 404);

        $path = $image->image_path;
        $wasPrimary = $image->is_primary;

        $this->database->transaction(function () use ($product, $image, $wasPrimary): void {
            $image->delete();

            if ($wasPrimary) {
                $fallbackId = $product->images()->orderBy('sequence')->orderBy('id')->value('id');
                if ($fallbackId !== null) {
                    $this->setPrimaryImage($product, (int) $fallbackId);
                }
            }
        });

        Storage::disk(self::DISK)->delete($path);
    }

    public function delete(Product $product): void
    {
        $paths = $product->images()->pluck('image_path')->all();
        $this->database->transaction(fn () => $product->delete());
        Storage::disk(self::DISK)->delete($paths);
    }

    private function setPrimaryImage(Product $product, int $imageId): void
    {
        $product->images()->update(['is_primary' => false]);
        $product->images()->whereKey($imageId)->update(['is_primary' => true]);
    }

    private function uniqueSlug(string $name): string
    {
        $base = substr(Str::slug($name) ?: 'produk', 0, 150);
        $slug = $base;

        for ($suffix = 2; Product::query()->where('slug', $slug)->exists(); $suffix++) {
            $slug = $base.'-'.$suffix;
        }

        return $slug;
    }

    /**
     * @param  list<UploadedFile>  $images
     * @return list<string>
     */
    private function storeImages(array $images): array
    {
        if ($images === []) {
            return [];
        }

        $paths = [];

        try {
            $disk = Storage::disk(self::DISK);

            if (! $disk->makeDirectory(self::IMAGE_DIRECTORY)) {
                throw ValidationException::withMessages(['images' => 'Folder gambar produk tidak dapat dibuat. Hubungi pengelola server.']);
            }

            foreach ($images as $image) {
                $webp = $this->imageOptimizer->webp($image);
                $name = $image->hashName();
                if ($webp !== null) {
                    $name = pathinfo($name, PATHINFO_FILENAME).'.webp';
                }

                $path = self::IMAGE_DIRECTORY.'/'.$name;
                $paths[] = $path;

                try {
                    $stored = $webp === null
                        ? $image->store(self::IMAGE_DIRECTORY, self::DISK)
                        : $disk->put($path, $webp);
                } finally {
                    if ($webp !== null) {
                        fclose($webp);
                    }
                }

                if ($stored === false) {
                    throw ValidationException::withMessages(['images' => 'Gambar produk gagal disimpan. Coba unggah ulang atau hubungi pengelola server.']);
                }
            }
        } catch (FilesystemException $exception) {
            $this->discardImages($paths);
            report($exception);

            throw ValidationException::withMessages(['images' => 'Penyimpanan gambar produk tidak dapat diakses. Hubungi pengelola server.']);
        } catch (Throwable $exception) {
            $this->discardImages($paths);

            throw $exception;
        }

        return $paths;
    }

    /** @param list<string> $paths */
    private function discardImages(array $paths): void
    {
        if ($paths === []) {
            return;
        }

        try {
            Storage::disk(self::DISK)->delete($paths);
        } catch (FilesystemException $exception) {
            report($exception);
        }
    }
}
