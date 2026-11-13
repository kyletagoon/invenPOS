<?php

namespace App\Providers;

use App\Bell\BellService;
use App\Bell\EventBellSource;
use App\Bell\LowStockBellSource;
use App\Bell\MyRequestResultBellSource;
use App\Bell\PendingApprovalBellSource;
use App\Contracts\PaymentReferenceRepository;
use App\Contracts\StockAdjuster;
use App\Contracts\StockRequestSubmitter;
use App\Contracts\StockReviewer;
use App\Discounts\DiscountFactory;
use App\Discounts\FixedDiscountCreator;
use App\Discounts\PercentDiscountCreator;
use App\Exports\ExportRegistry;
use App\Exports\SalesCsvExporter;
use App\Repositories\EloquentPaymentReferenceRepository;
use App\Services\StockApprovalService;
use Illuminate\Support\ServiceProvider;

/**
 * The one place that connects contracts (interfaces) to the real classes.
 * This is where you add a new bell source or a new export format.
 */
class DomainServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // New discount types provide a creator and register it at this boundary.
        $this->app->tag([FixedDiscountCreator::class, PercentDiscountCreator::class], 'discount.creators');
        $this->app->bind(DiscountFactory::class, fn ($app) => new DiscountFactory($app->tagged('discount.creators')));

        // Storage behind a contract (DIP)
        $this->app->bind(PaymentReferenceRepository::class, EloquentPaymentReferenceRepository::class);

        // One service, three thin contracts (ISP)
        $this->app->singleton(StockApprovalService::class);
        $this->app->bind(StockRequestSubmitter::class, StockApprovalService::class);
        $this->app->bind(StockAdjuster::class, StockApprovalService::class);
        $this->app->bind(StockReviewer::class, StockApprovalService::class);

        // Bell notifications (OCP): add a new class here to add a new kind of notification
        $this->app->tag([
            EventBellSource::class,
            LowStockBellSource::class,
            PendingApprovalBellSource::class,
            MyRequestResultBellSource::class,
        ], 'bell.sources');
        $this->app->bind(BellService::class, fn ($app) => new BellService($app->tagged('bell.sources')));

        // Report exports (OCP): add a new class here to add a new format (for example Excel)
        $this->app->tag([
            SalesCsvExporter::class,
        ], 'report.exporters');
        $this->app->bind(ExportRegistry::class, fn ($app) => new ExportRegistry($app->tagged('report.exporters')));
    }
}
