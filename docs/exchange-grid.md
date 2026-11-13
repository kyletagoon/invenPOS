# Exchange product grid

Look up the original receipt. Return quantities start blank. Check **Include this item** to select one unit, or check **Exchange all returnable items** to fill every remaining return quantity. Quantities stay editable, and partial selections make the select-all checkbox indeterminate. Set each selected item’s condition. Click product cards to build a replacement basket; quantities may differ from the number returned. The grid supports images, name/SKU search, category filtering, QR scanning, current prices and available stock. Clicking an item again increases its quantity; it can also be edited or removed in the basket.

The replacement basket must cover the original amount paid for the selected returns. Pay any difference. Current prices apply to all replacements. Lower-value baskets, refunds and unused credit are blocked. The original receipt stays unchanged, and the exchange memo contains the new financial details. See `exchange-topups.md` for credit allocation, payment and reporting rules.

Entering an exact SKU and pressing Enter adds an item; searching does not submit the exchange. A review shows returns, the replacement basket, credit and top-up. Validation errors restore the basket and original request UUID; electronic payment confirmation must be checked again.

After pulling, run `php artisan migrate`, `npm run build` and `php artisan optimize:clear`.

A read-only smoke check is available with Playwright and Chromium:

```sh
POS_QA_USERNAME=your-test-user POS_QA_PASSWORD=your-test-password POS_QA_RECEIPT=R-000001 python tests/browser/exchange-grid.py
```

Use a receipt with returnable items and an in-stock product worth at least one returned unit's credit. Optional variables: `POS_QA_URL`, `CHROMIUM_BIN`. The test blocks exchange POSTs and does not change inventory.
