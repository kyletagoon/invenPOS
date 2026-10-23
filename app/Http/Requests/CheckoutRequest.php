<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class CheckoutRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'client_uuid'            => ['nullable', 'string', 'max:36'],
            'items'                  => ['required', 'array', 'min:1'],
            'items.*.product_id'     => ['required', 'exists:products,id'],
            'items.*.quantity'       => ['required', 'integer', 'min:1'],
            'items.*.discount_type'  => ['nullable', 'in:fixed,percent'],
            'items.*.discount_value' => ['nullable', 'numeric', 'min:0'],
            'order_discount_type'    => ['nullable', 'in:fixed,percent'],
            'order_discount_value'   => ['nullable', 'numeric', 'min:0'],
            'payments'               => ['required', 'array', 'min:1'],
            'payments.*.method'      => ['required', 'in:cash,gcash,maya,card,bank_transfer,other'],
            'payments.*.amount'      => ['required', 'numeric', 'min:0.01'],
            'payments.*.reference_no'=> ['nullable', 'string', 'max:100'],
        ];
    }
}