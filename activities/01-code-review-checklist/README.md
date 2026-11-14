# Activity 1 — Code Review Checklist

Project: InvenPOS  
Group leader / members: **Complete with your actual names before submission.**  
Review baseline: `e59bc03` (main after the unsaved-work warning was merged).

This is the project-specific checklist required by **Code-Review-Checklist.pdf**. A checkbox is a question for the reviewer, not a claim that the system has already passed it. Record Pass / Fail / Not applicable, evidence (file, test or screenshot), and follow-up issue for each item. Review the complete change against its base commit.

## Logic & control flow — 35% of review effort

- [ ] L1. Does checkout calculate item and order discounts once, keep discount amounts between zero and their applicable subtotal, and round money consistently? Inspect `CheckoutService`, `BoundedDiscount`, and discount boundary tests.
- [ ] L2. Does each sale or exchange validate current available stock inside its database transaction, and roll back stock, payments, and records together on failure? Inspect `CheckoutService`, `ExchangeService`, and insufficient-stock tests.
- [ ] L3. Does an exchange use the amount actually paid for returned items, reject a replacement basket below the credit, and collect exactly the required top-up without issuing a new sale receipt? Check `ExchangeTopupTest` and the memo.
- [ ] L4. Do repeat checkout/exchange submissions avoid duplicate transactions, stock deductions, and payments, including a retry after an interrupted response? Check idempotency-key handling and retry tests; inspect database constraints.
- [ ] L5. Do voids and exchanges affect reports and cash totals once, with good returns reversing their applicable cost and damaged returns excluded from available stock? Check `ReportService`, `CashService`, and accounting assertions.
- [ ] L6. Do period filters include the correct start/end boundaries for today, last month, three/six months, and year in the configured store timezone? Check `ReportPeriod` and report/receipt/activity tests.
- [ ] L7. Do POS, exchange, scanner, and leave-warning flows handle empty carts, unavailable/deleted products, cancellation, pending saves, and expired sessions without losing work unexpectedly? Run the relevant feature and browser regressions.

## Input validation & security — 25% of review effort

- [ ] S1. Do protected routes enforce authentication and the required role on the server, particularly user administration, whole-sale voiding, and stock approvals? Test employee requests directly, independent of hidden UI controls.
- [ ] S2. Do checkout, exchange, and stock endpoints reject negative, fractional, oversized, missing, and tampered quantities, IDs, prices, discounts, and payment amounts? Check Form Requests and service validation.
- [ ] S3. Are queries parameterized through Eloquent/query bindings, with request input excluded from interpolated raw SQL, column names, and sort expressions? Search `selectRaw`, `whereRaw`, and `orderByRaw`; apply an allowlist where needed.
- [ ] S4. Are passwords/PINs hashed, secrets supplied by environment/configuration, and credentials, tokens, and customer payment references excluded from logs and committed fixtures? Review the diff and secret-scanner findings without printing real secrets.
- [ ] S5. Do modifying requests require CSRF protection, expired sessions redirect correctly, failed login attempts remain visible, and session/token regeneration preserve one-attempt login? Check authentication middleware and `login-refresh.py`.
- [ ] S6. Are uploaded images/evidence validated for size, MIME/type and ownership, are rendered user values escaped, and do static-analysis findings for unsafe uploads, XSS, or dangerous calls have a reviewed resolution? Check validation, Blade output, and scanner results.
- [ ] S7. Does entering an e-payment reference remain recordkeeping rather than proof of receipt, with server validation, duplicate-reference rejection, and explicit staff verification of the store's account? Check `PaymentRules`, ledger constraints, and payment tests.

## Resource management — 20% of review effort

