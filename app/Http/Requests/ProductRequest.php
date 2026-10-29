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

        $this->merge([
            'is_active' => $this->boolean('is_active'),
            'unit'      => 'pc', // the store sells everything by the piece
        ]);

        // Only admins can set the reorder level. Employees keep the current value (or 5 for a new product).
        if (! $user || ! $user->hasRole('admin')) {
            $this->merge([
                'reorder_level' => $this->route('product')?->reorder_level ?? 5,
            ]);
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