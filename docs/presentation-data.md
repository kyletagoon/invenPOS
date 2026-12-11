# Boutique presentation data

`presentation:prepare` replaces the application's business records with **fictional presentation data**, while retaining every administrator/staff account, password hash, role assignment, profile and uploaded file. It does not run `migrate:fresh`, drop the live schema, create default logins or reset passwords.

## Dataset

- 36 named boutique products in Tops, Dresses, Bottoms, Outerwear, Bags & Accessories, and Footwear; descriptive SKUs/barcodes and size/colour variants.
- Final inventory: 531 units. Four products meet the low-stock threshold of five, including one sold-out product.
- 28 fictional completed cash sales across the last 14 calendar days, with two dated today before the preparation time. Existing active staff/admin accounts are used as the sample cashiers.
- Starting stock includes the units sold historically; stock movements reconcile with the final catalogue quantities.
- Fictional cash float of ₱1,000 per day, three ₱120 packaging expenses, and historical end-of-day remittances leaving that float for the following day. Today's sample cash is left available for a live demonstration.
- Four pending restock requests and, when an active employee exists, one pending ₱180 packaging expense request.
- Cash, GCash and Maya payment options, with three standard discount presets. Historical sales use cash; no invented wallet reference or real transfer is required.

All sample sales, cash, expenses and quantities are fictional. Keep this database for presentation use. This command does not change your store branding, receipt configuration or printer settings. Old image/evidence files are retained for backup recovery, but deleted records no longer expose them through the application.

## Run on the presentation laptop

Start MySQL in XAMPP. Close other active POS sessions and stop queue workers/scheduled jobs while preparing data. Check that `.env` connects to the intended **invenpos_local** database. Run from the project folder:

```powershell
php artisan optimize:clear
php artisan presentation:prepare --database-name=invenpos_local
```

This first command invocation only previews the tables/record counts. To apply the already-requested replacement:

```powershell
php artisan presentation:prepare --database-name=invenpos_local --apply
```

The command temporarily enters maintenance mode, writes a full SQL backup under `storage/app/private/presentation-backups`, then replaces business records inside a transaction with foreign keys enabled. It prints the backup filename and checksum. A failed backup prevents deletion. A failed data installation rolls back its database changes. Maintenance mode is restored to its prior state. Refresh the browser after success. For a fictional presentation database, leave scheduled email jobs stopped unless you intentionally want sample-data notifications sent.

No new migration is needed for this feature. If the command reports a missing table/column, bring the existing application migrations up to date; never use `migrate:fresh` because it would delete the accounts being retained.

Repeated application replaces the previous fictional dataset; it does not append duplicate stock or sales. Each application writes another backup first. Auto-increment IDs are intentionally not reset.

## Backup recovery

Keep the generated SQL file private: it contains the entire pre-reset database, including account password hashes and session data. Do not put it in `public`, upload it to GitHub or share it with your presentation materials.

To inspect/recover, create a separate empty database with the **same database engine** and import the SQL backup through phpMyAdmin's Import page. The file recreates the saved schema and records. Verify the recovered data before pointing the app at that database. Importing the dump over an existing database replaces its tables, so use the separate recovery database first.
