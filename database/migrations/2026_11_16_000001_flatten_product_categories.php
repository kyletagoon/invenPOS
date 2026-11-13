<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $categories = DB::table('categories')->get()->keyBy('id');
        $ancestors = function ($id) use ($categories): array {
            $ids = [];
            while ($id !== null && $categories->has($id)) {
                if (in_array((int) $id, $ids, true)) {
                    throw new RuntimeException('Fix circular category links before flattening categories.');
                }
                $ids[] = (int) $id;
                $id = $categories[$id]->parent_id;
            }

            return $ids;
        };
        $moves = [];
        foreach ($categories as $category) {
            $path = $ancestors($category->id);
            $root = end($path);
            if ($root !== (int) $category->id) {
                $moves[$category->id] = $root;
            }
        }
        $affected = array_unique(array_merge(array_keys($moves), array_values($moves)));
        $products = DB::table('products')->get(['id', 'category_id']);
        $assignments = $products->filter(fn ($product) => isset($moves[$product->category_id]))->values()->all();
        $eventChanges = [];
        foreach (DB::table('events')->whereIn('scope', ['categories', 'selected', 'category_tree'])->get() as $event) {
            $categoryIds = DB::table('event_category')->where('event_id', $event->id)->pluck('category_id')->all();
            $productIds = DB::table('event_product')->where('event_id', $event->id)->pluck('product_id')->all();
            $snapshot = (bool) array_intersect($categoryIds, $affected);
            if (! $snapshot && $event->scope !== 'category_tree') {
                continue;
            }
            $matched = $event->scope === 'selected' ? $productIds : [];
            if ($snapshot) {
                foreach ($products as $product) {
                    $included = $event->scope === 'category_tree'
                        ? (bool) array_intersect($categoryIds, $ancestors($product->category_id))
                        : in_array($product->category_id, $categoryIds);
                    if ($included) {
                        $matched[] = $product->id;
                    }
                }
            }
            $eventChanges[] = ['id' => $event->id, 'scope' => $event->scope,
                'categories' => $categoryIds, 'products' => $productIds,
                'snapshot' => $snapshot, 'matched' => array_values(array_unique($matched))];
        }

        // Preserve a rollback snapshot before removing any category rows.
        if (! Schema::hasTable('category_flattening_archives')) {
            Schema::create('category_flattening_archives', function (Blueprint $table) {
                $table->id();
                $table->longText('payload');
            });
        }
        DB::transaction(function () use ($categories, $assignments, $eventChanges, $moves) {
            DB::table('category_flattening_archives')->insert(['payload' => json_encode([
                'categories' => $categories->values()->all(), 'assignments' => $assignments,
                'events' => $eventChanges, 'moves' => $moves,
            ], JSON_THROW_ON_ERROR)]);
            foreach ($eventChanges as $event) {
                DB::table('events')->where('id', $event['id'])->update(['scope' => $event['snapshot'] ? 'items' : 'categories']);
                if (! $event['snapshot']) {
                    continue;
                }
                DB::table('event_category')->where('event_id', $event['id'])->delete();
                DB::table('event_product')->where('event_id', $event['id'])->delete();
                foreach (array_chunk($event['matched'], 500) as $ids) {
                    DB::table('event_product')->insert(array_map(fn ($id) => ['event_id' => $event['id'], 'product_id' => $id], $ids));
                }
            }
            foreach ($moves as $child => $root) {
                DB::table('products')->where('category_id', $child)->update(['category_id' => $root]);
            }
            DB::table('categories')->whereIn('id', array_keys($moves))->delete();
        });
        // parent_id stays only as legacy schema for rollback. The application
        // no longer reads it or accepts parent assignments.
    }

    public function down(): void
    {
        $payload = DB::table('category_flattening_archives')->value('payload');
        if ($payload) {
            $backup = json_decode($payload, true, 512, JSON_THROW_ON_ERROR);
            DB::transaction(function () use ($backup) {
                foreach ($backup['categories'] as $category) {
                    DB::table('categories')->insertOrIgnore(array_replace($category, ['parent_id' => null]));
                }
                foreach ($backup['categories'] as $category) {
                    DB::table('categories')->where('id', $category['id'])->update(['parent_id' => $category['parent_id']]);
                }
                foreach ($backup['assignments'] as $product) {
                    DB::table('products')->where('id', $product['id'])
                        ->where('category_id', $backup['moves'][$product['category_id']])
                        ->update(['category_id' => $product['category_id']]);
                }
                foreach ($backup['events'] as $event) {
                    if (! DB::table('events')->where('id', $event['id'])->exists()) {
                        continue;
                    }
                    DB::table('events')->where('id', $event['id'])->update(['scope' => $event['scope']]);
                    foreach (['event_category' => ['categories', 'category_id'], 'event_product' => ['products', 'product_id']] as $table => [$key, $column]) {
                        DB::table($table)->where('event_id', $event['id'])->delete();
                        foreach ($event[$key] as $id) {
                            if (DB::table($key === 'categories' ? 'categories' : 'products')->where('id', $id)->exists()) {
                                DB::table($table)->insert(['event_id' => $event['id'], $column => $id]);
                            }
                        }
                    }
                }
            });
        }
        Schema::dropIfExists('category_flattening_archives');
    }
};
