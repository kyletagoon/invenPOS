<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ExchangeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'client_uuid' => ['nullable', 'uuid'],
            'original_sale_id' => ['required', 'exists:sales,id'],
            'reason' => ['nullable', 'string', 'max:255'],
            'returns' => ['required', 'array', 'min:1'],
            'returns.*.quantity' => ['nullable', 'integer', 'min:0'],
            'returns.*.condition' => ['nullable', 'in:good,damaged'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.sale_item_id' => ['nullable', 'integer', 'exists:sale_items,id'],
            'items.*.product_id' => ['required', 'exists:products,id'],
            'items.*.quantity' => ['required', 'integer', 'min:1'],
            'payment.method' => ['nullable', 'in:cash,gcash,maya,card,bank_transfer,other'],
            'payment.amount' => ['nullable', 'numeric', 'decimal:0,2', 'min:0'],
            'payment.reference_no' => ['nullable', 'string', 'max:100'],
            'payment.manually_verified' => ['nullable', 'boolean'],
            'payment.other_type' => ['nullable', 'string', 'max:40'],
        ];
    }

    public function messages(): array
    {
        return [
            'items.required' => 'Choose at least one replacement item. Refunds are not allowed.',
            'items.min' => 'Choose at least one replacement item. Refunds are not allowed.',
        ];
    }
}
