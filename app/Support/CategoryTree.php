<?php

namespace App\Support;

use Illuminate\Support\Collection;

class CategoryTree
{
    private array $categories;

    public function __construct(Collection $categories)
    {
        $this->categories = $categories->keyBy('id')->all();
    }

    public function includes(array $selected, ?int $categoryId): bool
    {
        return (bool) array_intersect($selected, $this->ancestors($categoryId));
    }

    public function label(int $categoryId): string
    {
        return implode(' / ', array_map(fn ($id) => $this->categories[$id]->category_name,
            array_reverse($this->ancestors($categoryId))));
    }

    private function ancestors(?int $id): array
    {
        $ids = [];
        while ($id !== null && isset($this->categories[$id]) && ! in_array($id, $ids, true)) {
            $ids[] = $id;
            $parent = $this->categories[$id]->parent_id;
            $id = $parent === null ? null : (int) $parent;
        }

        return $ids;
    }
}
