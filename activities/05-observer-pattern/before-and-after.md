# Identify and Implement the Observer Pattern in Your Final Project

Project title: **InvenPOS**\
Group leader / project manager: ____________________\
Group members: ____________________\
Date: ____________________

Activity branch: `activity/observer-pattern`\
Original code: `7536f84` (main after the SOLID activity)\
Observer implementation: `7444475`

## Step 1: Event-driven scenario analysis

**Scenario:** a product's stock crosses its reorder threshold or reaches zero. The application must react to the same change in two independent ways: send the existing email alert and write a structured threshold log for troubleshooting/auditing.

- **Subject:** `StockAlertService`, which detects an eligible transition, maintains registered observers and notifies them after commit and response termination.
- **Observers:** `EmailStockAlertObserver` and `LogStockAlertObserver`.
- **Event/state change:** `StockThresholdReached`, an immutable snapshot containing product ID, alert kind, old/new quantities and the prepared item details.
- **Original coupling problem:** the preceding SOLID work already made mail delivery replaceable through `StockAlertDelivery`, but `StockAlertService` still called that single delivery dependency directly. Adding another reaction would require editing its deferred callback. It did not have attach/detach or generic fan-out support.

The existing Eloquent `ProductStockObserver` remains the bridge from real product updates into the application subject. It is not registered a second time and is not replaced by another product-model listener. Ordinary stock changes that do not cross a threshold, inactive products and console/seeding operations retain their previous no-alert behavior.

## Step 2: Observer participant mapping

| Participant | Project implementation | Role |
|---|---|---|
| Subject interface | `App\Contracts\StockAlertSubject` | Defines typed `attach`, `detach`, and `notify` operations. |
| Observer interface | `App\Contracts\StockAlertObserver` | Defines `update(StockThresholdReached $event): void`. |
| Concrete Subject | `App\Services\StockAlertService` | Holds the observer collection, detects transitions, captures the event snapshot and schedules notification after commit/termination. |
| Concrete Observer 1 | `EmailStockAlertObserver` | Calls the existing `StockAlertDelivery` contract with the same alert kind/item payload. |
| Concrete Observer 2 | `LogStockAlertObserver` | Writes product ID, SKU, kind and old/new quantities through `LoggerInterface`. |

Supporting participants are the immutable event, `ProductStockObserver` as the product-update bridge, and `DomainServiceProvider` as the registration/composition client. The subject owns subscription state; the actual inventory state remains in Product. The event passes that state change explicitly rather than letting observers re-query a possibly changed product later.

## Step 3: Structural diagram

```mermaid
classDiagram
    class StockAlertSubject {
        <<interface: Subject>>
        +attach(StockAlertObserver observer) void
        +detach(StockAlertObserver observer) void
        +notify(StockThresholdReached event) void
    }
    class StockAlertObserver {
        <<interface: Observer>>
        +update(StockThresholdReached event) void
    }
    class StockAlertService {
        <<Concrete Subject>>
        -SplObjectStorage observers
        +check(Product product, int old, int new) void
        +attach(StockAlertObserver observer) void
        +detach(StockAlertObserver observer) void
        +notify(StockThresholdReached event) void
    }
    class EmailStockAlertObserver {
        <<Concrete Observer>>
        +update(StockThresholdReached event) void
    }
    class LogStockAlertObserver {
        <<Concrete Observer>>
        +update(StockThresholdReached event) void
    }
    class StockThresholdReached {
        <<readonly event snapshot>>
        +int productId
        +string kind
        +int oldQuantity
        +int newQuantity
        +array item
    }
    class ProductStockObserver
    class DomainServiceProvider
    ProductStockObserver --> StockAlertService : calls check on quantity update
    DomainServiceProvider --> StockAlertService : constructs with tagged observers
    StockAlertService ..|> StockAlertSubject
    StockAlertService o--> StockAlertObserver : maintains collection / update(event)
    EmailStockAlertObserver ..|> StockAlertObserver
    LogStockAlertObserver ..|> StockAlertObserver
    StockAlertService --> StockThresholdReached : captures and defers
    StockAlertObserver --> StockThresholdReached : receives snapshot
```

Notification flow: product update → existing Eloquent bridge → subject threshold check → database commit → application termination → `notify(event)` → each observer's `update(event)`. Rollback cancels the scheduled notification. Calling `notify()` directly is a low-level subject operation; normal application stock changes continue through the existing transactional stock/checkout services and product-update bridge.

## Step 4: Implementation and before-and-after evidence

