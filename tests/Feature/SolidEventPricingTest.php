<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\Product;
use App\Pricing\EventPriceCalculator;
use App\Pricing\EventPriceRule;
use App\Services\PricingService;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class SolidEventPricingTest extends TestCase
{
    public static function prices(): array
    {
        return [
            'fixed' => ['fixed_price', 100, 60, 60],
            'fixed cap' => ['fixed_price', 100, 150, 100],
            'fixed floor' => ['fixed_price', 100, -10, 0],
            'percent' => ['percent_off', 100, 25, 75],
            'percent round' => ['percent_off', 33.33, 10, 30],
            'percent cap' => ['percent_off', 100, -10, 100],
            'percent floor' => ['percent_off', 100, 150, 0],
            'free regular' => ['percent_off', 0, 20, 0],
            'missing type fallback' => [null, 100, 12, 12],
            'empty type fallback' => ['', 100, 12, 12],
            'legacy unsupported fallback' => ['legacy', 100, 12, 12],
        ];
    }

    #[DataProvider('prices')]
    public function test_event_prices_preserve_existing_bounds_and_rounding(?string $type, float $regular, float $value, float $expected): void
    {
        $this->assertSame($expected, app(EventPriceCalculator::class)->price($type, $regular, $value));
    }

    public function test_registered_rule_is_used_by_pricing_service_and_lowest_price_wins(): void
    {
        $this->app->instance('test.event-rule', new class implements EventPriceRule
        {
            public function type(): string
            {
                return 'test-money-off';
            }

            public function price(float $regular, float $value): float
            {
                return $regular - $value;
            }
        });
        $this->app->tag(['test.event-rule'], 'event.price-rules');
        $event = new Event(['name' => 'Test rule', 'price_type' => 'test-money-off', 'value' => 30, 'scope' => 'all']);
        $fixed = new Event(['name' => 'Fixed rule', 'price_type' => 'fixed_price', 'value' => 80, 'scope' => 'all']);
        foreach ([$event, $fixed] as $candidate) {
            $candidate->setRelation('categories', collect());
            $candidate->setRelation('products', collect());
        }
        $product = new Product(['selling_price' => 100]);
        $service = app(PricingService::class);
        $this->assertSame(['price' => 70.0, 'regular' => 100.0, 'event' => 'Test rule'], $service->effective($product, collect([$event, $fixed])));
        $this->assertSame(0.0, app(EventPriceCalculator::class)->price('test-money-off', 100, 200));
        $this->assertSame(100.0, app(EventPriceCalculator::class)->price('test-money-off', 100, -20));
    }
}
