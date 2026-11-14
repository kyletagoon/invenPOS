# Design Pattern Implementation in Your Final Project

Project title: **InvenPOS**\
Group leader / project manager: ____________________\
Group members: ____________________\
Date: ____________________

Activity branch: `activity/design-patterns`\
Before: `015b5fa` (main with the completed Adapter and Observer activities)\
Factory Method implementation: `8561172`\
Combined implementation snapshot: `aee1044`

## Step 1: Pattern opportunity audit

| Project area | Problem context | Candidate pattern / category | Expected benefit |
|---|---|---|---|
| POS checkout discounts | Create a configured fixed, percentage or no-discount rule while keeping the calculation workflow independent of concrete constructors. | Factory Method — creational | Creator subclasses choose products; checkout uses the shared creator workflow through a registry. |
| Product labels and receipt QR generation | The app needs inline SVG for text/size, but BaconQrCode requires renderer setup and its Writer API returns a full SVG document. | Adapter — structural | Client code uses an app-owned target, with library-specific setup and conversion behind an adapter. |
| Stock threshold alerts | One committed low/out-of-stock transition needs email delivery and structured logging, with independent reactions and failure isolation. | Observer — behavioral | Add/remove subscribers without changing threshold policy or introducing another stock-mutation path. |
| Event-price calculation | Fixed and percentage event prices are interchangeable algorithms selected at runtime. | Strategy — behavioral; audited but not selected for this submission | Existing EventPriceRule implementations isolate algorithms; the selected three patterns already cover the required creational and runtime-decoupling goals. |

The three selected patterns are Factory Method, Adapter and Observer. The Adapter and Observer implementations are reused from their earlier dedicated activities, as the PDF explicitly allows opportunities where a pattern is already applied. This activity adds an explicit Factory Method creator workflow to the real checkout path. It does not duplicate earlier listeners, QR renderers or audit records merely to add more patterns.

## Step 2: Pattern selection and justification

### Factory Method — four-sentence justification

Checkout needs different configured discount products while preserving one calculation workflow. The abstract DiscountCreator now defines a factory method, create(value), and a shared discountFor(value, amount) operation that calls that method. FixedDiscountCreator, PercentDiscountCreator and NoDiscountCreator choose concrete DiscountRule products, so runtime product construction belongs to subclasses. Checkout reaches this workflow through the injected DiscountFactory registry, supporting extension without adding concrete discount constructors to checkout.

### Adapter — four-sentence justification

The app's text-and-size-to-inline-SVG request differs from the third-party QR writer's configuration and output interface. BaconQrSvgAdapter implements the application-owned QrSvgGenerator target, creates a size-configured Writer, delegates encoding and removes the XML declaration. Product-label and receipt clients therefore request the target rather than selecting the Bacon implementation directly. A replacement library can provide another implementation and change the binding while preserving those clients, improving OCP, DIP and independent testing.

### Observer — four-sentence justification

A stock-threshold change must trigger email delivery and a structured log from the same state-change snapshot. StockAlertService implements the subject interface and notifies registered observer implementations rather than naming each reaction in its threshold algorithm. Notifications are deferred until commit and termination, and each observer's failure is isolated so it does not undo stock or block the other reaction. This matches Observer's one-to-many notification intent and allows a new subscriber through registration without rewriting the subject.

## Step 3: Structural diagrams

### Factory Method: Creator, concrete creators, Product and clients