The code blocks are real repository source. Full original files are preserved in the `before` folder, and the links below identify fixed commits. Test-only observers/fakes are not enabled in the store.

### Before: subject directly invokes one delivery dependency

[Full source at `7536f84`](https://github.com/kyletagoon/invenPOS/blob/7536f84/app/Services/StockAlertService.php)

```php
<?php

namespace App\Services;

use App\Contracts\StockAlertDelivery;
use App\Models\Product;
use Illuminate\Support\Facades\DB;

class StockAlertService
{
    public function __construct(private StockAlertDelivery $delivery) {}

    /**
     * Called when a product's quantity changed from $old to $new.
     * Sends ONE alert when stock first crosses the reorder level, and ONE when it reaches zero.
     */
    public function check(Product $product, int $old, int $new): void
    {
        // Seeders and artisan commands never send alerts
        if (app()->runningInConsole() || ! $product->is_active) {
            return;
        }

        $reorder = (int) $product->reorder_level;

        $kind = null;
        if ($old > 0 && $new <= 0) {
            $kind = 'out';
        } elseif ($new > 0 && $old > $reorder && $new <= $reorder) {
            $kind = 'low';
        }

        if ($kind === null) {
            return;
        }

        $item = [
            'name' => $product->p_name,
            'sku' => $product->sku,
            'category' => $product->category?->category_name,
            'qty' => $new,
            'reorder' => $reorder,
            'file' => $this->imageFile($product),
            'url' => $product->image_url,
        ];

        // Wait until the sale is saved (and not rolled back), then send after the page has loaded.
        DB::afterCommit(function () use ($kind, $item) {
            app()->terminating(function () use ($kind, $item) {
                try {
                    $this->delivery->send($kind, $item);
                } catch (\Throwable $e) {
                    report($e); // a failed email must never affect the sale
                }
            });
        });
    }

    /** Finds the product photo on this computer so it can be embedded in the email. */
    private function imageFile(Product $product): ?string
    {
        $url = $product->image_url;
        if (! $url) {
            return null;
        }

        $path = parse_url($url, PHP_URL_PATH) ?: '';
        $pos = strpos($path, '/storage/');
        if ($pos !== false) {
            $path = substr($path, $pos);
        }

        $file = public_path(ltrim($path, '/'));

        return is_file($file) ? $file : null;
    }
}
```

### After: Subject interface

[Full source at `7444475`](https://github.com/kyletagoon/invenPOS/blob/7444475/app/Contracts/StockAlertSubject.php)

```php
<?php

namespace App\Contracts;

use App\Events\StockThresholdReached;

interface StockAlertSubject
{
    public function attach(StockAlertObserver $observer): void;

    public function detach(StockAlertObserver $observer): void;

    public function notify(StockThresholdReached $event): void;
}
```

### After: Observer interface

[Full source at `7444475`](https://github.com/kyletagoon/invenPOS/blob/7444475/app/Contracts/StockAlertObserver.php)

```php
<?php

namespace App\Contracts;

use App\Events\StockThresholdReached;

interface StockAlertObserver
{
    public function update(StockThresholdReached $event): void;
}
```

### After: immutable event/state-change snapshot

[Full source at `7444475`](https://github.com/kyletagoon/invenPOS/blob/7444475/app/Events/StockThresholdReached.php)

```php
<?php

namespace App\Events;

/** An immutable snapshot of one committed stock-threshold transition. */
readonly class StockThresholdReached
{
    public function __construct(
        public int $productId,
        public string $kind,
        public int $oldQuantity,
        public int $newQuantity,
        public array $item,
    ) {}
}
```

### After: Concrete Subject

[Full source at `7444475`](https://github.com/kyletagoon/invenPOS/blob/7444475/app/Services/StockAlertService.php)

```php
<?php

namespace App\Services;

use App\Contracts\StockAlertObserver;
use App\Contracts\StockAlertSubject;
use App\Events\StockThresholdReached;
use App\Models\Product;
use Illuminate\Support\Facades\DB;
use SplObjectStorage;

class StockAlertService implements StockAlertSubject
{
    /** @var SplObjectStorage<StockAlertObserver, null> */
    private SplObjectStorage $observers;

    /** @param iterable<StockAlertObserver> $observers */
    public function __construct(iterable $observers = [])
    {
        $this->observers = new SplObjectStorage;
        foreach ($observers as $observer) {
            $this->attach($observer);
        }
    }

    public function attach(StockAlertObserver $observer): void
    {
        $this->observers->attach($observer);
    }

    public function detach(StockAlertObserver $observer): void
    {
        $this->observers->detach($observer);
    }

    public function notify(StockThresholdReached $event): void
    {
        // Subscription changes during a notification apply to the next event.
        foreach (clone $this->observers as $observer) {
            try {
                $observer->update($event);
            } catch (\Throwable $e) {
                report($e); // One failed observer must not block the others or undo stock.
            }
        }
    }

    /**
     * Called when a product's quantity changed from $old to $new.
     * Sends ONE alert when stock first crosses the reorder level, and ONE when it reaches zero.
     */
    public function check(Product $product, int $old, int $new): void
    {
        // Seeders and artisan commands never send alerts
        if (app()->runningInConsole() || ! $product->is_active) {
            return;
        }

        $reorder = (int) $product->reorder_level;

        $kind = null;
        if ($old > 0 && $new <= 0) {
            $kind = 'out';
        } elseif ($new > 0 && $old > $reorder && $new <= $reorder) {
            $kind = 'low';
        }

        if ($kind === null) {
            return;
        }

        $item = [
            'name' => $product->p_name,
            'sku' => $product->sku,
            'category' => $product->category?->category_name,
            'qty' => $new,
            'reorder' => $reorder,
            'file' => $this->imageFile($product),
            'url' => $product->image_url,
        ];

        $event = new StockThresholdReached((int) $product->id, $kind, $old, $new, $item);

        // Notify only after commit and response termination, preserving the email timing.
        DB::afterCommit(function () use ($event) {
            app()->terminating(fn () => $this->notify($event));
        });
    }

    /** Finds the product photo on this computer so it can be embedded in the email. */
    private function imageFile(Product $product): ?string
    {
        $url = $product->image_url;
        if (! $url) {
            return null;
        }

        $path = parse_url($url, PHP_URL_PATH) ?: '';
        $pos = strpos($path, '/storage/');
        if ($pos !== false) {
            $path = substr($path, $pos);
        }

        $file = public_path(ltrim($path, '/'));

        return is_file($file) ? $file : null;
    }
}
```

### After: Concrete Observer 1 — existing email delivery

[Full source at `7444475`](https://github.com/kyletagoon/invenPOS/blob/7444475/app/Observers/StockAlerts/EmailStockAlertObserver.php)

```php
<?php

namespace App\Observers\StockAlerts;

use App\Contracts\StockAlertDelivery;
use App\Contracts\StockAlertObserver;
use App\Events\StockThresholdReached;

class EmailStockAlertObserver implements StockAlertObserver
{
    public function __construct(private StockAlertDelivery $delivery) {}

    public function update(StockThresholdReached $event): void
    {
        $this->delivery->send($event->kind, $event->item);
    }
}
```

### After: Concrete Observer 2 — structured application log

[Full source at `7444475`](https://github.com/kyletagoon/invenPOS/blob/7444475/app/Observers/StockAlerts/LogStockAlertObserver.php)

```php
<?php

namespace App\Observers\StockAlerts;

use App\Contracts\StockAlertObserver;
use App\Events\StockThresholdReached;
use Psr\Log\LoggerInterface;

class LogStockAlertObserver implements StockAlertObserver
{
    public function __construct(private LoggerInterface $logger) {}

    public function update(StockThresholdReached $event): void
    {
        $this->logger->info('Stock threshold crossed', [
            'product_id' => $event->productId,
            'sku' => $event->item['sku'],
            'kind' => $event->kind,
            'old_quantity' => $event->oldQuantity,
            'new_quantity' => $event->newQuantity,
        ]);
    }
}
```

### Client registration: observers are attached through constructor wiring
[Full source at `7444475`](https://github.com/kyletagoon/invenPOS/blob/7444475/app/Providers/DomainServiceProvider.php)

```php
        // A threshold change fans out to independently registered observers.
        $this->app->tag([EmailStockAlertObserver::class, LogStockAlertObserver::class], 'stock.alert-observers');
        $this->app->bind(StockAlertService::class, fn ($app) => new StockAlertService($app->tagged('stock.alert-observers')));
```

The service constructor iterates these registered instances and calls `attach()` for each one. A new reaction implements `StockAlertObserver` and is registered at this composition boundary; the threshold-check method does not change. `StockAlertSubject` is implemented by `StockAlertService`; the existing caller keeps the concrete service dependency because it needs its threshold-specific `check()` operation, not subscription-management methods.

### Production trigger client: existing ProductStockObserver

[Full source at `7444475`](https://github.com/kyletagoon/invenPOS/blob/7444475/app/Observers/ProductStockObserver.php)

```php
<?php

namespace App\Observers;

use App\Models\Product;
use App\Services\StockAlertService;

class ProductStockObserver
{
    public function __construct(private StockAlertService $alerts) {}

    public function updated(Product $product): void
    {
        if ($product->wasChanged('p_quantity')) {
            $this->alerts->check($product, (int) $product->getOriginal('p_quantity'), (int) $product->p_quantity);
        }
    }
}
```

This unchanged bridge is already registered by `Product::observe(ProductStockObserver::class)` in AppServiceProvider. The product update inside an existing checkout/stock transaction triggers it. The subject applies the same threshold rules, captures an immutable snapshot, and calls `notify()` only in the deferred after-commit/termination callback.

### Detach/client demonstration from the actual subscription test

[Full source at `7444475`](https://github.com/kyletagoon/invenPOS/blob/7444475/tests/Unit/StockAlertSubjectTest.php)

```php
        $subject = new StockAlertService([$removed, $remaining]);
        $subject->detach($removed);
        $subject->detach($unknown);
        $subject->notify($this->event());
    }
```

The removed and remaining observers in this excerpt are test doubles. Other tests demonstrate container registration of a third observer and a real transactional product quantity update reaching all registered observers without subject edits.

### Operational behavior

- Identity-based subscription storage prevents attaching the same object twice from causing duplicate calls. Distinct instances are still distinct subscriptions; this is not global delivery deduplication.
- The observer list is copied for each notification. Attach/detach performed during an observer callback affects the next notification, preserving a consistent current notification.
- Each observer is isolated with its own error handler. A failed email is reported and the log observer still runs; a logging failure does not undo the stock update or a completed email call.
- The new log contains only product ID/SKU, threshold kind and old/new quantities. It does not write another StockMovement, sale, payment, or database notification, and does not add a second email path.
- The readonly event freezes the prepared values for deferred callbacks. Real console/inactive guards and rollback behavior are preserved.
- Delivery remains synchronous at termination as before; no durable queue, automatic retries, global exactly-once guarantee, or performance improvement is claimed.

## Step 5: Architectural benefit reflection

The Observer pattern separates the stock-threshold subject from individual reactions. The subject knows only the observer contract and a collection of subscribers. Email delivery and logging live in separate classes, so an additional reaction can be attached without inserting another concrete call into the threshold algorithm. This retains the earlier SOLID delivery abstraction while introducing actual one-to-many notification, attach/detach behavior, and explicit state-change data.

The change supports OCP through new observer implementations and composition-root registration, and DIP through the observer and delivery/logging contracts. Cohesion improves because each observer handles one reaction, while the subject handles threshold policy and notification timing. Tests can attach recording observers, detach them, replace infrastructure, and simulate rollback or failure independently. An immutable snapshot and per-observer error handling prevent later state mutations or one broken reaction from interfering with the others.

## Verification

- Standalone activity branch based on main: **144 tests, 1,103 assertions passed** (135 existing cases and 9 new Observer cases).
- Before the independent-main rebase, the same Observer implementation was also tested alongside the pending Adapter work: **154 tests, 1,160 assertions passed**. These counts differ because that activity adds 10 tests; the Observer change does not depend on it.
- New unit checks cover attach/detach, same-object registration, delivery of the same snapshot to multiple observers, subscription changes during notification, source-array independence and readonly event properties.
- New integration checks use a real product update, test-only email/logger replacements, a third registered observer, after-commit/termination timing, rollback cancellation, no extra StockMovement, and isolation of either observer's failure. Existing threshold, console/inactive, duplicate-alert and mail-recipient tests also continue to pass.
- Changed PHP formatting, Blade compilation, production asset build and application-source diff checks pass. No migrations, cache additions, browser-test Python files or UI changes are introduced by this Observer activity.
- No external emails are sent by these tests. Real SMTP delivery, physical printers/webcams, complete security/load testing and process-crash delivery durability are outside this activity.

## Step 6: Submission

Submit this document with your actual group names/date. It includes the event-driven analysis, participant mapping, structural diagram, real Subject/Observer implementations, two concrete observers, registration/trigger client examples, before-and-after evidence and architectural reflection required by the activity PDF.

This activity has its own branch and PR targeting main. PR #61 separately brings the already completed Adapter work into main; it is not included in the Observer diff. The editable Word answer is included alongside this report and will also be available in the documents-only download collection. The three-pattern implementation activity remains pending.
