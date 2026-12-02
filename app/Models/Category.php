<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\CategoryFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;

class Category extends Model
{
    /** @use HasFactory<CategoryFactory> */
    use HasFactory;

    /** @var list<string> */
    protected $fillable = ['name', 'slug', 'cover_image_path', 'show_in_style_showcase'];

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
        if (filled($this->cover_image_path)) {
            return Storage::disk('public')->url($this->cover_image_path);
        }

        $path = 'images/styles/'.$this->slug.'.webp';

        return is_file(public_path($path)) ? asset($path) : null;
    }

    /** @return HasMany<Product, $this> */
    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }
}
