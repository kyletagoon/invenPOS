# Camera QR scanning

The shared scanner applies to POS, the dashboard, receipts, exchanges and other pages using `InvenScan`.

- Uses the browser's native QR detector when available, with periodic alternate decoding when it returns no hits.
- Falls back to bundled jsQR 1.4.0 (Apache-2.0, license in `public/vendor/jsqr/LICENSE`). Live decoding runs in a Web Worker when supported, keeping the page responsive. Browsers without workers decode on the page.
- Alternates fast scans with a detailed center crop, full-resolution passes (up to a 2560-pixel long edge), and overlapping native-resolution tiles. Detailed passes preserve tiny QR squares that downscaling can lose. Occasionally tries inverted codes. Full-frame and tile passes cover codes near the edge.
- Requests the rear camera at 1080p and uses continuous autofocus when exposed by the browser. It does not force a fixed focus distance.
- Shows a green outline on successful detection. Camera zoom controls appear only when the camera exposes zoom. Auto zoom gently cycles from the starting zoom to at most twice that setting, returning to the wide view periodically. Moving the slider switches to manual zoom.
- Stops the camera and worker on close. A canceled camera request cannot publish a late scan result. Take Photo remains available when live camera access fails.

Real camera access requires HTTPS or localhost. Availability of autofocus, torch, native QR detection and zoom depends on the browser and device. This cannot guarantee Samsung Camera's processing or optical capabilities. Test a printed small QR with the actual PC webcam, in store lighting; moving closer and holding steady may still be necessary. The optional last-resort photo reader still loads html5-qrcode from its existing CDN if native detection and bundled jsQR cannot decode a photo.

## Browser regression check

With an existing QA account, a running app and Playwright/Chromium installed:

```sh
POS_QA_USERNAME=your-test-user POS_QA_PASSWORD=your-test-password python tests/browser/qr-scanner.py
```

Optional variables: `POS_QA_URL`, `PHP_BIN`, `CHROMIUM_BIN`. This logs in to the app and supplies synthetic camera frames; it does not create sales or change inventory. It checks actual worker decoding of tiny centered and off-center QR codes, inverted codes, fallback after native detector misses, the highlight, zoom requests, camera cleanup and photo fallback. The Camera selector has been removed; the browser chooses the default camera. It does not measure physical camera focus or compare against a Samsung camera.
