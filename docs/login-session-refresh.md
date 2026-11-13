# Login session refresh

A login form left open after its session expired could submit an outdated CSRF token. The existing 419 handler redirected back to login, and the login template did not display its expiry flash message. This reproduced a silent first-attempt reset despite correct credentials.

The login form now requests its current session token immediately before posting credentials. The browser receives the matching cookie/token pair, then submits the ordinary login form. Authentication, password checks, CSRF validation and login rate limits remain enabled. The refresh endpoint is rate-limited and responses are not cacheable. Refreshing a token does not authenticate the user.

Expiry messages are visible on the login page. If session refresh fails or times out, the form shows a connection error, re-enables its button, and leaves entered credentials in the current form for retry. The password is not persisted in local storage, session storage or a URL. Duplicate submit attempts are ignored while a login is pending. A user already authenticated in another tab is directed to the dashboard.

After pulling, run `npm run build` and `php artisan optimize:clear` so the new login entry and route are active.

Authentication feature tests cover token continuity, non-cacheable responses, visible expiry messages and invalid-password rejection. Browser QA reproduces the stale-form case by removing its session cookies before one submission, checks duplicate submissions, wrong passwords, refresh failure/retry, and visible expiry errors with JavaScript disabled:

```sh
POS_QA_USERNAME=your-test-user POS_QA_PASSWORD=your-test-password python tests/browser/login-refresh.py
```

Use a dedicated QA account. Optional variables: `POS_QA_URL`, `CHROMIUM_BIN`. This check performs authentication attempts, including one intentionally incorrect password; it does not change inventory.