- [ ] R1. Do transactions release locks through commit/rollback on success and exception, and avoid network/email work while inventory locks are held? Review transactional boundaries and failure tests.
- [ ] R2. Do list queries use eager loading, pagination/limits, or aggregation where appropriate, without query count growing once per rendered row? Compare baseline query profiles at different dataset sizes.
- [ ] R3. Do CSV/Excel exports stream or use bounded memory where supported, and close file handles/remove temporary files even on exceptions? Inspect export implementations and failure cleanup.
- [ ] R4. Do QR scanner camera tracks stop on close/navigation, and are event listeners, timers, and repeated scanner instances cleaned up? Run scanner lifecycle checks; physical webcam focus still requires a device test.
- [ ] R5. Do cache entries have correct scope, expiry, and invalidation after product/event/stock changes, while checkout revalidates authoritative stock/prices? Review `EventBellSource` and any proposed cache addition.
- [ ] R6. Are external service timeouts/failures and database exceptions handled visibly with actionable recovery, without marking an unverified payment successful? Test failed login refresh, interrupted checkout, and notification failure handling.

## Code maintainability — 20% of review effort

- [ ] M1. Does each changed class have a focused reason to change (SRP), with HTTP handling separated from substantial business calculations, queries, and formatting? Document the responsibilities before extracting a service.
- [ ] M2. Can a new discount/export/notification variant be added through an implementation and explicit registration without editing the dispatch algorithm (OCP)? Demonstrate with a test-only extension.
- [ ] M3. Do all `DiscountRule` implementations obey the same nonnegative, bounded, rounded result contract and remain substitutable at zero, negative, and excessive inputs (LSP)? Use shared contract/boundary tests.
- [ ] M4. Are interfaces limited to methods their consumers need (ISP), and do orchestration services depend on suitable injected contracts rather than constructing external providers directly (DIP)? Inspect `app/Contracts`, providers, and constructor dependencies.
- [ ] M5. Do naming, module boundaries, private internals, and shared helpers improve cohesion/information hiding without duplicating stock, money, or payment rules? Review consumers as well as the extracted class.
- [ ] M6. Does each behavior-changing PR include meaningful success/failure tests, migration/rollback notes when relevant, accurate before/after evidence, and no unrelated rewrites? Require the applicable automated checks below.

## Weighting rationale

There are 26 checks, with at least five in every required category. We use the lecture's **35 / 25 / 20 / 20** percentages to allocate review effort, rather than treating every checkbox as an equal numeric score. Logic receives the largest share because incorrect inventory, exchange credit, and cash calculations directly affect this store. Security receives the next share because staff permissions, credentials, and payment records need protection. Resource management addresses variable POS response and device cleanup; maintainability makes the architecture easier to extend and safely review.

## Review workflow

1. Create one branch and PR per activity. Target roughly 200–400 changed lines per review where practical; split large work into focused commits/PRs and explain necessary exceptions such as evidence documents. Identify prerequisites explicitly.
2. Before review, run PHP syntax checks, Laravel Pint on changed PHP files, the relevant PHPUnit tests, and `npm run build`. Run browser checks for affected UI flows. Formatting/syntax are automated basics; human review concentrates on behavior, authorization, resource handling, contracts, and tradeoffs.
3. Use SAST/secret/dependency scanning when available and record the tool, scope, findings, and resolution. Running PHPUnit alone is not SAST. Use browser/request-level tests for DAST-style runtime checks; do not describe them as a complete security audit.
4. Acknowledge or begin review within 24 hours. If blocked, communicate the blocker and expected follow-up; never bypass an unresolved correctness issue just to meet this turnaround target.
5. Review the code, not the person. Say “Could this stock read become stale before the update? Please show the locking test,” rather than “You don't understand transactions.” Ask for evidence, distinguish required fixes from suggestions, and explain the user impact.
6. Record findings with checklist ID, severity, reproducible steps, and evidence. Fix/verify blocking findings, then review the final diff and merge through a PR. Pull the merged main before starting the next activity. Preserve the pre-refactor commit and code excerpts so the submitted old/new snippets remain verifiable.

## Submission notes

The checklist, rationale, and workflow above are the activity output. Add actual group details, review date, and any completed review evidence before exporting/submitting. This document is independent of the application's runtime `docs` folder and adds no caching or behavior changes.
