<?php

namespace App\Http\Requests;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ProductRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        /** @var User|null $user */
        $user = $this->user();
        $existing = $this->route('product'); // null when adding a new product

        $this->merge([
            'is_active' => $this->boolean('is_active'),
            'unit'      => 'pc', // the store sells everything by the piece
        ]);

        // Employees cannot set the reorder level or the cost price.
        // They also cannot change the selling price of an existing product.
        // Whatever the browser sends is replaced here, so it cannot be faked.
        if (! $user || ! $user->hasRole('admin')) {
            $this->merge([
                'reorder_level' => $existing?->reorder_level ?? 5,
                'cost_price'    => $existing?->cost_price ?? 0,
            ]);

            if ($existing) {
                $this->merge(['selling_price' => $existing->selling_price]);
            }
        }
    }

    public function rules(): array
    {
        $productId = $this->route('product')?->id;

        return [
            'p_name' => ['required', 'string', 'max:100'],
            'sku' => ['nullable', 'string', 'max:50', Rule::unique('products', 'sku')->ignore($productId)],
            'barcode' => ['nullable', 'string', 'max:50', Rule::unique('products', 'barcode')->ignore($productId)],
            'category_id' => ['nullable', 'exists:categories,id'],
            'supplier_id' => ['nullable', 'exists:suppliers,id'],
            'unit' => ['required', 'in:pc'],
            'cost_price' => ['required', 'numeric', 'min:0'],
            'selling_price' => ['required', 'numeric', 'min:0'],
            'p_quantity' => ['required', 'integer', 'min:0'],
            'reorder_level' => ['required', 'integer', 'min:0'],
            'is_active' => ['boolean'],
            'description' => ['nullable', 'string', 'max:1000'],
            'image' => ['nullable', 'image', 'max:5120'],
        ];
    }
}