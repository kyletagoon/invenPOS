# Refactoring Your Final Project Code with SOLID Principles

Project title: **InvenPOS**\
Group leader / project manager: ____________________\
Group members: ____________________\
Date: ____________________

Activity: **Lab — Refactoring Your Final Project Code with SOLID Principles**\
Branch: `activity/solid-refactoring`\
Before: `c55b6f1` (the preceding SRP/OCP activity)\
Implementation: `897f1b3`

## Step 1: Audit three project modules

1. **Notification feed:** `NotificationController` mixes HTTP responses with database queries, role-dependent feed selection, item formatting, sorting, and read-state updates.
2. **Event pricing:** `Event::priceFor()` hardcodes the fixed-versus-percentage algorithm. `PricingService` calls that model method when choosing the lowest eligible event price.
3. **Stock alerts:** `StockAlertService` determines threshold transitions and defers work after commit, but also directly chooses mail recipients and constructs/sends the concrete mail message.

These are three actual modules in the current project. The following changes apply SRP, OCP, and DIP respectively, with LSP and ISP verification in Step 4.

## Step 2: Violation analysis table

| ID | Module / class | Principle | Description of violation | Impact on the project |
|---|---|---|---|---|
| V-01 | NotificationController | SRP | Handles HTTP, feed queries, visibility rules, formatting, sorting and database read-state changes in one controller. | A feed-data change requires changing the HTTP controller; the feed is harder to exercise without a request. |
| V-02 | Event::priceFor and its PricingService consumer | OCP | A two-way condition chooses a fixed or percentage calculation directly. | A new event-price algorithm requires editing existing pricing-selection code. |
| V-03 | StockAlertService | DIP | Threshold policy constructs an InstantStockAlert and calls Mail directly. | Testing or replacing delivery requires knowledge of mail infrastructure in the policy service. |

## Step 3: Before-and-after code and decisions

Code blocks marked “excerpt” are exact portions of the real files, not standalone programs. Complete original files are preserved in the `before` folder. Repository links identify the full implementation at a fixed commit. No sample rule or fake delivery used by a test is enabled for the store.

### V-01 — SRP: notification HTTP boundary versus feed data

**Before:** the following excerpts are inside the original controller's `index()` method. The same method queries and formats the notification records, then returns the JSON response.

