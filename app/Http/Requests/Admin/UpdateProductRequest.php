<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Enums\UserRole;
use App\Models\Product;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateProductRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasRole(UserRole::Admin) === true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        /** @var Product $product */
        $product = $this->route('product');

        return [
            'category_id' => ['required', 'integer', Rule::exists('categories', 'id')],
            'name' => ['required', 'string', 'max:150'],
            'slug' => ['required', 'string', 'max:170', Rule::unique('products', 'slug')->ignore($product)],
            'description' => ['required', 'string', 'max:5000'],
            'price' => ['required', 'numeric', 'min:0', 'max:99999999.99', 'decimal:0,2'],
            'stock' => ['required', 'integer', 'min:0', 'max:1000000'],
            'available_sizes' => ['nullable', 'array'],
            'available_sizes.*' => ['string', Rule::in(['XS', 'S', 'M', 'L'])],
            'available_lengths' => ['nullable', 'array'],
            'available_lengths.*' => ['string', Rule::in(['Short', 'Medium', 'Long'])],
            'is_active' => ['sometimes', 'boolean'],
            'images' => ['nullable', 'array', 'max:8'],
            'images.*' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:20480'],
            'primary_image_id' => [
                'nullable',
                'integer',
                Rule::exists('product_images', 'id')->where('product_id', $product->id),
            ],
            'new_primary_image_index' => ['nullable', 'integer', 'min:0'],
        ];
    }

    /** @return array<int, callable> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            $images = $this->file('images', []);

            if ($this->filled('new_primary_image_index') && ! $validator->errors()->has('new_primary_image_index')
                && $this->integer('new_primary_image_index') >= (is_array($images) ? count($images) : 0)) {
                $validator->errors()->add('new_primary_image_index', 'The selected primary image is invalid.');
            }
        }];
    }

    protected function prepareForValidation(): void
    {
        if ($this->boolean('available_sizes_present')) {
            $this->merge(['available_sizes' => $this->input('available_sizes', [])]);
        }
        if ($this->boolean('available_lengths_present')) {
            $this->merge(['available_lengths' => $this->input('available_lengths', [])]);
        }

        /** @var Product $product */
        $product = $this->route('product');
        $name = $this->input('name');
        $slug = $product->slug;

        if (is_string($name) && $name !== $product->name) {
            $slug = substr(Str::slug($name) ?: 'produk', 0, 150);
        }

        $this->merge([
            'slug' => $slug,
            'is_active' => $this->boolean('is_active'),
        ]);
    }
}