```mermaid
classDiagram
    class CheckoutService
    class DiscountFactory {
        <<registry client>>
        +discountFor(type, value, amount) float
        +make(type, value) DiscountRule
    }
    class DiscountCreator {
        <<abstract Creator>>
        +type() string
        +create(value) DiscountRule
        +discountFor(value, amount) float
    }
    class FixedDiscountCreator
    class PercentDiscountCreator
    class NoDiscountCreator
    class DiscountRule {
        <<interface: Product>>
        +calculate(amount) float
    }
    class BoundedDiscount
    class FixedDiscount
    class PercentDiscount
    class NoDiscount
    CheckoutService --> DiscountFactory : requests discount
    DiscountFactory --> DiscountCreator : selects and calls shared operation
    FixedDiscountCreator --|> DiscountCreator
    PercentDiscountCreator --|> DiscountCreator
    NoDiscountCreator --|> DiscountCreator
    DiscountCreator --> DiscountRule : create() returns Product
    FixedDiscountCreator --> FixedDiscount : creates
    PercentDiscountCreator --> PercentDiscount : creates
    NoDiscountCreator --> NoDiscount : creates
    FixedDiscount --|> BoundedDiscount
    PercentDiscount --|> BoundedDiscount
    NoDiscount --|> BoundedDiscount
    BoundedDiscount ..|> DiscountRule
```

DiscountFactory is the registration/selection facade, not the GoF Creator merely because its name contains “Factory.” The actual factory method is DiscountCreator::create(), overridden by concrete creator subclasses and invoked by the inherited discountFor() operation used in checkout.

### Adapter: clients, Target, Adapter and Adaptee

```mermaid
classDiagram
    class LabelController
    class ReceiptView
    class QrSvgGenerator {
        <<interface: Target>>
        +svg(text, size) string
    }
    class BaconQrSvgAdapter {
        <<Adapter>>
        -Writer writer
        +svg(text, size) string
    }
    class Writer {
        <<Adaptee: BaconQrCode>>
        +writeString(content, encoding, ecLevel, forcedVersion) string
    }
    LabelController --> QrSvgGenerator : uses
    ReceiptView --> QrSvgGenerator : injects
    BaconQrSvgAdapter ..|> QrSvgGenerator
    BaconQrSvgAdapter --> Writer : creates, holds and calls
```

### Observer: Subject, observers and trigger client

```mermaid
classDiagram
    class StockAlertSubject {
        <<interface: Subject>>
        +attach(observer) void
        +detach(observer) void
        +notify(event) void
    }
    class StockAlertService {
        <<Concrete Subject>>
        -SplObjectStorage observers
        +check(product, old, new) void
    }
    class StockAlertObserver {
        <<interface: Observer>>
        +update(event) void
    }
    class EmailStockAlertObserver
    class LogStockAlertObserver
    class ProductStockObserver
    ProductStockObserver --> StockAlertService : quantity change
    StockAlertService ..|> StockAlertSubject
    StockAlertService o--> StockAlertObserver : maintains list and updates
    EmailStockAlertObserver ..|> StockAlertObserver
    LogStockAlertObserver ..|> StockAlertObserver
```

## Step 4: Implementation and client calls

The snippets below are real source from the combined snapshot. Adapter and Observer were implemented and tested in their own earlier PRs; they are not newly invented examples. Factory before files are preserved in the before folder. The registered test-only creator used in regression tests is not enabled in the store.

### 4A. Factory Method: before-and-after creator design

**Before:** DiscountCreator was only an interface with creation methods. Concrete creators already returned configured products, and the registry returned a rule for checkout to calculate directly. The refactor makes the Creator's shared operation explicit and uses that operation in the actual checkout workflow.

