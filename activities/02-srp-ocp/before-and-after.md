# Activity 2 — Apply SRP and OCP to the Project Output

Project: InvenPOS  
Group leader / members: **Complete with your actual names.**  
Activity reference: **Apply SRP and OCP to the Project Output.pdf**  
Branch: `activity/srp-ocp`  
Before commit: `e59bc03`  
Implementation commit: `10044e72dc55fb175067edb5b465d3c84e87fdf8`

This report supplies the actual before-and-after code, responsibility analysis, diagrams, and reflection for this activity. The excerpts below come from this repository, not a made-up example. The full original files are preserved in [`before/`](before/) as `.txt` evidence, so they are not loaded as application PHP classes. The diagrams summarize structure; the code blocks are real source. Add your group details and explain the decisions in your own words before submission.

## Steps 1–2: Selected module and SRP responsibilities

The original `DashboardController::index()` performs HTTP response handling together with preparing the dashboard's inventory, cash, reporting, activity, and role-specific data. Those concerns make it harder to test dashboard data separately from an HTTP request. The existing `ReportService`, `ActivityService`, and `CashService` already own their underlying calculations; the refactor retains them rather than duplicating their rules.

| Original responsibility | Separate reason to change | Refactored owner |
|---|---|---|
| Obtain the authenticated request user and return the dashboard view | Route/HTTP response contract changes | `DashboardController` |
| Prepare the dashboard's day range, greeting and view-data keys | Dashboard presentation requirements change | `DashboardDataService` |
| Assemble stock totals, low-stock cards and pending requests | Inventory cards or dashboard query requirements change | `DashboardDataService`, using existing models |
| Request sales/cash summaries and activity feeds | Dashboard needs different summaries | `DashboardDataService` coordinates existing `ReportService`, `CashService`, `ActivityService` |
| Choose admin versus employee dashboard data | Role-specific dashboard visibility changes | `DashboardDataService`; authentication middleware still protects the route |

The boundary is HTTP handling versus dashboard data preparation. `DashboardDataService` is a dashboard use-case coordinator, not a new owner of sales/cash business calculations or an authorization replacement. This extraction improves that boundary; it does not claim that every class in the project has been fully refactored.

## Step 3: SRP before and after

### Before — actual original dashboard controller

