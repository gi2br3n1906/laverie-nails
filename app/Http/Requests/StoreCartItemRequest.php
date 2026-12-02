<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Enums\CartSizeType;
use App\Enums\CatalogSize;
use App\Models\Product;
use App\ValueObjects\CartSize;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreCartItemRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        $product = Product::query()->find($this->input('product_id'));
        $noVariants = $product !== null
            && empty($product->available_sizes)
            && empty($product->available_lengths);
        $hasSizes = $product !== null && ! empty($product->available_sizes);
        $fingerKeys = implode(',', CartSize::FINGERS);
        $rules = [
            'product_id' => [
                'required',
                'integer',
                Rule::exists('products', 'id')->where('is_active', true),
            ],
            'quantity' => ['required', 'integer', 'min:1'],
            'length' => ['nullable', 'string', Rule::in(['Short', 'Medium', 'Long'])],
            'size_type' => ['required', $noVariants ? Rule::in([CartSizeType::None->value]) : Rule::enum(CartSizeType::class)],
            'standard_size' => ['nullable', $hasSizes ? 'required_if:size_type,standard' : 'prohibited', Rule::enum(CatalogSize::class)],
            'custom_measurements' => ['nullable', 'required_if:size_type,custom', 'array:right_hand,left_hand'],
            'custom_measurements.right_hand' => ['nullable', 'required_if:size_type,custom', 'array:'.$fingerKeys],
            'custom_measurements.left_hand' => ['nullable', 'required_if:size_type,custom', 'array:'.$fingerKeys],
        ];

        if ($noVariants) {
            $rules['standard_size'] = ['nullable'];
            $rules['custom_measurements'] = ['nullable'];

            return $rules;
        }

        foreach (CartSize::HANDS as $hand) {
            foreach (CartSize::FINGERS as $finger) {
                $rules["custom_measurements.{$hand}.{$finger}"] = [
                    'nullable',
                    'required_if:size_type,custom',
                    'numeric',
                    'min:0',
                    'max:25',
                ];
            }
        }

        return $rules;
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'size_type.required' => __('ui.validation.size_type_required'),
            'size_type.enum' => __('ui.validation.size_type_invalid'),
            'standard_size.required_if' => __('ui.validation.standard_required'),
            'standard_size.enum' => __('ui.validation.standard_invalid'),
            'custom_measurements.required_if' => __('ui.validation.custom_required'),
            'product_id.exists' => __('ui.validation.product_unavailable'),
            'quantity.min' => __('ui.validation.quantity_min'),
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'size_type' => 'tipe ukuran',
            'standard_size' => 'ukuran standar',
            'custom_measurements' => 'ukuran custom',
            'product_id' => 'produk',
            'quantity' => 'jumlah',
        ];
    }

    protected function prepareForValidation(): void
    {
        if (! $this->has('quantity')) {
            $this->merge(['quantity' => 1]);
        }

        $product = Product::query()->find($this->input('product_id'));
        if ($product !== null && ! empty($product->available_lengths) && ! $this->has('length')) {
            $this->merge(['length' => 'Medium']);
        }
    }
}
