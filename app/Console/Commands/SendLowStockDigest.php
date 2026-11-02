<?php

namespace App\Console\Commands;

use App\Mail\LowStockDigest;
use App\Models\Product;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;

class SendLowStockDigest extends Command
{
    protected $signature = 'stock:low-digest {--to= : Send only to this email address (for testing)}';

    protected $description = 'Email the admins a list of products that are low or out of stock';

    public function handle(): int
    {
        $products = Product::with('category')
            ->where('is_active', true)
            ->whereColumn('p_quantity', '<=', 'reorder_level')
            ->orderBy('p_quantity')
            ->orderBy('p_name')
            ->get();

        if ($products->isEmpty()) {
            $this->info('Nothing is low on stock. No email sent.');

            return self::SUCCESS;
        }

        $to = $this->option('to')
            ? [$this->option('to')]
            : User::role('admin')
                ->where('is_active', true)
                ->whereNotNull('email')
                ->where('email', '!=', '')
                ->pluck('email')
                ->all();

        if (! $to) {
            $this->warn('No admin has an email address. No email sent.');

            return self::FAILURE;
        }

        $out = $products->filter(fn ($p) => (int) $p->p_quantity <= 0)->count();
        $low = $products->count() - $out;

        $items = $products->take(40)->map(fn ($p) => [
            'name'     => $p->p_name,
            'sku'      => $p->sku,
            'category' => $p->category?->category_name,
            'qty'      => (int) $p->p_quantity,
            'reorder'  => (int) $p->reorder_level,
            'file'     => $this->imageFile($p),
            'url'      => $p->image_url,
        ])->values()->all();

        Mail::to($to)->send(new LowStockDigest($items, $out, $low, max(0, $products->count() - 40)));

        $this->info('Low-stock email sent to: ' . implode(', ', $to));

        return self::SUCCESS;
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