[Repository source at `e59bc03`](https://github.com/kyletagoon/invenPOS/blob/e59bc03/app/Http/Controllers/DashboardController.php)

```php
<?php

namespace App\Http\Controllers;

use App\Models\Expense;
use App\Models\Product;
use App\Models\Remittance;
use App\Models\Sale;
use App\Models\StockRequest;
use App\Models\User;
use App\Services\ActivityService;
use App\Services\CashService;
use App\Services\ReportService;
use Illuminate\Support\Facades\Auth;

class DashboardController extends Controller
{
    public function index(ReportService $reports, ActivityService $activity, CashService $cash)
    {
        /** @var User $user */
        $user = Auth::user();
        $isAdmin = $user->hasRole('admin');

        $from = now()->startOfDay();
        $to   = now()->endOfDay();

        $hour = now()->hour;
        $greeting = $hour < 12 ? 'Good morning' : ($hour < 18 ? 'Good afternoon' : 'Good evening');

        $data = [
            'isAdmin'       => $isAdmin,
            'greeting'      => $greeting,
            'stockUnits'    => (int) Product::where('is_active', true)->sum('p_quantity'),
            'lowStockTotal' => Product::lowStock()->count(),
            'lowStock'      => Product::lowStock()->with('category')->orderBy('p_quantity')->limit(5)->get(),
            'cashToday'     => $cash->figures(today()),
        ];

        if ($isAdmin) {
            $people    = User::orderBy('name')->get();
            $summaries = $activity->summaryForUsers($people->pluck('id'), $from, $to);

            $data += [
                'today'            => $reports->summary($from, $to),
                'week'             => $reports->lastDays(7),
                'pendingApprovals' => StockRequest::where('status', 'pending')->count(),
                'expensesToday'    => (float) Expense::whereDate('expense_date', now()->toDateString())->sum('amount'),
                'team'             => $people->map(fn (User $p) => ['user' => $p, 's' => $summaries[$p->id]]),
                'remitByUser'      => Remittance::whereBetween('remitted_at', [$from, $to])
                                        ->selectRaw('user_id, SUM(amount) as total')
                                        ->groupBy('user_id')
                                        ->pluck('total', 'user_id'),
                'teamFeed'         => $activity->teamFeed($people, $from, $to, 10),
                'recentReceipts'   => Sale::with('cashier')->latest('created_at')->limit(5)->get(),
            ];
        } else {
            $data += [
                'mine'       => $activity->summary($user, $from, $to),
                'myFeed'     => $activity->feed($user, $from, $to)->take(8),
                'myRemitted' => (float) Remittance::where('user_id', $user->id)->whereBetween('remitted_at', [$from, $to])->sum('amount'),
                'myPending'  => StockRequest::where('requested_by', $user->id)->where('status', 'pending')->count(),
            ];
        }

        return view('dashboard', $data);
    }
}
```

### After — focused HTTP controller

[Repository source at `10044e7`](https://github.com/kyletagoon/invenPOS/blob/10044e72dc55fb175067edb5b465d3c84e87fdf8/app/Http/Controllers/DashboardController.php)

```php
<?php

namespace App\Http\Controllers;

use App\Services\DashboardDataService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(Request $request, DashboardDataService $dashboard): View
    {
        return view('dashboard', $dashboard->for($request->user()));
    }
}
```

### After — extracted dashboard data preparation

[Repository source at `10044e7`](https://github.com/kyletagoon/invenPOS/blob/10044e72dc55fb175067edb5b465d3c84e87fdf8/app/Services/DashboardDataService.php)

```php
<?php

namespace App\Services;

use App\Models\Expense;
use App\Models\Product;
use App\Models\Remittance;
use App\Models\Sale;
use App\Models\StockRequest;
use App\Models\User;

/** Prepares dashboard data; the HTTP controller only selects the response. */
class DashboardDataService
{
    public function __construct(
        private ReportService $reports,
        private ActivityService $activity,
        private CashService $cash,
    ) {}

    public function for(User $user): array
    {
        $isAdmin = $user->hasRole('admin');

        $from = now()->startOfDay();
        $to = now()->endOfDay();

        $hour = now()->hour;
        $greeting = $hour < 12 ? 'Good morning' : ($hour < 18 ? 'Good afternoon' : 'Good evening');

        $data = [
            'isAdmin' => $isAdmin,
            'greeting' => $greeting,
            'stockUnits' => (int) Product::where('is_active', true)->sum('p_quantity'),
            'lowStockTotal' => Product::lowStock()->count(),
            'lowStock' => Product::lowStock()->with('category')->orderBy('p_quantity')->limit(5)->get(),
            'cashToday' => $this->cash->figures(today()),
        ];

        if ($isAdmin) {
            $people = User::orderBy('name')->get();
            $summaries = $this->activity->summaryForUsers($people->pluck('id'), $from, $to);

            $data += [
                'today' => $this->reports->summary($from, $to),
                'week' => $this->reports->lastDays(7),
                'pendingApprovals' => StockRequest::where('status', 'pending')->count(),
                'expensesToday' => (float) Expense::whereDate('expense_date', now()->toDateString())->sum('amount'),
                'team' => $people->map(fn (User $p) => ['user' => $p, 's' => $summaries[$p->id]]),
                'remitByUser' => Remittance::whereBetween('remitted_at', [$from, $to])
                    ->selectRaw('user_id, SUM(amount) as total')
                    ->groupBy('user_id')
                    ->pluck('total', 'user_id'),
                'teamFeed' => $this->activity->teamFeed($people, $from, $to, 10),
                'recentReceipts' => Sale::with('cashier')->latest('created_at')->limit(5)->get(),
            ];
        } else {
            $data += [
                'mine' => $this->activity->summary($user, $from, $to),
                'myFeed' => $this->activity->feed($user, $from, $to)->take(8),
                'myRemitted' => (float) Remittance::where('user_id', $user->id)->whereBetween('remitted_at', [$from, $to])->sum('amount'),
                'myPending' => StockRequest::where('requested_by', $user->id)->where('status', 'pending')->count(),
            ];
        }

        return $data;
    }
}
```

The controller now obtains its user from the request, delegates data preparation through constructor-resolved dependencies, and returns the same dashboard view. The service preserves the original queries, date ranges, data keys and admin/employee branches. HTTP tests and direct service tests verify both roles and ensure employee responses exclude the admin team/store-summary data.

```mermaid
flowchart LR
    Request[Authenticated request] --> Controller[DashboardController.index]
    Controller --> Data[DashboardDataService.for]
    Controller --> View[dashboard view]
    Data --> Reports[ReportService]
    Data --> Activity[ActivityService]
    Data --> Cash[CashService]
    Data --> Models[Existing models]
```

## Step 4: Identified OCP violation

`DiscountFactory::make()` originally uses a `match` expression that directly constructs fixed and percentage discounts. Adding another rule type requires editing this dispatch method. This is an OCP limitation at the discount-creation boundary, even though the existing `DiscountRule` contract and bounded calculation classes already provide useful polymorphism.

### Before — actual original discount factory

[Repository source at `e59bc03`](https://github.com/kyletagoon/invenPOS/blob/e59bc03/app/Discounts/DiscountFactory.php)

```php
<?php

namespace App\Discounts;

class DiscountFactory
{
    public function make(?string $type, float $value = 0): DiscountRule
    {
        return match ($type) {
            'fixed'   => new FixedDiscount($value),
            'percent' => new PercentDiscount($value),
            default   => new NoDiscount(),
        };
    }
}
```

## Step 5: OCP through registered creators

### After — factory delegates through an abstraction

[Repository source at `10044e7`](https://github.com/kyletagoon/invenPOS/blob/10044e72dc55fb175067edb5b465d3c84e87fdf8/app/Discounts/DiscountFactory.php)

```php
<?php

namespace App\Discounts;

class DiscountFactory
{
    /** @param iterable<DiscountCreator> $creators */
    public function __construct(private iterable $creators) {}

    public function make(?string $type, float $value = 0): DiscountRule
    {
        foreach ($this->creators as $creator) {
            if ($creator->type() === $type) {
                return $creator->create($value);
            }
        }

        // Preserve the safe existing behavior for absent/unsupported types.
        return new NoDiscount;
    }
}
```

### Creator contract

[Repository source at `10044e7`](https://github.com/kyletagoon/invenPOS/blob/10044e72dc55fb175067edb5b465d3c84e87fdf8/app/Discounts/DiscountCreator.php)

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

### Fixed discount creator

[Repository source at `10044e7`](https://github.com/kyletagoon/invenPOS/blob/10044e72dc55fb175067edb5b465d3c84e87fdf8/app/Discounts/FixedDiscountCreator.php)

```php
<?php

namespace App\Discounts;

class FixedDiscountCreator implements DiscountCreator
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

### Percentage discount creator

[Repository source at `10044e7`](https://github.com/kyletagoon/invenPOS/blob/10044e72dc55fb175067edb5b465d3c84e87fdf8/app/Discounts/PercentDiscountCreator.php)

```php
<?php

namespace App\Discounts;

class PercentDiscountCreator implements DiscountCreator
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

### Composition-root registration — actual provider excerpt

[Repository source at `10044e7`](https://github.com/kyletagoon/invenPOS/blob/10044e72dc55fb175067edb5b465d3c84e87fdf8/app/Providers/DomainServiceProvider.php)

```php
        // New discount types provide a creator and register it at this boundary.
        $this->app->tag([FixedDiscountCreator::class, PercentDiscountCreator::class], 'discount.creators');
        $this->app->bind(DiscountFactory::class, fn ($app) => new DiscountFactory($app->tagged('discount.creators')));
```

The existing checkout consumer still calls `$this->discounts->make($type, $value)` and receives a `DiscountRule`. To extend factory creation, add an implementation of `DiscountCreator` and register it in the `discount.creators` tag. The factory's selection algorithm remains unchanged. Explicit wiring at the composition root is the intended extension boundary. No additional payment method or discount option is exposed to store users by this activity. A genuinely new user-facing discount type would also need an agreed business rule, allowed request values, UI support, and end-to-end tests.

Unsupported, empty and null types still produce `NoDiscount`. Fixed/percentage rules keep their original clamping and rounding behavior through the unchanged `BoundedDiscount` contract. The new extension test registers a test-only creator through Laravel's container, proves it works through the normal factory, and checks that the existing types still work. That test-only rule is not registered in the running application.

```mermaid
classDiagram
    class DiscountFactory {
        -iterable creators
        +make(type, value) DiscountRule
    }
    class DiscountCreator {
        <<interface>>
        +type() string
        +create(value) DiscountRule
    }
    class FixedDiscountCreator
    class PercentDiscountCreator
    class DiscountRule {
        <<interface>>
        +calculate(amount) float
    }
    class FixedDiscount
    class PercentDiscount
    DiscountFactory --> DiscountCreator : delegates creation
    FixedDiscountCreator ..|> DiscountCreator
    PercentDiscountCreator ..|> DiscountCreator
    FixedDiscountCreator --> FixedDiscount : creates
    PercentDiscountCreator --> PercentDiscount : creates
    FixedDiscount ..|> DiscountRule : via BoundedDiscount
    PercentDiscount ..|> DiscountRule : via BoundedDiscount
```

## Step 6: Refactoring reflection

The SRP refactor improves cohesion by making the controller responsible for the HTTP response and the extracted service responsible for preparing one dashboard use case. Dashboard data can now be exercised directly with an explicit user instead of relying on the global authentication facade inside the data preparation logic. Existing domain services retain their calculations, while role-specific data selection remains visible and testable. The controller no longer needs to know the stock queries, summary assembly, or feed selection.

The OCP refactor reduces coupling between discount selection and concrete constructors. Creators implement a small contract and the factory depends on that contract, while Laravel's provider supplies the supported implementations. Adding a creator extends the factory without editing its dispatch method. Private dependencies hide wiring details from the checkout consumer, and the shared bounded calculation contract preserves consistent behavior. These changes improve modularity and maintainability; class extraction by itself is not evidence of faster execution.

## Verification and limits

- Full suite on this activity branch: **106 tests, 744 assertions passed**, including the original 102 tests and four new regression tests in `SrpOcpRefactoringTest`.
- New tests cover admin versus employee dashboard output, employee totals excluding another user's activity, discount bounds/rounding/fallback, and a newly registered creator without dispatcher changes.
- Separate baseline profile harness re-run unchanged: **2 tests, 48 assertions passed** with 20/200-product fixtures. Dashboard query counts remain **42 / 41 / 41** across three samples at each size, as before. The goal here is structural refactoring, not a speed claim.
- Browser checks of seven read pages and the notification JSON endpoint passed with no page JavaScript errors; authentication regression checks passed (stale form, bad credentials, failed refresh/retry, non-JavaScript fallback).
- Laravel Pint on changed PHP, Blade view compilation, production asset build, and `git diff --check` passed.

No migration, data conversion, cache addition, or change to discount/stock/payment policies is included. This is the SRP/OCP activity only. The broader SOLID lab, Adapter, Observer, and three-pattern submission still need their own work and evidence; they are not marked complete by this report.

## Step 7: Submission

Submit this report with your real group details, the included before-and-after code/diagrams, and the repository/PR link. The old snippets remain recoverable with:

```bash
git show e59bc03:app/Http/Controllers/DashboardController.php
git show e59bc03:app/Discounts/DiscountFactory.php
```

The implementation is independently reviewable on `activity/srp-ocp`. The separate checklist and QA branches also start from the same main baseline; their documents/tests do not need to be copied into this PR. Merge their PRs individually when reviewed, then start the remaining activities from the updated main.
