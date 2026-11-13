# Electronic payment records

Cashiers select the payment method, enter the received amount and full reference number, check the incoming payment in the store's own wallet or bank account, and confirm before checkout. Cash payments do not require a reference or this confirmation. Split payments keep a separate reference and confirmation for each electronic payment.

Customers send payment screenshots to the store's Messenger conversation. The POS does not require or upload screenshots and has no OCR dependency. A typed reference or screenshot does not authenticate a payment; verification remains the cashier's responsibility. Duplicate references are rejected within the same payment method/provider, including references from voided sales.

Existing private receipt attachments remain accessible to their uploader and administrators from historical receipts. Their database migration and private storage must be retained. Older clients submitting attachments still receive the existing ownership, method, expiry and duplicate-image checks. Unused legacy attachments can be cleaned by `php artisan payment-evidence:prune`; claimed attachments are retained.

After pulling, run `composer dump-autoload`, `php artisan migrate`, `npm ci`, `npm run build`, and `php artisan optimize:clear`. No payment-provider credentials or OCR assets are required.
