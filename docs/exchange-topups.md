# Exchanges with additional payment

Policy: compare the **total current value of the replacement basket** with the **actual amount originally paid for the returned items**, after discounts. Quantities may differ. Two ₱100 returned items can become one ₱250 replacement with a ₱50 top-up. Same-value exchanges need no payment. A lower-value basket is blocked; there are no refunds or unused credits. Current prices apply even to the same product, so a price increase is payable.

Return credit is allocated from the original receipt total in cents. Partial returns use cumulative allocation so every original cent is credited at most once, including receipts with order discounts. The server recalculates credit, current event prices, top-up and stock inside a transaction. It does not trust browser totals. Return quantities cannot exceed the original purchase minus prior returns.

The product grid builds one replacement basket. It supports search, a category filter, QR selection, quantity editing and stock limits. Cashiers enter the received cash or use Exact amount; only cash may have change. Electronic top-ups are prefilled to the exact amount and require the full reference plus manual confirmation in the store's own account. No screenshot upload or live payment-provider verification is involved. Each top-up currently uses one payment method.

The original sales receipt is retained. An exchange memo records return credit, replacement values and quantities, additional payment, full reference, cash received and change. Product name, SKU, price and cost snapshots preserve new exchange details even if the catalog later changes. A request UUID prevents a repeated submission from charging or moving stock twice.

## Accounting

- Top-up payments use the existing payments table with an exchange owner and no sale owner. Payment reference uniqueness is shared with POS sales, including the database uniqueness guard.
- Cash drawer and electronic-payment reports include the net top-up on the exchange date. Change is not revenue. Normal sales transaction counts do not increase.
- Overall receipts equal original sales plus exchange top-ups. The full replacement value is not counted again as another sale.
- Cost of goods is adjusted by replacement cost less the original saved cost of good returned items. Damaged returns do not reverse the original cost. Historical exchanges retain their previously stored accounting; unknown old credit/value details are marked as not recorded.
- Activity and exchange reports show products, quantities, credit, replacement value, top-up and payment details. CSV/Excel exports include the exchange section and additional-receipt totals. Product rankings and product sales sheets describe original sales; exchange movements are listed separately.

This is a selling-value rule; inventory cost and event pricing remain governed by the existing catalog.

## Updating

Run `php artisan migrate`, `npm run build` and `php artisan optimize:clear` after pulling. The payment-schema rollback refuses to remove paid exchange records. Preserve their schema and history when considering a deployment rollback.

`ExchangeTopupTest` covers different quantities, discounted and partial credits, insufficient/extra payments, manual verification, all electronic methods, cross-POS duplicate references, database uniqueness, retries, damaged stock, accounting dates, cash summaries, receipt access and exports. Browser QA performed real cash, GCash and same-value exchanges in a separate QA database and checked persisted amounts and inventory. Physical printer and wallet-provider authentication are not simulated by these checks.
