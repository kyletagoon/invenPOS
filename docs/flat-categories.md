# Categories without subcategories

The application uses one category per product. The Categories page lists the category name and number of product records assigned to it, including inactive products. The count is not the number of pieces in stock. Add and edit forms accept only a category name; deleting a category containing products remains blocked.

Products, POS, Damaged Items, Events and the Exchange grid now use a single category selector/filter. Specific-item events still let staff filter by category and check individual items.

## Existing data

Run the new migration when updating. Products assigned to former subcategories are moved to their top-level parent. For example, Bottoms with 1 direct product and Jeans with 4 becomes Bottoms with 5 products. Nested levels are handled too. Product names, SKUs, prices, inventory quantities, images and sales are preserved.

Category-based events affected by the merge are converted to specific-item events containing their previously covered products. This prevents a Jeans-only event from expanding to all Bottoms after the merge. Such converted events cover that saved selection; newly added products must be selected in a new event as appropriate. New whole-category events continue to include products later added to their category.

The migration archives original categories, moved product assignments and changed event links in `category_flattening_archives`. Its rollback can restore the previous hierarchy and mappings. The old nullable `parent_id` database column remains only for rollback compatibility; the application neither uses it nor accepts parent assignments. Do not delete the archive if rollback may be needed. Rolling back the data conversion also requires checking out the corresponding older application version.

## Update

```sh
php artisan migrate
npm run build
php artisan optimize:clear
```

Validation: `FlatCategoryTest` covers counts, forbidden parent assignments, forms and filters, a nested-category upgrade, product/stock/SKU preservation, event coverage and restoring the snapshot. Browser QA verified 5-product and 7-product merged categories, category add/edit, product reassignment, POS category chips, Events, Damaged Items and the Exchange grid using a separate QA database.
