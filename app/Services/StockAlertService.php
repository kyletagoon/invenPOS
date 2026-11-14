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
