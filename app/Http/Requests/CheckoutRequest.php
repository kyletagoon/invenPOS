<?php

namespace App\Http\Requests;

use App\Models\DiscountPreset;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class CheckoutRequest extends FormRequest
{
    private const MAX_PERCENT = 100;

    public function authorize(): bool
    {
        return $this->user()?->hasAnyRole(['admin', 'employee']) ?? false;
    }

    protected function prepareForValidation(): void
    {
        $payments = collect($this->input('payments', []))
            ->map(function ($payment) {
                if (isset($payment['method'])) {
                    $method = str_replace(
                        [' ', '-'],
                        '_',
                        strtolower(trim($payment['method']))
                    );

                    $payment['method'] = [
                        'g_cash' => 'gcash',
                    ][$method] ?? $method;
                }

                return $payment;
            })
            ->all();

        $this->merge(['payments' => $payments]);
    }

    public function rules(): array
    {
        return [
            'client_uuid' => ['nullable', 'string', 'max:36'],

            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => [
                'required',
                'distinct',
                'exists:products,id',
            ],
            'items.*.quantity' => [
                'required',
                'integer',
                'min:1',
            ],
            'items.*.discount_type' => [
                'nullable',
                'in:fixed,percent',
            ],
            'items.*.discount_value' => [
                'nullable',
                'numeric',
                'min:0',
            ],

            'order_discount_type' => [
                'nullable',
                'in:fixed,percent',
            ],
            'order_discount_value' => [
                'nullable',
                'numeric',
                'min:0',
            ],

            'payments' => ['required', 'array', 'min:1'],
            'payments.*.method' => [
                'required',
                'in:cash,gcash,maya,card,bank_transfer,other',
            ],
            'payments.*.amount' => [
                'required',
                'numeric',
                'decimal:0,2',
                'min:0.01',
            ],
            'payments.*.reference_no' => [
                'nullable',
                'required_if:payments.*.method,other',
                'string',
                'max:100',
            ],
            'payments.*.receipt_evidence_id' => [
                'nullable',
                'uuid',
                'exists:payment_evidence,id',
            ],
            'payments.*.manually_verified' => [
                'nullable',
                'boolean',
            ],
            'payments.*.other_type' => [
                'nullable',
                'required_if:payments.*.method,other',
                'string',
                'max:40',
            ],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator) {
                // Do not inspect malformed input before normal validation.
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                foreach ($this->input('payments', []) as $index => $payment) {
                    if (($payment['method'] ?? 'cash') !== 'cash') {
                        $verified = in_array(
                            $payment['manually_verified'] ?? false,
                            [true, 1, '1'],
                            true
                        );

                        if (! $verified) {
                            $validator->errors()->add(
                                "payments.$index.manually_verified",
                                'Confirm received funds in the store account '
                                .'after reviewing the amount and full reference.'
                            );
                        }
                    }
                }

                $max = self::MAX_PERCENT;

                foreach ($this->input('items', []) as $index => $item) {
                    if (
                        ($item['discount_type'] ?? null) === 'percent'
                        && (float) ($item['discount_value'] ?? 0) > $max
                    ) {
                        $validator->errors()->add(
                            "items.$index.discount_value",
                            "An item discount cannot be more than {$max}%."
                        );
                    }
                }

                if (
                    $this->input('order_discount_type') === 'percent'
                    && (float) $this->input('order_discount_value', 0) > $max
                ) {
                    $validator->errors()->add(
                        'order_discount_value',
                        "The order discount cannot be more than {$max}%."
                    );
                }

                $this->validateStaffDiscounts($validator);
            },
        ];
    }

    private function validateStaffDiscounts(Validator $validator): void
    {
        if ($validator->errors()->isNotEmpty()) {
            return;
        }

        // Admins may enter custom discounts.
        if ($this->user()?->hasRole('admin')) {
            return;
        }

        $discounts = [];

        foreach ($this->input('items', []) as $index => $item) {
            $discounts[] = [
                'type' => $item['discount_type'] ?? null,
                'value' => $item['discount_value'] ?? 0,
                'field' => "items.$index.discount_value",
            ];
        }

        $discounts[] = [
            'type' => $this->input('order_discount_type'),
            'value' => $this->input('order_discount_value', 0),
            'field' => 'order_discount_value',
        ];

        // Zero means no discount and does not require a preset.
        $discounts = array_filter(
            $discounts,
            fn (array $discount) => (float) $discount['value'] > 0
        );

        if ($discounts === []) {
            return;
        }

        // Check current database values, not values supplied by the browser.
        $approved = DiscountPreset::query()
            ->whereNull('archived_at')->where('is_active', true)
            ->get(['type', 'value']);

        foreach ($discounts as $discount) {
            $allowed = $approved->contains(
                fn (DiscountPreset $preset) => $preset->type === $discount['type']
                    && (float) $preset->value === (float) $discount['value']
            );

            if (! $allowed) {
                $validator->errors()->add(
                    $discount['field'],
                    'Staff may only use active discounts approved by the admin. '
                    .'Please remove this discount or select an approved one.'
                );
            }
        }
    }

    public function messages(): array
    {
        return [
            'payments.*.reference_no.required_if' => 'Enter the full reference number for "Other".',

            'payments.*.other_type.required_if' => 'Please specify the payment type for "Other".',
        ];
    }
}
