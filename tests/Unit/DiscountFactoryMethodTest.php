<?php

namespace Tests\Unit;

use App\Discounts\DiscountCreator;
use App\Discounts\DiscountFactory;
use App\Discounts\DiscountRule;
use App\Discounts\FixedDiscount;
use App\Discounts\FixedDiscountCreator;
use App\Discounts\NoDiscount;
use App\Discounts\NoDiscountCreator;
use App\Discounts\PercentDiscountCreator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class DiscountFactoryMethodTest extends TestCase
{
    public static function cases(): array
    {
        return [
            'fixed' => ['fixed', 10, 100, 10],
            'percentage' => ['percent', 25, 100, 25],
            'rounding' => ['percent', 10, 33.33, 3.33],
            'fixed cap' => ['fixed', 150, 100, 100],
            'negative value' => ['fixed', -10, 100, 0],
            'percentage cap' => ['percent', 200, 100, 100],
            'negative amount' => ['fixed', 10, -100, 0],
            'missing type' => [null, 100, 100, 0],
            'unknown type' => ['unsupported', 100, 100, 0],
        ];
    }

    #[DataProvider('cases')]
    public function test_shared_creator_workflow_preserves_discount_results_and_legacy_api(?string $type, float $value, float $amount, float $expected): void
    {
        $factory = new DiscountFactory([new FixedDiscountCreator, new PercentDiscountCreator], new NoDiscountCreator);
        $this->assertSame($expected, $factory->discountFor($type, $value, $amount));
        $this->assertSame($expected, $factory->make($type, $value)->calculate($amount));
        if ($type === null || $type === 'unsupported') {
            $this->assertInstanceOf(NoDiscount::class, $factory->make($type, $value));
        }
    }

    public function test_creator_operation_calls_the_overridden_factory_method(): void
    {
        $creator = new class extends DiscountCreator
        {
            public array $created = [];

            public function type(): string
            {
                return 'test-double-fixed';
            }

            public function create(float $value): DiscountRule
            {
                $this->created[] = $value;

                return new FixedDiscount($value * 2);
            }
        };
        $this->assertSame(20.0, $creator->discountFor(10, 100));
        $this->assertSame([10.0], $creator->created);
    }
}
