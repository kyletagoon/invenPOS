# Choosing items for a price event

New events offer three scopes:

- **All items:** applies across the store.
- **Categories and subcategories:** choose a category, optionally narrow to a subcategory, then click **Add category or subcategory**. Add more groups as needed. A group includes all its descendants, including products and subcategories added later. Adding a parent replaces redundant child selections.
- **Specific items:** choose a category and optional subcategory, then check the products to include. The category dropdown only filters the list; it does not put the whole category on sale. Checked products remain selected while browsing other categories. The summary lists all selections and allows removing them. **Select all shown** checks only products matching the current category and search. Uncategorized products have their own filter.

Only active products appear in the item picker. Events apply automatically in POS and checkout. Existing rules still apply: the lowest running event price wins, prices never exceed regular prices, and dates and the on/off switch control availability.

Previously saved events retain their original coverage. In particular, old mixed category-and-product events still include their originally selected categories and products. New category-tree and specific-item scopes use distinct stored values so that deploying the new form does not widen existing events.

After pulling, run `npm run build` and `php artisan optimize:clear`. No new migration is needed.

Validation includes `tests/Feature/EventSelectionTest.php` for category descendants, specific item pricing through checkout, inactive/missing products, legacy coverage, schedules and price limits. Browser QA covered category filtering, selections across filters, restoring selections after validation errors, saving each new scope, POS prices and the mobile layout using a separate test database.
