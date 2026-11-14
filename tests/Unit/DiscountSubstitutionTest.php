<?php

namespace Tests\Unit;

use App\Discounts\DiscountRule;
use App\Discounts\FixedDiscount;
use App\Discounts\NoDiscount;
use App\Discounts\PercentDiscount;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class DiscountSubstitutionTest extends TestCase
{
    public static function rules(): array
    {
        return [
            'none' => [new NoDiscount],
            'fixed negative' => [new FixedDiscount(-10)],
            'fixed normal' => [new FixedDiscount(10.25)],
            'fixed excessive' => [new FixedDiscount(1000)],
            'percent negative' => [new PercentDiscount(-10)],
            'percent normal' => [new PercentDiscount(12.5)],
            'percent excessive' => [new PercentDiscount(200)],
        ];
    }

    #[DataProvider('rules')]
    public function test_every_rule_obeys_the_shared_currency_contract(DiscountRule $rule): void
    {
        // Store amounts use cents; negative input is normalized to zero.
        foreach ([-100.0, 0.0, 0.01, 1.0, 10.01, 100.0] as $amount) {
            $discount = $rule->calculate($amount);
            $this->assertGreaterThanOrEqual(0, $discount);
            $this->assertLessThanOrEqual(max($amount, 0), $discount);
            $this->assertSame(round($discount, 2), $discount);
        }
    }
}
