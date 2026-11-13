# Payment demonstration

This is an internal simulator, not Xendit/PayMongo sandbox integration and not a real wallet service. It needs no provider account, API keys, wallet credentials, or money.

## Enable on the demonstration installation

1. Update the safety branch and run `php artisan migrate`.
2. Add `PAYMENT_SIMULATION_ENABLED=true` to your local `.env`.
3. Run `php artisan optimize:clear`.
4. Log in as an administrator. Open **POS → Payment simulation — no real sale**.

## Instructor demonstration

1. Enter an amount, choose a simulated QR Ph, GCash, or Maya method, and generate a request.
2. The cashier screen shows **Pending** and a QR code. This QR opens only a mock wallet page; it is not payable through banking or wallet apps.
3. Click **Open mock customer wallet**, or scan the QR with a phone's normal camera.
4. On the mock page, choose **Simulate successful payment**. The cashier screen automatically shows **PAID — SIMULATED** within a few seconds.
5. Open the demo receipt. It is prominently marked as a demonstration and cannot be used for exchanges.
6. Generate another request to demonstrate failure, expiry, or cancellation. A pending request also expires automatically after two minutes.

For phone scanning, open the cashier page through a LAN-accessible address on the same Wi-Fi before generating the code. A QR containing `localhost` cannot reach your computer from a phone. Opening the mock wallet in a second tab is sufficient for a demonstration.

## Isolation and deployment

- Demo data lives only in `demo_payments`. No real sales, payments, inventory movements, receipt numbers, reports, or wallet balances are changed.
- Creation requires an admin login. Mock wallet actions use unguessable request IDs and CSRF protection, and can only update demo records.
- Completion is idempotent. Success cannot overwrite expiry or failure, duplicate clicks cannot create sales, and expired requests cannot later succeed.
- Production defaults to disabled. Keep `PAYMENT_SIMULATION_ENABLED=false` on the real store installation, then run `php artisan optimize:clear`.
- This does not demonstrate a real provider callback or verify real money. A future live integration requires a merchant account, verified provider notifications, and separate production testing.