[Full source at `c55b6f1`](https://github.com/kyletagoon/invenPOS/blob/c55b6f1/app/Http/Controllers/NotificationController.php)

```php
        $isAdmin = $user->hasRole('admin');

        $notifications = collect();

        // ---------------------------------------------------------
        // 1. DAMAGED ITEMS (Laravel Database Notifications)
        // ---------------------------------------------------------
        $dbNotifications = $user->notifications()->take(15)->get()->map(function ($notification) {
            return [
                'id'        => $notification->id,
                'type'      => $notification->data['type'] ?? 'info',
                'title'     => $notification->data['title'] ?? 'Notification',
                'body'      => $notification->data['body'] ?? '',
                'url'       => $notification->data['url'] ?? '#',
                'time_raw'  => $notification->created_at,
                'ago'       => $notification->created_at->diffForHumans(),
                'unread'    => is_null($notification->read_at),
                'unique_id' => 'db_' . $notification->id,
            ];
        });
```

```php
        return response()->json([
            'unread' => $unreadCount,
            'items'  => $finalItems,
        ]);
    }
```

**After: HTTP controller.**

[Full source at `897f1b3`](https://github.com/kyletagoon/invenPOS/blob/897f1b3/app/Http/Controllers/NotificationController.php)

```php
<?php

namespace App\Http\Controllers;

use App\Services\NotificationFeedService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class NotificationController extends Controller
{
    public function index(Request $request, NotificationFeedService $feed): JsonResponse
    {
        return response()->json($feed->for($request->user()));
    }

    public function seen(Request $request, NotificationFeedService $feed): JsonResponse
    {
        $feed->markSeen($request->user());

        return response()->json(['success' => true]);
    }
}
```

**After: extracted service excerpts.** The existing feed queries and formatting now live in `for(User $user)`. The service returns data; only the controller creates an HTTP response.

[Full source at `897f1b3`](https://github.com/kyletagoon/invenPOS/blob/897f1b3/app/Services/NotificationFeedService.php)

```php
    public function for(User $user): array
    {
        $isAdmin = $user->hasRole('admin');

        $notifications = collect();

        // ---------------------------------------------------------
        // 1. DAMAGED ITEMS (Laravel Database Notifications)
        // ---------------------------------------------------------
        $dbNotifications = $user->notifications()->take(15)->get()->map(function ($notification) {
            return [
                'id' => $notification->id,
                'type' => $notification->data['type'] ?? 'info',
                'title' => $notification->data['title'] ?? 'Notification',
                'body' => $notification->data['body'] ?? '',
                'url' => $notification->data['url'] ?? '#',
                'time_raw' => $notification->created_at,
                'ago' => $notification->created_at->diffForHumans(),
                'unread' => is_null($notification->read_at),
                'unique_id' => 'db_'.$notification->id,
            ];
        });
```

```php
        return ['unread' => $unreadCount, 'items' => $finalItems];
    }

    public function markSeen(User $user): void
    {
        $user->unreadNotifications->markAsRead();
    }
}
```

**Decision:** preserve the JSON shape, limits, sort order, role visibility, and read-state semantics while separating HTTP handling from the notification-feed use case. `markSeen()` only marks the authenticated user's database notifications. Dynamic low-stock and request items keep their previous behavior. The known per-request product-loading query issue remains a tracked performance follow-up; this activity does not claim a query-count improvement.

### V-02 — OCP: event-price rules

**Before:** actual original calculation from the Event model.

[Full source at `c55b6f1`](https://github.com/kyletagoon/invenPOS/blob/c55b6f1/app/Models/Event.php)

```php
    /** The price after the event. It never goes above the normal price. */
    public function priceFor(float $regular): float
    {
        $value = (float) $this->value;

        $price = $this->price_type === 'percent_off'
            ? round($regular * (1 - $value / 100), 2)
            : $value;

        return round(min($regular, max($price, 0)), 2);
    }
```

**After:** calculations implement a small pricing contract; the calculator dispatches registered rules and retains the shared cap and rounding.

[Full source at `897f1b3`](https://github.com/kyletagoon/invenPOS/blob/897f1b3/app/Pricing/EventPriceRule.php)

```php
<?php

namespace App\Pricing;

/** Supplies a raw candidate price; the calculator applies the shared bounds. */
interface EventPriceRule
{
    public function type(): string;

    public function price(float $regular, float $value): float;
}
```

[Full source at `897f1b3`](https://github.com/kyletagoon/invenPOS/blob/897f1b3/app/Pricing/FixedEventPrice.php)

```php
<?php

namespace App\Pricing;

class FixedEventPrice implements EventPriceRule
{
    public function type(): string
    {
        return 'fixed_price';
    }

    public function price(float $regular, float $value): float
    {
        return $value;
    }
}
```

[Full source at `897f1b3`](https://github.com/kyletagoon/invenPOS/blob/897f1b3/app/Pricing/PercentEventPrice.php)

```php
<?php

namespace App\Pricing;

class PercentEventPrice implements EventPriceRule
{
    public function type(): string
    {
        return 'percent_off';
    }

    public function price(float $regular, float $value): float
    {
        return round($regular * (1 - $value / 100), 2);
    }
}
```

[Full source at `897f1b3`](https://github.com/kyletagoon/invenPOS/blob/897f1b3/app/Pricing/EventPriceCalculator.php)

```php
<?php

namespace App\Pricing;

/** Dispatches registered rules, preserving the shared rounding and price cap. */
class EventPriceCalculator
{
    /** @param iterable<EventPriceRule> $rules */
    public function __construct(private iterable $rules, private EventPriceRule $fallback) {}

    public function price(?string $type, float $regular, float $value): float
    {
        $rule = $this->fallback;
        foreach ($this->rules as $candidate) {
            if ($candidate->type() === $type) {
                $rule = $candidate;
                break;
            }
        }

        return round(min($regular, max($rule->price($regular, $value), 0)), 2);
    }
}
```

**Consumer change:** the constructor and the actual calculation call in `PricingService` now use the calculator. Event applicability and the lowest-price-wins loop remain as before. The unused model calculation method has been removed, so there is one calculation path.

[Full source at `897f1b3`](https://github.com/kyletagoon/invenPOS/blob/897f1b3/app/Services/PricingService.php)

```php
    public function __construct(private EventPriceCalculator $prices) {}
```

```php
            $price = $this->prices->price($event->price_type, $regular, (float) $event->value);
```

**Provider registration excerpt:**

```php
        // Event price algorithms extend through registered rules.
        $this->app->tag([FixedEventPrice::class, PercentEventPrice::class], 'event.price-rules');
        $this->app->bind(EventPriceCalculator::class, fn ($app) => new EventPriceCalculator(
            $app->tagged('event.price-rules'), $app->make(FixedEventPrice::class),
        ));
```

**Decision:** adding a backend pricing algorithm now requires an `EventPriceRule` implementation and composition-root registration, without editing the calculator's dispatch algorithm. The fixed-price fallback preserves the previous behavior for unsupported, empty, or null type values. Percentage rounding, zero floor, and regular-price cap are preserved. A test-only additional rule proves the extension works through `PricingService`, including the lowest-event-price rule. Any genuinely new user-facing event type would separately require agreed validation, label, and UI changes; this activity does not expose a new store option.

### V-03 — DIP: stock-alert delivery

**Before:** the threshold-policy service directly chooses recipients and sends a concrete mail message inside its deferred callback.

[Full source at `c55b6f1`](https://github.com/kyletagoon/invenPOS/blob/c55b6f1/app/Services/StockAlertService.php)

```php
                    $to = User::role('admin')
                        ->where('is_active', true)
                        ->whereNotNull('email')
                        ->where('email', '!=', '')
                        ->pluck('email')
                        ->all();

                    if ($to) {
                        Mail::to($to)->send(new InstantStockAlert($kind, $item));
                    }
```

**After: narrow delivery contract.**
[Full source at `897f1b3`](https://github.com/kyletagoon/invenPOS/blob/897f1b3/app/Contracts/StockAlertDelivery.php)

```php
<?php

namespace App\Contracts;

/** Delivers a prepared stock alert; policy and transaction timing belong to the caller. */
interface StockAlertDelivery
{
    public function send(string $kind, array $item): void;
}
```

**After: concrete mail delivery.**

[Full source at `897f1b3`](https://github.com/kyletagoon/invenPOS/blob/897f1b3/app/Notifications/Delivery/MailStockAlertDelivery.php)

```php
<?php

namespace App\Notifications\Delivery;

use App\Contracts\StockAlertDelivery;
use App\Mail\InstantStockAlert;
use App\Models\User;
use Illuminate\Support\Facades\Mail;

class MailStockAlertDelivery implements StockAlertDelivery
{
    public function send(string $kind, array $item): void
    {
        $to = User::role('admin')
            ->where('is_active', true)
            ->whereNotNull('email')
            ->where('email', '!=', '')
            ->pluck('email')
            ->all();

        if ($to) {
            Mail::to($to)->send(new InstantStockAlert($kind, $item));
        }
    }
}
```

**After: policy depends on the contract and keeps deferred execution/failure isolation.**

[Full source at `897f1b3`](https://github.com/kyletagoon/invenPOS/blob/897f1b3/app/Services/StockAlertService.php)

```php
    public function __construct(private StockAlertDelivery $delivery) {}
```

```php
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
```

**Composition-root binding:**

```php
        $this->app->bind(StockAlertDelivery::class, MailStockAlertDelivery::class);
```

**Decision:** `StockAlertService` owns threshold decisions, the prepared item, transaction timing, and error isolation. The mail implementation owns recipient lookup and message delivery. An alternate implementation can replace delivery through the container without changing threshold policy. The service still skips console/seed commands and inactive products, only reacts to threshold crossings, waits for commit and application termination, and reports delivery failures without undoing stock updates. No external email was sent by the tests; they use fakes/mocks.

### Refactored dependency overview

```mermaid
flowchart LR
    HTTP[NotificationController] --> Feed[NotificationFeedService]
    Pricing[PricingService] --> Calculator[EventPriceCalculator]
    Calculator --> Rule[EventPriceRule interface]
    Fixed[FixedEventPrice] -. implements .-> Rule
    Percent[PercentEventPrice] -. implements .-> Rule
    Policy[StockAlertService] --> Delivery[StockAlertDelivery interface]
    Mail[MailStockAlertDelivery] -. implements .-> Delivery
```

## Step 4: Verify LSP and ISP

### LSP verification

`DiscountRule` is implemented through the existing `BoundedDiscount` abstraction by `FixedDiscount`, `PercentDiscount`, and `NoDiscount`. The contract for finite store currency amounts is a nonnegative discount no greater than the nonnegative input amount, rounded to two decimal places; negative input is normalized to zero. Every implementation can be consumed through `DiscountRule::calculate()` without special caller branches.

`DiscountSubstitutionTest` runs the same checks against seven configured rules (normal, negative and excessive values), each with six amount boundaries including negative, zero, one cent and normal currency values. These 42 combinations pass 126 contract assertions. This is verification of these specific implementations and cent-denominated inputs, not an exhaustive proof about arbitrary floating-point inputs or all framework inheritance. No LSP violation was found in this reviewed discount hierarchy, so it was not rewritten.

### ISP verification

| Interface reviewed | Required operations and consumers | Finding |
|---|---|---|
| DiscountCreator | `type`, `create`, both used by DiscountFactory | Focused creation contract; no unrelated methods. |
| EventPriceRule | `type`, `price`, both used by EventPriceCalculator | Each rule supplies only its algorithm and registration key. |
| StockAlertDelivery | `send`, used by StockAlertService | Delivery implementations need no threshold, HTTP, or stock-mutation methods. |
| StockRequestSubmitter | `submit`, used by stock-request callers | Separate from direct adjustment/review. |
| StockAdjuster | `applyDirect`, used by immediate-stock-change callers | No approval/rejection methods forced on its callers. |
| StockReviewer | `approve`, `reject`, used by StockRequestController | Review callers do not depend on stock-submission methods. |

The existing stock service implements three separate contracts, while callers receive the narrow contract they use. No fat interface or unused mandatory method was found in this reviewed set. The new interfaces are similarly small. Their test fakes implement only their required methods.

## Step 5: Architectural impact reflection

The refactoring improves cohesion by separating the HTTP notification response from feed preparation, keeping event-price algorithms in focused rules, and separating stock-threshold policy from mail infrastructure. Private injected dependencies hide implementation details from consumers. The notification controller now only receives the authenticated request user, delegates to a service, and creates the response. Shared pricing limits stay in one calculator, while existing applicability and lowest-price selection remain in PricingService.

Coupling is reduced because pricing depends on rule contracts and stock-alert policy depends on a delivery contract. The provider is the explicit place that wires concrete implementations into those abstractions. Tests can supply a new price rule or fake delivery without rewriting policy code, which supports OCP and DIP. The changes retain current business behavior and make later work easier to review independently. They do not themselves establish a performance improvement; caching and the recorded notification query issue remain separate measured work.

## Verification results

- Full activity-branch PHPUnit suite: **135 tests, 1,070 assertions passed** (108 preceding tests, including the merged baseline fixture, plus 27 new cases).
- Added checks: admin/employee notification isolation and JSON fields; seen-state ownership and database-feed cap; existing event-price bounds, rounding and legacy fallbacks; new-rule registration through the real pricing service; shared discount substitution boundaries; deferred stock-alert delivery, rollback cancellation, console/inactive skipping, failure isolation, and active-admin recipients.
- Browser smoke checks: seven HTML routes and notification JSON endpoint passed with no page JavaScript errors.
- Changed-file Laravel Pint, Blade compilation, production build and application-source diff checks passed.
- No migrations or cache changes. Automated mail checks used fakes; actual SMTP, physical printing/webcam behavior, live wallet verification, full load testing, and a comprehensive security audit are outside this activity.

## Step 6: Submission and repository evidence

Submit this document with your actual group names/date. It contains the required violation analysis table, real before/after snippets, refactoring explanations, LSP/ISP verification, and architectural-impact reflection. Full sources are linked to fixed commits above; full original files are in the `before` folder.

This activity has its own branch, implementation commit, evidence commit, and PR. The earlier checklist, QA baseline and SRP/OCP PRs have now been merged. This branch incorporates that main revision (`eb4a555`), so the SOLID PR targets main directly and contains only this activity’s changes. Adapter, Observer and the three-pattern assignment still require their separate implementations and evidence.
