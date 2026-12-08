<?php

namespace App\Http\Requests;

use App\Models\DiscountPreset;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class CheckoutRequest extends FormRequest
{
    // Highest percent discount allowed on an item or an order.
    // Change this number if the owner wants a lower limit (for example 50).
    private const MAX_PERCENT = 100;

    public function authorize(): bool
    {
        return $this->user()?->hasAnyRole(['admin', 'employee']) ?? false;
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
            'client_uuid' => ['nullable', 'string', 'max:36'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['required', 'distinct', 'exists:products,id'],
            'items.*.quantity' => ['required', 'integer', 'min:1'],
            'items.*.discount_type' => ['nullable', 'in:fixed,percent'],
            'items.*.discount_value' => ['nullable', 'numeric', 'min:0'],
            'order_discount_type' => ['nullable', 'in:fixed,percent'],
            'order_discount_value' => ['nullable', 'numeric', 'min:0'],
            'payments' => ['required', 'array', 'min:1'],
            'payments.*.method' => ['required', 'in:cash,gcash,maya,card,bank_transfer,other'],
            'payments.*.amount' => ['required', 'numeric', 'decimal:0,2', 'min:0.01'],
            'payments.*.reference_no' => ['nullable', 'required_if:payments.*.method,other', 'string', 'max:100'],
            'payments.*.receipt_evidence_id' => ['nullable', 'uuid', 'exists:payment_evidence,id'],
            'payments.*.manually_verified' => ['nullable', 'boolean'],
            'payments.*.other_type' => ['nullable', 'required_if:payments.*.method,other', 'string', 'max:40'],
        ];
    }

    /** Percent discounts cannot go above MAX_PERCENT. */
    public function after(): array
    {
        return [
            function (Validator $validator) {
                foreach ((array) $this->input('payments', []) as $index => $payment) {
                    if (($payment['method'] ?? 'cash') !== 'cash') {
                        if (! in_array($payment['manually_verified'] ?? false, [true, 1, '1'], true)) {
                            $validator->errors()->add("payments.$index.manually_verified", 'Confirm received funds in the store account after reviewing the amount and full reference.');
                        }
                    }
                }
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }
                if (! $this->user()->hasRole('admin')) {
                    $presets = DiscountPreset::where('is_active', true)->get();
                    $discounts = collect($this->input('items', []))->map(fn ($item, $index) => [
                        'type' => $item['discount_type'] ?? null,
                        'value' => $item['discount_value'] ?? 0,
                        'field' => "items.$index.discount_value",
                    ])->push([
                        'type' => $this->input('order_discount_type'),
                        'value' => $this->input('order_discount_value', 0),
                        'field' => 'order_discount_value',
                    ]);
                    foreach ($discounts as $discount) {
                        if ((float) $discount['value'] <= 0) {
                            continue;
                        }
                        if (! $presets->contains(fn ($preset) => $preset->type === $discount['type']
                            && (float) $preset->value === (float) $discount['value'])) {
                            $validator->errors()->add($discount['field'], 'Choose an active approved discount. Only an admin can enter a custom discount.');
                        }
                    }
                }
                $max = self::MAX_PERCENT;

                foreach ((array) $this->input('items', []) as $item) {
                    if (($item['discount_type'] ?? null) === 'percent'
                        && (float) ($item['discount_value'] ?? 0) > $max) {
                        $validator->errors()->add('items', "An item discount cannot be more than {$max}%.");
                        break;
                    }
                }

                if ($this->input('order_discount_type') === 'percent'
                    && (float) $this->input('order_discount_value', 0) > $max) {
                    $validator->errors()->add('order_discount_value', "The order discount cannot be more than {$max}%.");
                }
            },
        ];
    }

    public function messages(): array
    {
        return [
            'payments.*.reference_no.required_if' => 'Enter the full reference number for "Other".',
            'payments.*.other_type.required_if' => 'Please specify the payment type for "Other".',
        ];
    }
}
