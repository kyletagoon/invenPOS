# Choosing items for a price event

Events offer three scopes:

- **All items:** applies across the store.
- **Selected categories:** choose a category, then click **Add category**. Add more categories as needed. Products later added to an included category also receive the event price.
- **Specific items:** choose a category, then check the products to include. The category dropdown only filters the list; it does not put the whole category on sale. Checked products remain selected while browsing other categories. The summary lists all selections and allows removing them. **Select all shown** checks only products matching the current category and search. Uncategorized products have their own filter.

Only active products appear in the item picker. Events apply automatically in POS and checkout. The lowest running event price wins, prices never exceed regular prices, and dates and the on/off switch control availability.

The category-flattening migration preserves the products covered by events affected by former subcategories; see `flat-categories.md`. Older mixed category-and-product events outside the converted hierarchy retain their existing coverage. New specific-item events include only checked products.

After pulling the category-only update, run `php artisan migrate`, `npm run build` and `php artisan optimize:clear`.
