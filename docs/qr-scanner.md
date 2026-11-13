# Camera QR scanning

The shared scanner applies to POS, the dashboard, receipts, exchanges and other pages using `InvenScan`.

- Uses the browser's native QR detector when available.
- Falls back to bundled jsQR 1.4.0 (Apache-2.0, license in `public/vendor/jsqr/LICENSE`). Live decoding runs in a Web Worker when supported, keeping the page responsive. Browsers without workers decode on the page.
- Alternates a fast center crop, a full-frame pass, and a detailed center crop. Occasionally tries inverted codes. Full-frame passes include codes near the edge of the camera view.
- Requests the rear camera at 1080p and uses continuous autofocus when exposed by the browser. It does not force a fixed focus distance.
- Shows a green outline on successful detection. Camera zoom controls appear only when the camera exposes zoom. Auto zoom gently cycles from the starting zoom to at most twice that setting, returning to the wide view periodically. Moving the slider switches to manual zoom.
- Lists connected cameras in a Camera dropdown after camera permission is granted. Choosing a webcam stops the old stream and requests the selected device. A successful choice is remembered in this browser; Automatic camera clears the preference. A disconnected remembered webcam falls back to the default camera. Device names and autofocus support depend on the webcam and browser.
- Stops the camera and worker on close. A canceled camera request cannot publish a late scan result. Take Photo remains available when live camera access fails.

Real camera access requires HTTPS or localhost. Availability of autofocus, torch, native QR detection and zoom depends on the browser and device. This cannot guarantee Samsung Camera's processing or optical capabilities. Test a printed small QR on the actual phone, in store lighting; moving closer and holding steady may still be necessary. The optional last-resort photo reader still loads html5-qrcode from its existing CDN if native detection and bundled jsQR cannot decode a photo.

## Browser regression check

With an existing QA account, a running app and Playwright/Chromium installed:

```sh
POS_QA_USERNAME=your-test-user POS_QA_PASSWORD=your-test-password python tests/browser/qr-scanner.py
```

Optional variables: `POS_QA_URL`, `PHP_BIN`, `CHROMIUM_BIN`. This logs in to the app and supplies synthetic camera frames; it does not create sales or change inventory. It checks actual worker decoding of a small QR, off-center and inverted codes, the highlight, zoom requests, webcam selection and persistence, unplugged-camera fallback, camera cleanup and photo fallback. It does not measure physical camera focus or compare against a Samsung camera.
