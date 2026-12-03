<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Category;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class CategorySeeder extends Seeder
{
    public function run(): void
    {
        foreach (['Ethereal', 'Coquette', 'Grunge', 'Romantic', 'Futuristic'] as $name) {
            $slug = Str::slug($name);

            if (! Category::query()->where('name', $name)->orWhere('slug', $slug)->exists()) {
                Category::query()->firstOrCreate(['slug' => $slug], ['name' => $name]);
            }
        }
    }
}
