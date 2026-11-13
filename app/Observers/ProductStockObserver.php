<?php

namespace App\Observers;

use App\Models\Product;
use App\Models\User;
use App\Services\StockAlertService;
use App\Mail\InstantStockAlert;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Log;

class ProductStockObserver
{
    public function __construct(private StockAlertService $alerts)
    {
    }

    public function updated(Product $product): void
    {
        // Only run if the quantity actually changed
        if (! $product->wasChanged('p_quantity')) {
            return;
        }

        $oldQty = (int) $product->getOriginal('p_quantity');
        $newQty = (int) $product->p_quantity;
        $reorderLevel = (int) $product->reorder_level;

        // 1. Trigger Notification Bell (In-app)
        $this->alerts->check($product, $oldQty, $newQty);

        // 2. Check if it crossed the threshold
        $justHitReorder = ($oldQty > $reorderLevel && $newQty <= $reorderLevel);
        $justHitZero = ($oldQty > 0 && $newQty <= 0);

        if ($justHitReorder || $justHitZero) {
            
            // Log that the trigger worked
            Log::info("Stock Alert Triggered for {$product->p_name}. Old: {$oldQty}, New: {$newQty}");

            // Find admins
            $emails = User::role('admin')
                ->where('is_active', true)
                ->whereNotNull('email')
                ->where('email', '!=', '')
                ->pluck('email')
                ->toArray();

            if (empty($emails)) {
                Log::error("Stock Alert FAILED: No admin emails found in the database.");
                return;
            }

            $kind = $newQty <= 0 ? 'out' : 'low';
            
            $item = [
                'name'     => $product->p_name,
                'sku'      => $product->sku,
                'category' => $product->category?->category_name,
                'qty'      => (int) $product->p_quantity,
                'reorder'  => (int) $product->reorder_level,
                'file'     => $this->imageFile($product),
                'url'      => $product->image_url,
            ];

            try {
                Mail::to($emails)->send(new InstantStockAlert($kind, $item));
                Log::info("Stock Alert Email Sent to: " . implode(', ', $emails));
            } catch (\Exception $e) {
                Log::error("Failed to send stock alert email: " . $e->getMessage());
            }
        }
    }

    private function imageFile(Product $product): ?string
    {
        $url = $product->image_url;
        if (! $url) return null;

        $path = parse_url($url, PHP_URL_PATH) ?: '';
        $pos = strpos($path, '/storage/');
        if ($pos !== false) $path = substr($path, $pos);

        $file = public_path(ltrim($path, '/'));
        return is_file($file) ? $file : null;
    }
}