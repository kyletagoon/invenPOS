<?php

namespace Tests\Unit;

use App\Contracts\StockAlertObserver;
use App\Contracts\StockAlertSubject;
use App\Events\StockThresholdReached;
use App\Services\StockAlertService;
use Closure;
use Error;
use PHPUnit\Framework\TestCase;

class StockAlertSubjectTest extends TestCase
{
    private function event(): StockThresholdReached
    {
        return new StockThresholdReached(1, 'low', 6, 5, ['sku' => 'TEST-001', 'qty' => 5]);
    }

    private function observer(Closure $callback): StockAlertObserver
    {
        return new class($callback) implements StockAlertObserver
        {
            public function __construct(private Closure $callback) {}

            public function update(StockThresholdReached $event): void
            {
                ($this->callback)($event);
            }
        };
    }

    public function test_subject_notifies_each_attached_observer_once_with_the_same_snapshot(): void
    {
        $event = $this->event();
        $first = $this->createMock(StockAlertObserver::class);
        $second = $this->createMock(StockAlertObserver::class);
        $first->expects($this->once())->method('update')->with($this->identicalTo($event));
        $second->expects($this->once())->method('update')->with($this->identicalTo($event));
        $subject = new StockAlertService([$first]);
        $this->assertInstanceOf(StockAlertSubject::class, $subject);
        $subject->attach($first); // Identity-based registration does not duplicate it.
        $subject->attach($second);
        $subject->notify($event);
    }

    public function test_detached_and_unknown_observers_do_not_receive_events(): void
    {
        $removed = $this->createMock(StockAlertObserver::class);
        $unknown = $this->createMock(StockAlertObserver::class);
        $remaining = $this->createMock(StockAlertObserver::class);
        $removed->expects($this->never())->method('update');
        $remaining->expects($this->once())->method('update');
        $subject = new StockAlertService([$removed, $remaining]);
        $subject->detach($removed);
        $subject->detach($unknown);
        $subject->notify($this->event());
    }

    public function test_subscription_changes_apply_to_the_next_notification(): void
    {
        $calls = [];
        $subject = new StockAlertService;
        $second = $this->observer(function () use (&$calls) {
            $calls[] = 'second';
        });
        $third = $this->observer(function () use (&$calls) {
            $calls[] = 'third';
        });
        $first = $this->observer(function () use ($subject, $second, $third, &$calls) {
            $calls[] = 'first';
            $subject->detach($second);
            $subject->attach($third);
        });
        $subject->attach($first);
        $subject->attach($second);
        $subject->notify($this->event());
        $this->assertSame(['first', 'second'], $calls);
        $calls = [];
        $subject->notify($this->event());
        $this->assertSame(['first', 'third'], $calls);
    }

    public function test_snapshot_is_not_changed_when_the_source_array_changes(): void
    {
        $item = ['sku' => 'BEFORE', 'qty' => 5];
        $event = new StockThresholdReached(1, 'low', 6, 5, $item);
        $item['sku'] = 'AFTER';
        $this->assertSame('BEFORE', $event->item['sku']);
        $this->assertSame(5, $event->newQuantity);
    }

    public function test_snapshot_properties_are_readonly(): void
    {
        $event = $this->event();
        $this->expectException(Error::class);
        $event->newQuantity = 99;
    }
}
