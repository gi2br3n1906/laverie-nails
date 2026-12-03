<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Category;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use League\Flysystem\FilesystemException;
use Throwable;

class CategoryService
{
    private const DISK = 'public';

    public function __construct(
        private readonly ConnectionInterface $database,
        private readonly ProductImageOptimizer $imageOptimizer,
    ) {}

    /** @param array<string, mixed> $attributes */
    public function create(array $attributes, ?UploadedFile $cover = null): Category
    {
        $path = $cover === null ? null : $this->storeCover($cover);
        $attributes['cover_image_path'] = $path;

        try {
            return $this->database->transaction(fn (): Category => Category::query()->create($attributes));
        } catch (Throwable $exception) {
            $this->discardCover($path);

            throw $exception;
        }
    }

    /** @param array<string, mixed> $attributes */
    public function update(Category $category, array $attributes, ?UploadedFile $cover = null, bool $removeCover = false): Category
    {
        $path = $cover === null ? null : $this->storeCover($cover);
        $replaceCover = $path !== null || $removeCover;
        $oldPath = $category->cover_image_path;

        if ($replaceCover) {
            $attributes['cover_image_path'] = $path;
        }

        try {
            $updated = $this->database->transaction(function () use ($category, $attributes): Category {
                if (isset($attributes['name']) && $attributes['name'] !== $category->name) {
                    $attributes['slug'] = $this->uniqueSlug($category, $attributes['name']);
                }

                $category->update($attributes);

                return $category->refresh();
            });
        } catch (Throwable $exception) {
            $this->discardCover($path);

            throw $exception;
        }

        if ($replaceCover) {
            $this->discardCover($oldPath);
        }

        return $updated;
    }

    public function delete(Category $category): void
    {
        $paths = $category->products()->with('images')->get()
            ->flatMap(fn ($product) => $product->images->pluck('image_path'))
            ->all();

        $this->database->transaction(fn () => $category->delete());
        $this->discardCover($category->cover_image_path);
        Storage::disk(self::DISK)->delete($paths);
    }

    private function uniqueSlug(Category $category, string $name): string
    {
        $base = Str::slug($name) ?: 'category';
        if (is_numeric($base)) {
            $base = 'category-'.$base;
        }

        $slug = $base;
        for ($suffix = 2; Category::query()->whereKeyNot($category->getKey())->where('slug', $slug)->exists(); $suffix++) {
            $slug = $base.'-'.$suffix;
        }

        return $slug;
    }

    private function storeCover(UploadedFile $cover): string
    {
        $stream = $this->imageOptimizer->webp($cover, maxSide: 600, quality: 85);

        if ($stream === null) {
            throw ValidationException::withMessages(['cover_image' => 'Gambar cover tidak dapat diproses menjadi WebP. Coba gunakan gambar lain.']);
        }

        $path = 'categories/'.Str::uuid().'.webp';

        try {
            if (Storage::disk(self::DISK)->put($path, $stream)) {
                return $path;
            }
        } catch (FilesystemException $exception) {
            report($exception);
        } finally {
            fclose($stream);
        }

        $this->discardCover($path);

        throw ValidationException::withMessages(['cover_image' => 'Gambar cover gagal disimpan. Coba unggah ulang.']);
    }

    private function discardCover(?string $path): void
    {
        if ($path === null) {
            return;
        }

        try {
            Storage::disk(self::DISK)->delete($path);
        } catch (FilesystemException $exception) {
            report($exception);
        }
    }
}
