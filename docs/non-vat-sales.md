# Non-VAT sales

New checkouts use the selling price after item and order discounts as the amount payable. They always save a zero VAT rate and amount. The old VAT calculator and configuration have been removed; stale `VAT_RATE` or `VAT_INCLUSIVE` environment values cannot change checkout totals.

POS no longer shows VATable sales or VAT. New receipts omit the tax breakdown. Reports calculate profit from sales less item costs and expenses; non-VAT report ranges have no VAT line or export column. CSV and spreadsheet exports retain discounts, payments and correctly aligned total formulas.

Historical stored sales are not rewritten. A reprinted receipt with a previously recorded VAT rate retains its breakdown and uses that stored rate. Report ranges containing recorded tax show a Historical VAT amount/column, preserving historical profit calculations and totals. Database VAT columns remain for these records.

No new migration is needed. After pulling, run `npm run build` and `php artisan optimize:clear`.

`NonVatSalesTest` covers legacy inclusive/exclusive settings being ignored, zero tax on new sales, discounts and cash settlement, receipt rendering, profit calculations, both CSV layouts, spreadsheet formulas and historical records. Browser QA verified a real cash checkout with item and order discounts in the separate QA database.
