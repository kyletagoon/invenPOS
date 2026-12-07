# Style Scout frontend

This branch applies the Style Scout Figma visual direction to the existing Laravel web application. It uses Blade, CSS, and plain JavaScript with the existing Bootstrap and Vite setup. No backend files, routes, dependencies, migrations, or permission rules are changed.

## File responsibilities

- `resources/views/`: HTML and Blade for pages, forms, existing role checks, and server-provided data.
- `resources/views/components/frontend/`: reusable brand and navigation components.
- `resources/views/partials/frontend/sidebar.blade.php`: role-aware application navigation.
- `public/css/frontend/theme.css`: design tokens, shared controls, application shell, responsive navigation, and print exclusions.
- `public/css/frontend/login.css`: guest/login layout.
- `public/css/frontend/*-index.css`, `dashboard.css`: page-specific presentation extracted from the old templates.
- `public/css/frontend/view-utilities.css`: static presentation utilities extracted from existing view attributes.
- `public/js/frontend/`: separate page scripts and shared session, theme, notification, confirmation, cash drawer, and idle handling.
- `public/js/frontend/ui-actions.js`: delegated handlers for declarative `data-action` and `data-change` attributes.
- `resources/js/`: existing Vite modules remain in place, including login session refresh, payment verification, exchange grid, and unsaved-change protection.
- `public/fonts/`: self-hosted Inter and DM Serif Display fonts with their licenses.
- `public/images/ui/`: original sidebar/header icons exported from Figma. Do not stretch their natural SVG dimensions.

Executable scripts and stylesheet blocks have been removed from application Blade pages. Small `application/json` blocks carry routes, CSRF tokens, and page data to external scripts; these are data, not executable JavaScript. Keep those blocks adjacent to their consuming script, which reads `document.currentScript.previousElementSibling`. Keep CSS custom properties for dynamic avatar colors/sizes and configured receipt width. Email templates retain their existing inline styles for mail-client compatibility.

Classic page scripts intentionally keep the original loading order and global callbacks. Existing Vite modules still run as modules. Do not change external scripts to async without reviewing these dependencies.

## Seven design principles

| Principle | Application |
| --- | --- |
| Hierarchy | Serif page headings, clear section labels, prominent sale totals and primary actions. |
| Contrast | Dark navigation against warm paper, readable text, distinct primary buttons, text labels alongside status colors. |
| Alignment | Shared sidebar/header geometry, consistent page gutters and aligned form/table controls. |
| Proximity | Related inventory filters, cart totals, payment controls, and navigation tools stay together. |
| Repetition | Reusable navigation components, consistent cards, radii, fonts, buttons, and spacing tokens. |
| Balance | Featured admin sales card with supporting metrics, evenly distributed staff cards, and two-column POS. |
| Whitespace | Comfortable page gutters, card padding, form spacing, and clear separation between tasks. |

Navigation collapses below 992px. Tables retain their own horizontal scroll area on small screens. Login collapses below 768px. Keyboard users have a skip link, visible focus, native product buttons, dialog close labels, and live cart/error feedback. Respect reduced-motion preferences.

## Design adaptations that preserve the backend

- Keep username plus PIN/password authentication and the required first-login password change.
- Accounts are created by an admin; no public registration or prototype role switch is introduced.
- Display the existing `employee` role as Staff. Do not invent a separate Cashier permission role.
- Keep all existing features reachable, including exchanges, approvals, remittance, discounts, and events.
- Dashboard damage access is a Review shortcut: the controller does not supply a damage count.
- Inventory summary counts for stock, low stock, and out of stock are explicitly limited to the current page. Matching product count comes from existing pagination.
- Product imagery remains dynamic from the backend; Figma sample clothing images are not substituted for real products.
- Keep the existing payment dialog and verification flow rather than introducing unsupported checkout fields from the prototype.

## Review and validation

Run the existing setup instructions for your local Laravel environment, then `npm ci` and `npm run build`. Public frontend CSS/JS is served directly, while existing Vite modules require that build (or `npm run dev`). The PHP spreadsheet dependency requires GD and ZIP extensions.

Relevant existing tests:

```sh
php artisan view:cache
php artisan test --filter='BaselineReadPagesTest|AuthenticationTest|CheckoutStockSafetyTest|SessionExpiryTest|ExchangeTest|PaymentReceiptCaptureTest'
```

Review admin and staff layouts at desktop, tablet, and phone widths. Check product search, category dialogs, restock, list/grid switching, cart quantity/discounts, cash/split payments, receipt reprint/labels, unsaved changes, theme persistence, and mobile navigation. Test fixtures must use an isolated local database.

Check the change boundary before merging:

```sh
git diff --name-only origin/main...HEAD -- app routes database config bootstrap composer.json composer.lock package.json package-lock.json vite.config.js
```

The output must be empty. Main remains unchanged until the team reviews and merges this branch.
