# Unsaved work warning

Navigation inside the app asks **Keep editing** or **Discard and leave** when the current POS cart, exchange selections, or a protected form contains unfinished work. Escape keeps the work. The dialog does not save a draft; discarding really loses it.

Protected forms include products, restocking, categories, events, expenses, damaged stock, discount shortcuts, account settings, new users, sale void reasons, stock rejection reasons, opening cash, and remittances. Closing a changed Bootstrap form modal asks before discarding its fields. Search/filter forms and report downloads do not count as unsaved work. Saving a form normally does not prompt for that same form, but another unfinished form or POS cart still needs confirmation.

A pending POS checkout blocks application navigation until the response arrives. Successful checkout clears the sale guard. Automatic session expiry bypasses the guard so the login redirect can proceed. Refresh, browser history navigation, and closing the tab use the browser's native warning when the browser supports it; browsers control its text and may suppress it without prior user interaction. No custom browser-history interception is installed.

The shared script waits until page modules have initialized fields before taking initial form snapshots. Empty upload controls and changes reverted to their original values do not trigger warnings. New forms can opt in with `data-unsaved="a short label"`. Custom editors register providers through `window.UnsavedChanges.register`; providers can expose `form`, `isDirty`, `isBusy`, `message`, and `busyMessage`. Modules loaded earlier can register on the `unsaved-ready` window event. Navigation forms must use `requestSubmit()` so their submit event is checked. Existing approved destructive actions use `commitForm()` after their own confirmation.

## Verification

Run the PHP test suite and `npm run build`. The Playwright regression uses an isolated QA database/server with an admin account, an opening cash entry, an in-stock product, a returnable receipt, and an existing event with a Delete button. Do not run it against a live store. Product creation, event deletion and checkout responses are intercepted; actual login/logout requests still run.

```bash
POS_QA_USERNAME=qa-user POS_QA_PASSWORD=qa-password POS_QA_RECEIPT=R-000001 \
  python tests/browser/unsaved-warning.py
```

Optional variables: `POS_QA_URL` (default `http://127.0.0.1:8000`) and `CHROMIUM_BIN`. The checks cover clean navigation, preserved drafts, confirmed discard, exchange lookup, empty file inputs, reverted fields, modal closure, saving forms, pending/completed checkout, chained destructive confirmations, explicit logout, native refresh protection, and session expiry.
