<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\CategoryFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;

class Category extends Model
{
    /** @use HasFactory<CategoryFactory> */
    use HasFactory;

    /** @var list<string> */
    protected $fillable = ['name', 'slug', 'cover_image_path', 'show_in_style_showcase'];

    protected static function booted(): void
    {
        static::saved(static fn (): mixed => self::clearSeoCache());
        static::deleted(static fn (): mixed => self::clearSeoCache());
    }

    private static function clearSeoCache(): void
    {
        Cache::forget('seo.sitemap');
        Cache::forget('seo.llms');
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['show_in_style_showcase' => 'boolean'];
    }

    /** @param Builder<Category> $query */
    public function scopeStyleShowcase(Builder $query): void
    {
        $query->where('show_in_style_showcase', true);
    }

    public function coverUrl(): ?string
    {
        $disk = Storage::disk('public');
        if (filled($this->cover_image_path) && $disk->exists($this->cover_image_path)) {
            return $disk->url($this->cover_image_path);
        }

        $path = 'images/styles/'.$this->slug.'.webp';

        if (is_file(public_path($path))) {
            return asset($path);
        }

        $images = $this->productImages()
            ->where('products.is_active', true)
            ->orderBy('products.id')
            ->orderByDesc('product_images.is_primary')
            ->orderBy('product_images.sequence')
            ->orderBy('product_images.id');

        foreach ($images->cursor() as $image) {
            if (filled($image->image_path) && $disk->exists($image->image_path)) {
                return $disk->url($image->image_path);
            }
        }

        return null;
    }

    /** @return HasManyThrough<ProductImage, Product, $this> */
    private function productImages(): HasManyThrough
    {
        return $this->hasManyThrough(ProductImage::class, Product::class);
    }

    /** @return HasMany<Product, $this> */
    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }
}
