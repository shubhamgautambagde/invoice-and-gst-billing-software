# Invoice & GST Billing Software (017)

Original Core PHP 8.3 + MySQL 8 app (no framework, no Composer, vanilla CSS/JS)
for Indian businesses/freelancers: estimates → GST invoices → payments →
credit notes → period tax exports.

## Features (implemented & tested)
- Auth (register/login/logout, `password_hash`, session regeneration, HttpOnly/SameSite cookies, CSRF on every POST, login attempt cap), per-user data isolation (ownership checked on every record), admin role (account management + audit log; admins do **not** see other users' invoices).
- Business settings: name, GSTIN (**format check only**, incl. state-code match — not portal verification), seller state, address, document prefixes, terms; configurable tax-rate list.
- Customers & products catalog (HSN/SAC, unit, price, GST %, price-includes-tax flag), search + pagination.
- Estimates: create, view, one-click convert to invoice (original preserved, marked converted).
- Invoices: auto numbering `PREFIX-YYYY-0001` per user/year (sequence table + unique constraint), draft/issue/cancel, line items with qty (3dp), discount %, GST %, tax-inclusive **or** exclusive pricing.
- **GST math in integer paise** (`app/Gst.php`): same state as seller → CGST+SGST (half each, always summing to line tax); different place of supply → IGST. Taxable value, HSN, round-off to nearest rupee. Rates in basis points, qty in milli-units, half-up rounding at documented steps. No floats stored.
- Payments: manual recording (bank/UPI/cash/cheque/card-recorded), part-payments, overpayment rejected, derived status issued/partially_paid/paid/overdue.
- Credit notes against issued invoices (issued invoices are immutable — no edit path), with CGST/SGST/IGST split matching the invoice.
- Dashboard (month sales, GST collected, outstanding, counts), tax summary report by rate for a period (credit notes & collections shown), invoice CSV + tax-summary CSV export, printable tax invoice (browser Print → Save PDF).
- Audit log of key actions. PDO prepared statements everywhere, output escaping, security headers.

## NOT connected (honestly labeled in UI)
- **GST portal / GSTR filing — not connected.** Reports/CSV are for CA review, not filing.
- **E-invoicing IRN / e-way bill — not connected.** No IRN is generated or faked; printed invoices state this.
- **Payment gateway — not connected.** Payments are recorded manually; nothing is charged.
- **Email/SMS — not connected.** No invoice sending or password-reset mail (reset needs an owner mail setup).
- Pricing on the landing page is **sample/illustrative only**; no plan limits are enforced.

## Quick demo (SQLite, fictional data)
```bash
php -S localhost:8080 -t public
# open http://localhost:8080  → demo@demo.local / Demo@12345
# admin: admin@demo.local / Demo@12345   (sample accounts, demo DB only)
```
Without `config.php` the app auto-creates a labeled **SQLite demo** DB in
`storage/demo.sqlite` with fictional sample customers/products/invoice.
Delete that file to reset the demo. Demo GSTINs are format-valid samples, not real businesses.

## Production install (cPanel / shared hosting)
1. PHP 8.3 (8.1+ works), extensions: `pdo_mysql`, `mbstring`, `json`. Create a MySQL 8 database + least-privilege user in cPanel.
2. Upload the project; set the domain/subdomain **document root to `public/`** (preferred). If you cannot, the root `.htaccess` routes to `public/` and blocks `app/`, `config.php`, `database/`, `storage/`, `tests/`, `install/`.
3. Visit `/install/` once (or `install/index.php`): enter DB credentials + first admin (your chosen strong password). It imports `database/schema.sql`, writes `config.php` (outside `public/`), and locks itself once `config.php` exists. **Delete the `install/` folder afterwards.**
   - Manual alternative: import `database/schema.sql` in phpMyAdmin, copy `config.example.php` → `config.php` with real values, register, then set your user's `role='admin'` in the DB.
4. Enable HTTPS (session cookie becomes Secure automatically). Keep `config.php` and `storage/` non-web-accessible.
5. Backups: schedule MySQL dumps (cPanel Backup / `mysqldump`) + keep `config.php` copy offline. Restore = import dump + restore config.

## Tests
```bash
php tests/run.php   # 42 assertions: intra/inter-state, inclusive/exclusive,
                    # discounts, odd-paise CGST/SGST split, round-off, GSTIN
                    # format, money parsing, ownership, number uniqueness, balance
find . -name '*.php' -exec php -l {} \;
```
Verified additionally by HTTP smoke test (login, inter-state invoice IGST,
part-payment, overpayment rejection, credit note, estimate conversion,
reports/CSV/print, cross-user 404, CSRF 419).

## Structure
```
public/index.php        front controller + all pages (routes: ?r=...)
public/assets/          style.css, app.js (live preview; server recalculates)
app/Gst.php             GST/money engine (pure, unit-tested)
app/bootstrap.php       config, PDO (MySQL prod / SQLite demo), session, helpers, demo seed
database/schema.sql     MySQL schema (InnoDB, utf8mb4, paise BIGINTs)
install/index.php       one-time installer (delete after use)
config.example.php      copy to config.php for production
tests/run.php           CLI test suite
```

## Limitations / roadmap
- Single business per user account (no multi-branch/team roles yet); INR only.
- No e-invoice/e-way/GSTR integration, gateway, or email (see above) — add only via official authorized APIs.
- Credit notes take a taxable amount + rate (not line-level returns); no recurring invoices, inventory, or purchase/GST-input tracking yet.
- Have a CA review tax treatment (rates, place-of-supply, reverse charge, composition scheme not modelled) before real use.

## Sample pricing (INR)
Free ₹0/month · Starter ₹999/month · Business ₹2,499/month.
Sample/illustrative figures only — no payment gateway is connected and no
plan limits are enforced in this codebase. The owner sets real plans before
charging anyone.

## Static demo page
`demo/index.html` is a self-contained static showcase page (no backend).
The full PHP/MySQL app needs its own hosting and does not run on GitHub Pages.
Source: https://github.com/shubhamgautambagde/invoice-and-gst-billing-software