[Full source at `015b5fa`](https://github.com/kyletagoon/invenPOS/blob/015b5fa/app/Discounts/DiscountCreator.php)

```php
<?php

namespace App\Discounts;

/** Creates a configured discount rule for one registered type. */
interface DiscountCreator
{
    public function type(): string;

    public function create(float $value): DiscountRule;
}
```

**After: abstract Creator and shared operation.**

[Full source at `aee1044`](https://github.com/kyletagoon/invenPOS/blob/aee1044/app/Discounts/DiscountCreator.php)

```php
<?php

namespace App\Discounts;

/** Creator: the shared calculation delegates product creation to subclasses. */
abstract class DiscountCreator
{
    abstract public function type(): string;

    /** Factory Method: subclasses select the concrete DiscountRule product. */
    abstract public function create(float $value): DiscountRule;

    final public function discountFor(float $value, float $amount): float
    {
        return $this->create($value)->calculate($amount);
    }
}
```

[Full source at `aee1044`](https://github.com/kyletagoon/invenPOS/blob/aee1044/app/Discounts/FixedDiscountCreator.php)

```php
<?php

namespace App\Discounts;

class FixedDiscountCreator extends DiscountCreator
{
    public function type(): string
    {
        return 'fixed';
    }

    public function create(float $value): DiscountRule
    {
        return new FixedDiscount($value);
    }
}
```

[Full source at `aee1044`](https://github.com/kyletagoon/invenPOS/blob/aee1044/app/Discounts/PercentDiscountCreator.php)

```php
<?php

namespace App\Discounts;

class PercentDiscountCreator extends DiscountCreator
{
    public function type(): string
    {
        return 'percent';
    }

    public function create(float $value): DiscountRule
    {
        return new PercentDiscount($value);
    }
}
```

[Full source at `aee1044`](https://github.com/kyletagoon/invenPOS/blob/aee1044/app/Discounts/NoDiscountCreator.php)

```php
<?php

namespace App\Discounts;

class NoDiscountCreator extends DiscountCreator
{
    public function type(): string
    {
        return 'none';
    }

    public function create(float $value): DiscountRule
    {
        return new NoDiscount;
    }
}
```

**Product contract and concrete products:** the existing bounded calculation rules are retained.

[Full source at `aee1044`](https://github.com/kyletagoon/invenPOS/blob/aee1044/app/Discounts/DiscountRule.php)

```php
<?php

namespace App\Discounts;

/**
 * CONTRACT every discount must keep (so any discount can replace any other):
 *   0 <= calculate($amount) <= $amount, rounded to 2 decimals.
 * Returns the discount amount (not the new price).
 */
interface DiscountRule
{
    public function calculate(float $amount): float;
}
```

[Full source at `aee1044`](https://github.com/kyletagoon/invenPOS/blob/aee1044/app/Discounts/BoundedDiscount.php)

```php
<?php

namespace App\Discounts;

/**
 * Keeps the DiscountRule contract in ONE place.
 * A new discount type only says how much it wants to take off (rawAmount);
 * it can never return a negative discount or more than the price, so it is
 * always safe to use wherever a DiscountRule is expected (Liskov).
 */
abstract class BoundedDiscount implements DiscountRule
{
    /** How much this discount wants to take off. May be too big or too small; calculate() fixes that. */
    abstract protected function rawAmount(float $amount): float;

    final public function calculate(float $amount): float
    {
        $amount = max($amount, 0);

        return round(min(max($this->rawAmount($amount), 0), $amount), 2);
    }
}
```

[Full source at `aee1044`](https://github.com/kyletagoon/invenPOS/blob/aee1044/app/Discounts/FixedDiscount.php)

```php
<?php

namespace App\Discounts;

class FixedDiscount extends BoundedDiscount
{
    public function __construct(private float $value) {}

    protected function rawAmount(float $amount): float
    {
        return $this->value;
    }
}
```

[Full source at `aee1044`](https://github.com/kyletagoon/invenPOS/blob/aee1044/app/Discounts/PercentDiscount.php)

```php
<?php

namespace App\Discounts;

class PercentDiscount extends BoundedDiscount
{
    public function __construct(private float $percent) {}

    protected function rawAmount(float $amount): float
    {
        $percent = min(max($this->percent, 0), 100);

        return $amount * $percent / 100;
    }
}
```

[Full source at `aee1044`](https://github.com/kyletagoon/invenPOS/blob/aee1044/app/Discounts/NoDiscount.php)

```php
<?php

namespace App\Discounts;

class NoDiscount extends BoundedDiscount
{
    protected function rawAmount(float $amount): float
    {
        return 0.0;
    }
}
```

**Registry client:** selects the abstract creator, delegates calculation, and retains make() for existing callers needing a Product object. Unsupported/null types still use NoDiscount.
[Full source at `aee1044`](https://github.com/kyletagoon/invenPOS/blob/aee1044/app/Discounts/DiscountFactory.php)

```php
<?php

namespace App\Discounts;

/** Selects a registered creator; it does not construct concrete discount products. */
class DiscountFactory
{
    /** @param iterable<DiscountCreator> $creators */
    public function __construct(private iterable $creators, private DiscountCreator $fallback) {}

    /** Retained for callers that need the rule object itself. */
    public function make(?string $type, float $value = 0): DiscountRule
    {
        return $this->creatorFor($type)->create($value);
    }

    public function discountFor(?string $type, float $value, float $amount): float
    {
        return $this->creatorFor($type)->discountFor($value, $amount);
    }

    private function creatorFor(?string $type): DiscountCreator
    {
        foreach ($this->creators as $creator) {
            if ($creator->type() === $type) {
                return $creator;
            }
        }

        return $this->fallback;
    }
}
```

**Checkout before — actual order-discount excerpt:**
[Full source at `015b5fa`](https://github.com/kyletagoon/invenPOS/blob/015b5fa/app/Services/CheckoutService.php)

```php
                $orderDiscount = $this->discounts
                    ->make($data['order_discount_type'] ?? null, (float) ($data['order_discount_value'] ?? 0))
                    ->calculate($subtotal);
```

**Checkout after — actual order and item client calls:**
[Full source at `aee1044`](https://github.com/kyletagoon/invenPOS/blob/aee1044/app/Services/CheckoutService.php)

```php
                $orderDiscount = $this->discounts->discountFor(
                    $data['order_discount_type'] ?? null, (float) ($data['order_discount_value'] ?? 0), $subtotal,
                );
```

```php
            $unitDiscount = $this->discounts->discountFor(
                $item['discount_type'] ?? null, (float) ($item['discount_value'] ?? 0), $price,
            );
```

**Creator registration:**

```php
        // New discount types provide a creator and register it at this boundary.
        $this->app->tag([FixedDiscountCreator::class, PercentDiscountCreator::class], 'discount.creators');
        $this->app->bind(DiscountFactory::class, fn ($app) => new DiscountFactory(
            $app->tagged('discount.creators'), $app->make(NoDiscountCreator::class),
        ));
```

The shared Creator operation calls the overridden factory method and then the Product contract. Concrete creators own concrete constructors; checkout never needs new FixedDiscount or new PercentDiscount. Existing rounding, clamps, per-piece item discounts, order discounts, non-VAT totals, payment settlement and transaction rules are unchanged. Existing test extensions now extend the abstract Creator instead of implementing the former interface. New user-facing discount options would still require agreed request validation and UI work; none is introduced here.

### 4B. Adapter: actual Target, Adapter and client


[Full source at `aee1044`](https://github.com/kyletagoon/invenPOS/blob/aee1044/app/Contracts/QrSvgGenerator.php)

```php
<?php

namespace App\Contracts;

/** Encodes text as inline SVG at the requested pixel size, without an XML declaration. */
interface QrSvgGenerator
{
    public function svg(string $text, int $size = 200): string;
}
```

[Full source at `aee1044`](https://github.com/kyletagoon/invenPOS/blob/aee1044/app/Adapters/BaconQrSvgAdapter.php)

```php
<?php

namespace App\Adapters;

use App\Contracts\QrSvgGenerator;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;

/** Translates the application's inline-SVG request into BaconQrCode's writer API. */
class BaconQrSvgAdapter implements QrSvgGenerator
{
    private Writer $writer;

    public function svg(string $text, int $size = 200): string
    {
        // Bacon's renderer size is immutable: configure a fresh writer for this call.
        $renderer = new ImageRenderer(new RendererStyle($size, 0), new SvgImageBackEnd);
        $this->writer = new Writer($renderer);
        $svg = $this->writer->writeString($text);

        return preg_replace('/^<\?xml.*?\?>\s*/s', '', $svg);
    }
}
```

[Full source at `aee1044`](https://github.com/kyletagoon/invenPOS/blob/aee1044/app/Http/Controllers/LabelController.php)

```php
<?php

namespace App\Http\Controllers;

use App\Contracts\QrSvgGenerator;
use App\Models\Product;
use Illuminate\Http\JsonResponse;

class LabelController extends Controller
{
    /** Data for the label window on the Products page. */
    public function show(Product $product, QrSvgGenerator $qr): JsonResponse
    {
        return response()->json([
            'name' => $product->p_name,
            'price' => number_format($product->selling_price, 2),
            'sku' => $product->sku,
            'svg' => $qr->svg($product->sku ?: (string) $product->id, 140),
        ]);
    }
}
```

**Receipt client excerpts:**
[Full source at `aee1044`](https://github.com/kyletagoon/invenPOS/blob/aee1044/resources/views/pos/receipt.blade.php)

```php
@inject('qr', 'App\Contracts\QrSvgGenerator')
        {!! $qr->svg($sale->receipt_no, 130) !!}<br>
```

BaconQrCode.Writer is the actual third-party Adaptee, whose writeString() accepts content plus encoding/error-correction/version options rather than the application's size parameter. The adapter translates size into renderer configuration, holds the resulting Writer, calls it, and converts its document output into inline SVG. The default binding connects QrSvgGenerator to BaconQrSvgAdapter. Application clients can use another bound generator; the legacy standalone QrCode helper remains a concrete compatibility entry point rather than the primary app client API.

### 4C. Observer: actual Subject, Observer and subscribers


[Full source at `aee1044`](https://github.com/kyletagoon/invenPOS/blob/aee1044/app/Contracts/StockAlertSubject.php)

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

[Full source at `aee1044`](https://github.com/kyletagoon/invenPOS/blob/aee1044/app/Contracts/StockAlertObserver.php)

```php
<?php

namespace App\Contracts;

use App\Events\StockThresholdReached;

interface StockAlertObserver
{
    public function update(StockThresholdReached $event): void;
}
```

[Full source at `aee1044`](https://github.com/kyletagoon/invenPOS/blob/aee1044/app/Events/StockThresholdReached.php)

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

**Concrete Subject subscription/notification excerpt:**
[Full source at `aee1044`](https://github.com/kyletagoon/invenPOS/blob/aee1044/app/Services/StockAlertService.php)

```php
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
```

**State-change capture and trigger excerpt within check():** the unchanged threshold checks prepare kind/item first; notification is deferred until commit and termination.

```php
        $event = new StockThresholdReached((int) $product->id, $kind, $old, $new, $item);

        // Notify only after commit and response termination, preserving the email timing.
        DB::afterCommit(function () use ($event) {
            app()->terminating(fn () => $this->notify($event));
        });
    }
```

[Full source at `aee1044`](https://github.com/kyletagoon/invenPOS/blob/aee1044/app/Observers/StockAlerts/EmailStockAlertObserver.php)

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

[Full source at `aee1044`](https://github.com/kyletagoon/invenPOS/blob/aee1044/app/Observers/StockAlerts/LogStockAlertObserver.php)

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

[Full source at `aee1044`](https://github.com/kyletagoon/invenPOS/blob/aee1044/app/Observers/ProductStockObserver.php)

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

**Registration/attachment client excerpt:** constructor wiring calls attach() for each tagged observer.

```php
        // A threshold change fans out to independently registered observers.
        $this->app->tag([EmailStockAlertObserver::class, LogStockAlertObserver::class], 'stock.alert-observers');
        $this->app->bind(StockAlertService::class, fn ($app) => new StockAlertService($app->tagged('stock.alert-observers')));
```

The concrete subject knows the observer contract rather than the two subscriber classes. Its identity-based collection avoids duplicate attachment of the same object, and each notification uses a stable subscription snapshot. Rollback cancels notification; email/log failures are reported independently and do not undo stock or block the other subscriber. The log is an application-log entry, not an additional stock movement, sale, payment or database notification. The event is an immutable snapshot of a state transition, not a replacement inventory database.

## Step 5: Architectural impact reflection

The selected patterns translate three concrete store needs into focused structures: configurable checkout discounts become Creator/Product relationships, library-specific QR generation becomes a Target/Adapter/Adaptee boundary, and multiple stock-alert reactions become a Subject with observers. Factory Method and Adapter decouple runtime consumers from concrete constructor choices. Checkout invokes the abstract creator workflow through the registry, while label/receipt clients request the QR target. Concrete constructors remain at creator/adapter boundaries and explicit provider registration rather than spreading through client logic.

The patterns reinforce SOLID principles through small contracts and extension points. A new concrete creator, QR adapter, or stock observer can be registered without rewriting the corresponding core dispatch/client/policy code, supporting OCP. Consumers depend on Creator/Product, QR Target and observer/delivery abstractions, supporting DIP. Existing bounded-discount products maintain their shared calculation contract, while individual creators and observers remain focused on one responsibility. Each pattern addresses an actual recurring integration or variation point rather than being introduced solely as a class name.

Cohesion and information hiding improve because construction, library setup and subscriber reactions have clear owners; coupling is managed at the composition root. Tests exercise individual products and creators, replace the QR target, and inject failing or recording observers independently. A combined test run confirms that the separately reviewed activities work together with the real checkout, receipt and stock services. These are maintainability and correctness improvements; neither design patterns nor class extraction alone prove a speed increase. Full release QA and measured performance work follow after the activities are reviewed and merged.

## Verification evidence

- Factory Method changes alone against the earlier main baseline (`7536f84`): **147 tests, 1,112 assertions passed**, including 12 new cases (nine calculation/fallback boundaries, one overridden-factory-method test, and two checkout integration tests).
- Current branch with the now-merged Adapter and Observer activities: **166 tests, 1,202 assertions passed**. The same total passed independently in a temporary checkout that merged the three code branches and built its assets.
- The new checkout test verifies two items at 100 each, a 10-per-item discount, then a 10% order discount: subtotal 180, order discount 18, total/payment 162, cash change 38, stock deducted once, and one sale/movement on retry. A test-only new Creator works through CheckoutService without dispatch edits.
- Existing Adapter cases exercise actual SVGs and injectable clients; Observer cases exercise subscription behavior, a real stock update, commit/termination timing, rollback, extension and failure isolation. No external email is sent by the tests.
- The existing optional browser smoke script passes on seven HTML read pages plus the notification JSON endpoint, with no page JavaScript errors.
- PHP formatting, Blade compilation, asset builds, application-source diff checks and isolated Composer class-path verification pass. The temporary checkout loaded all three implementations from its own app directory, not the original worktree.
- No new browser Python scripts, migrations, cache entries, payment methods, or UI options are introduced. This is not a complete security/load audit, physical device test or live-payment verification.

## Step 6: Submission

This single report contains the opportunity audit, three pattern selections with four-sentence justifications, labeled diagrams, real implementations/client calls, and the three-paragraph architectural reflection required by the PDF. Fill in your actual group details/date before submission. The Word version contains editable text, code and tables, with embedded diagrams and fixed-commit source links.

The activity has its own branch and PR. Adapter and Observer remain independently identifiable in their original PRs and commits; their implementations are reused here after merging into main rather than duplicated in this PR. Original Factory files remain available in the before folder and at the linked baseline commit. All six activity answer files are prepared; instructor review and final system QA are separate from preparing these submissions.
