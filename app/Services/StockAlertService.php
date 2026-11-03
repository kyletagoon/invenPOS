<?php

namespace App\Services;

use App\Mail\InstantStockAlert;
use App\Models\Product;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

class StockAlertService
{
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
            'name'     => $product->p_name,
            'sku'      => $product->sku,
            'category' => $product->category?->category_name,
            'qty'      => $new,
            'reorder'  => $reorder,
            'file'     => $this->imageFile($product),
            'url'      => $product->image_url,
        ];

        // Wait until the sale is saved (and not rolled back), then send after the page has loaded.
        DB::afterCommit(function () use ($kind, $item) {
            app()->terminating(function () use ($kind, $item) {
                try {
                    $to = User::role('admin')
                        ->where('is_active', true)
                        ->whereNotNull('email')
                        ->where('email', '!=', '')
                        ->pluck('email')
                        ->all();

                    if ($to) {
                        Mail::to($to)->send(new InstantStockAlert($kind, $item));
                    }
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