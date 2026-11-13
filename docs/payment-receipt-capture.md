# POS payment-receipt capture

The existing Cash, GCash, Maya, bank transfer, card, and Other payment choices are retained. There is no mock wallet or simulated payment flow.

## Setup

After pulling the safety branch, run:

```text
composer dump-autoload
php artisan migrate
npm ci
npm run build
php artisan optimize:clear
```

`npm run build` and `npm run dev` prepare the OCR worker, WebAssembly runtime, and English language files under `public/ocr`. These generated files are not committed; include them together with `public/build` when deploying compiled assets. No OCR API key or paid service is needed. The OCR runtime and model are self-hosted; receipt images are not sent to an external OCR provider.

The web server needs write access to `storage/app/private/payment-receipts`. This folder must remain private: do not expose it with a public storage link. Schedule Laravel's scheduler as usual so expired unused drafts are pruned daily. You can also run `php artisan payment-evidence:prune` manually.

## Cashier flow

1. Choose the payment method and enter a payment type for Other.
2. Upload one clear JPG, PNG, or WebP receipt image (up to 5 MB), or use Take photo on a supported phone/tablet. On desktop, use Upload receipt.
3. The image is attached privately while OCR runs in the browser. The first scan downloads the reader from your own server and can be slower; subsequent scans reuse it.
4. OCR suggests the full reference and amount when it can identify labelled values. Review and correct them. Skip OCR for manual entry if needed; an attached image is still required.
5. Check the incoming transaction in the store's own wallet/bank/merchant account. Confirm the amount, recipient, and full reference, then tick the cashier-confirmation checkbox.
6. Proceed or add a split payment. Each electronic split entry needs a different receipt image and its own confirmation. Changing the amount, reference, or payment type invalidates the current confirmation.
7. The normal sale, stock deduction, and receipt printing happen only when checkout succeeds. The store's receipt page has an authorized, non-printing link to the attached image.

Cash payments need no image. A receipt image and confirmation are enforced on the server for every non-cash payment, including card. The full reference is retained and printed on the store receipt, with letters and reference separators supported. Do not truncate references to their last six digits.

## Meaning and limits

**OCR is data-entry assistance, not payment authentication.** A picture can be edited or reused, and OCR can misread digits. The system records the cashier's manual confirmation and timestamp; it does not claim that a wallet provider verified the money.

Duplicate full references are normalized for case and separators. Database constraints prevent duplicate newly recorded references and exact receipt-image reuse, including concurrent claims. Existing legacy references containing only six digits cannot reliably be compared to the original full transaction IDs. Previously recorded references, including voided receipts, remain reserved and need administrative review for corrections.

Only the uploader and administrators can view an image. Unused drafts expire after 24 hours and are pruned; images linked to sales are retained. Backups must preserve their access restrictions. A future live merchant integration can replace manual confirmation with verified provider notifications; it is not part of this feature.
