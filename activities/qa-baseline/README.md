# Baseline QA and performance observations

Application baseline: `e59bc03` (main). Profile harness added on `qa/baseline`. These measurements precede the architecture activities and any new performance/cache changes.

## Executed checks

- Existing PHPUnit suite: **102 tests, 704 assertions passed**. Covers checkout/exchange/accounting, roles, events, categories, non-VAT sales, payments, session expiry, and authentication cases present in the suite. This is not a claim of complete coverage.
- New isolated read-page fixture test: **2 tests, 48 assertions passed**, with 20 and 200 products, matching numbers of one-item sales, and respectively 2 and 20 pending stock requests. One admin and one category per fixture; the final QA must also exercise store-sized datasets and employee flows.
- Browser smoke check: all seven HTML pages plus the notification JSON endpoint responded successfully; HTML headings and JSON structure checked; no page JavaScript errors. Three measured navigations per route.
- `npm run build`: passed.

## Server-side profile

PHP 8.4.27, PHPUnit 11.5.56, in-memory SQLite, Laravel test requests. Values below are the median of three sequential samples, including a first request. Query totals include request rendering; database time is instrumented by Laravel. These are local development observations, not XAMPP/MySQL or production latency targets. No arbitrary timing threshold is added to CI.

| Route | 20 products: ms / queries | 200 products: ms / queries |
|---|---:|---:|
| /dashboard | 10.55 / 41 | 11.85 / 41 |
| /pos | 4.57 / 9 | 10.88 / 9 |
| /products | 7.41 / 7 | 6.62 / 7 |
| /exchange | 3.05 / 5 | 3.33 / 5 |
| /receipts | 5.56 / 10 | 6.22 / 10 |
| /activity | 8.27 / 23 | 20.10 / 23 |
| /reports | 7.64 / 27 | 8.04 / 27 |
| /notifications | 2.08 / 5 | 4.35 / 13 |

Raw samples: [server](server-samples.json), [browser](browser-samples.json). The browser ran Chromium headless against a loopback Laravel development server and its separate QA SQLite database; that dataset differs from the isolated fixture above. Browser metrics include navigation TTFB, DOM-ready time, load time and decoded response size. Frontend/CDN/cache/network effects make these distinct from server-only timings.

## Findings and follow-up

1. **Confirmed query amplification:** `/notifications` performs 5 queries for 2 pending requests and 13 for a capped list of 10. `NotificationController::index()` reads `$req->product` while loading requests without `with('product')`. Add eager loading and verify query count stays bounded in the dedicated performance PR. Do not hide this with a cache.
2. **Activity volume:** activity response size and render time grow with the number of sale events. Review pagination/date-range limits with the client before changing visible behavior.
3. **Dashboard work:** approximately 41–42 queries in this fixture, despite bounded counts as products grow. Inspect repeated aggregates and actual store-sized profiles before optimizing.
4. **POS payload:** products are sent to the browser and event pricing can scan products again. Measure at the store's actual inventory size before choosing narrower queries, pagination, or caching.
5. **Existing cache:** `EventBellSource` already caches running events for 30 seconds. Any future cache needs documented freshness and invalidation rules. Stock and price validation during checkout must remain authoritative.

## Reproduce

```bash
php vendor/bin/phpunit
POS_QA_PROFILE=1 php vendor/bin/phpunit tests/Feature/BaselineReadPagesTest.php
npm run build
POS_QA_USERNAME=qa-user POS_QA_PASSWORD=qa-password \
  POS_QA_OUTPUT=/tmp/browser-samples.json python tests/browser/baseline.py
```

PHP tests use the configured in-memory testing database and `RefreshDatabase`. Browser checks require an isolated running QA server, valid admin credentials, and completed password-change requirements. `POS_QA_URL` and `CHROMIUM_BIN` are optional. Credentials are environment variables and are not included in result artifacts.

## Limits

This is a baseline, not final release approval, load testing, a complete security audit, or proof of a speedup. No SAST/dependency scanner or physical printer/webcam test was run as part of this baseline. Physical small-QR focus, real printing, Messenger screenshots, and checking incoming money in the client's wallet require manual/device checks. Browser timing does not authenticate payments. Re-run the regressions after each activity and compare performance only with matching fixtures/configuration.
