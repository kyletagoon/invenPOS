# Exchange product grid

Look up a receipt, set the return quantity and condition, then click eligible product cards to add replacements. Use **Replacing this receipt item** or **Choose replacements** to switch the receipt line being matched. The highlighted return card shows the active line.

The grid supports product images, name/SKU search, category and subcategory filters, QR scanning, current stock, and Same item / Same price badges. Clicking an already selected product increases its quantity; quantities can also be edited directly. Each original receipt line keeps its own replacement list, allowing multiple returned items and split replacements in one exchange.

Only the same product or products at the original unit price paid after discounts can be selected. The same product remains eligible if its current price changed. Displayed current prices do not introduce extra payments or refunds. Stock available on cards subtracts all replacement quantities already selected across the exchange. The server rechecks eligibility, quantity matching and stock inside the existing transaction when the exchange is completed.

Searching with Enter adds an exact eligible SKU/barcode match; it does not submit the form. A review lists each original-to-replacement mapping. Validation failures restore quantities, conditions and replacement mappings. The existing exchange memo is printed and no new sales receipt is created.

After pulling, run `npm run build` and `php artisan optimize:clear`. No new migration is needed.

Validation includes a receipt-lookup rendering regression in `ExchangeTest`, the existing exchange rules tests, and browser QA with a real multi-item exchange in a separate test database. Verified damaged returns, stock shared between receipt lines, category filters, QR selection, restoration after errors and mobile layout.

A read-only browser smoke check is available with Playwright and Chromium:

```sh
POS_QA_USERNAME=your-test-user POS_QA_PASSWORD=your-test-password POS_QA_RECEIPT=R-000001 python tests/browser/exchange-grid.py
```

Use a receipt with returnable items and an in-stock eligible replacement. Optional variables: `POS_QA_URL`, `CHROMIUM_BIN`. The smoke test blocks exchange POSTs and does not change inventory.
