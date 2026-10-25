<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class CheckoutRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $payments = collect($this->input('payments', []))->map(function ($p) {
            if (isset($p['method'])) {
                $method = str_replace([' ', '-'], '_', strtolower(trim($p['method'])));
                $p['method'] = ['g_cash' => 'gcash'][$method] ?? $method;
            }
            return $p;
        })->all();

        $this->merge(['payments' => $payments]);
    }

    public function rules(): array
    {
        return [
            'client_uuid'             => ['nullable', 'string', 'max:36'],
            'items'                   => ['required', 'array', 'min:1'],
            'items.*.product_id'      => ['required', 'exists:products,id'],
            'items.*.quantity'        => ['required', 'integer', 'min:1'],
            'items.*.discount_type'   => ['nullable', 'in:fixed,percent'],
            'items.*.discount_value'  => ['nullable', 'numeric', 'min:0'],
            'order_discount_type'     => ['nullable', 'in:fixed,percent'],
            'order_discount_value'    => ['nullable', 'numeric', 'min:0'],
            'payments'                => ['required', 'array', 'min:1'],
            'payments.*.method'       => ['required', 'in:cash,gcash,maya,card,bank_transfer,other'],
            'payments.*.amount'       => ['required', 'numeric', 'min:0.01'],
            'payments.*.reference_no' => ['nullable', 'required_if:payments.*.method,other', 'string', 'max:100'],
        ];
    }

    public function messages(): array
    {
        return [
            'payments.*.reference_no.required_if' => 'Please specify the payment type for "Other".',
        ];
    }
}