<div align="center">

# 🧾 Invoice & GST Billing

### GST invoices with the tax split done right.

**Invoice and GST billing software for Indian businesses and freelancers** — estimates
that convert to invoices, CGST + SGST vs. IGST decided by place of supply,
part-payments, credit notes, and period tax exports for your CA, calculated in integer
paise, never floating-point guesswork.

[![PHP 8.1+](https://img.shields.io/badge/PHP-8.1%2B%20(8.3%20recommended)-777BB4?logo=php&logoColor=white)](#-installation)
[![MySQL 8](https://img.shields.io/badge/MySQL-8-4479A1?logo=mysql&logoColor=white)](#-installation)
[![Live Demo](https://img.shields.io/badge/Live%20Demo-Try%20it%20now-2ea44f)](https://shubhamgautambagde.github.io/invoice-and-gst-billing-software/demo/)
[![Self-hosted](https://img.shields.io/badge/Self--hosted-Your%20server%2C%20your%20data-1f6feb)](#-installation)

</div>

---

## 🚀 Live Demo

### 👉 [**Try the Invoice & GST Billing interactive demo**](https://shubhamgautambagde.github.io/invoice-and-gst-billing-software/demo/)

This is a **working interactive demo — try the tools in your browser**. Build a GST
invoice or estimate, change the place of supply and watch CGST + SGST switch to IGST,
record part-payments, create credit notes, save documents, and pull a period tax
summary with CSV exports. It is a real client-side demo (pure JavaScript, sample data,
saved only in your browser via localStorage); the full app does the same math
server-side in PHP and stores everything in MySQL.

> The demo is a static browser page. The full PHP/MySQL app needs your own hosting — it
> does not run on GitHub Pages, and the demo alone cannot store real invoices. Source:
> [github.com/shubhamgautambagde/invoice-and-gst-billing-software](https://github.com/shubhamgautambagde/invoice-and-gst-billing-software)

---

## ✨ Features

Everything below is implemented and tested in the code in this repository.

### 🧮 Correct GST math
- **Integer-paise engine** (`app/Gst.php`): same state as the seller → CGST + SGST
  (half each, always summing to the line tax); different place of supply → IGST
- Tax-inclusive **or** exclusive pricing, line discounts, taxable value, HSN/SAC, and
  round-off to the nearest rupee
- Rates in basis points, quantities in milli-units (3dp), half-up rounding at
  documented steps — no floats stored

### 📄 Estimates → invoices
- Create an estimate, then convert it to an invoice in one click (the original is
  preserved and marked converted)
- Auto numbering like `PREFIX-YYYY-0001` per user and year (sequence table + unique
  constraint), with draft / issue / cancel states
- Printable tax invoice (browser Print → Save PDF)

### 👥 Customers & products
- Business settings: name, GSTIN (**format check only**, including state-code match —
  not portal verification), seller state, address, document prefixes, terms, and a
  configurable tax-rate list
- Customer and product catalogs with HSN/SAC, unit, price, GST %, and a
  price-includes-tax flag; search and pagination

### 💳 Payments & credit notes
- Record payments manually (bank / UPI / cash / cheque / card-recorded) with
  part-payments; overpayment is rejected; status is derived
  (issued / partially_paid / paid / overdue)
- Issued invoices are immutable — correct them with credit notes whose
  CGST/SGST/IGST split matches the invoice

### 📊 Reports & exports
- Dashboard: month sales, GST collected, outstanding balance, counts
- Tax summary report by rate for a period (credit notes and collections shown)
- Invoice CSV and tax-summary CSV exports, ready for CA review
- Audit log of key actions

---

## 🛠 Tech Stack

| Layer | Technology |
|---|---|
| Backend | Core PHP 8.1+ (8.3 recommended) — no framework, no Composer |
| Database | MySQL 8 (InnoDB, utf8mb4, money as BIGINT paise) via PDO prepared statements |
| Demo mode | Labeled SQLite fallback (`storage/demo.sqlite`) with fictional sample data |
| Frontend | Vanilla CSS + JavaScript (live preview; the server recalculates) |
| Currency | INR |
| Hosting | Ordinary cPanel / shared hosting; document root points at `public/` |

---

## 💰 Pricing

Sample/illustrative monthly pricing in rupees:

| Plan | Price | Includes |
|---|---|---|
| **Free** | **₹0/month** | Self-host the full source, GST invoice builder, estimates & credit notes, CSV tax exports |
| **Starter** ⭐ | **₹999/month** | Everything in Free, plus customer & product catalog, part-payment tracking, printable tax invoices |
| **Business** | **₹2,499/month** | Everything in Starter, plus dashboard & outstanding tracking, admin account management, audit log |

**No payment gateway is connected and no plan limits are enforced in this codebase.**
The owner sets real plans before charging anyone.

---

## 📦 Installation

### Quick local demo (SQLite, fictional data)

```bash
php -S localhost:8080 -t public
# Open http://localhost:8080  → demo@demo.local / Demo@12345
# Admin: admin@demo.local / Demo@12345   (sample accounts, demo DB only)
```

Without `config.php`, the app auto-creates a labeled **SQLite demo** DB in
`storage/demo.sqlite` with fictional sample customers/products/invoice. Delete that
file to reset the demo. Demo GSTINs are format-valid samples, not real businesses.

### Production install (cPanel / shared hosting)

1. Use **PHP 8.3 (8.1+ works)** with extensions `pdo_mysql`, `mbstring`, `json`.
   Create a MySQL 8 database and least-privilege user in cPanel.
2. Upload the project and set the domain/subdomain **document root to `public/`**
   (preferred). If you cannot, the root `.htaccess` routes to `public/` and blocks
   `app/`, `config.php`, `database/`, `storage/`, `tests/`, and `install/`.
3. Visit `/install/` once (or `install/index.php`): enter the DB credentials and the
   first admin (your chosen strong password). It imports `database/schema.sql`, writes
   `config.php` (outside `public/`), and locks itself once `config.php` exists.
   **Delete the `install/` folder afterwards.**
   - Manual alternative: import `database/schema.sql` in phpMyAdmin, copy
     `config.example.php` → `config.php` with real values, register, then set your
     user's `role='admin'` in the DB.
4. Enable HTTPS (the session cookie becomes Secure automatically). Keep `config.php`
   and `storage/` non-web-accessible.
5. Backups: schedule MySQL dumps (cPanel Backup / `mysqldump`) and keep a `config.php`
   copy offline. Restore = import the dump + restore the config.

### Tests

```bash
php tests/run.php   # 42 assertions: intra/inter-state, inclusive/exclusive,
                    # discounts, odd-paise CGST/SGST split, round-off, GSTIN
                    # format, money parsing, ownership, number uniqueness, balance
find . -name '*.php' -exec php -l {} \;
```

---

## 🧪 Demo vs. Full App — Honest Limits

- **GST portal / GSTR filing is not connected.** Reports and CSV exports are for CA
  review, not filing.
- **E-invoicing IRN / e-way bill is not connected.** No IRN is generated or faked;
  printed invoices state this.
- **No payment gateway is connected.** Payments are recorded manually; nothing is
  charged and no money moves.
- **Email/SMS is not connected.** There is no invoice sending or password-reset mail
  (reset needs an owner mail setup).
- Pricing on the landing page and in the demo is **sample/illustrative only**; no plan
  limits are enforced.
- Single business per user account (no multi-branch/team roles yet); INR only.
  Credit notes take a taxable amount + rate (not line-level returns). There are no
  recurring invoices, inventory, or purchase/GST-input tracking yet, and reverse charge
  and the composition scheme are not modeled — have a CA review tax treatment (rates,
  place of supply, etc.) before real use.

---

## 📁 Project Structure

```text
public/index.php        Front controller + all pages (routes: ?r=...)
public/assets/          style.css, app.js (live preview; server recalculates)
app/Gst.php             GST/money engine (pure, unit-tested)
app/bootstrap.php       Config, PDO (MySQL prod / SQLite demo), session, helpers, demo seed
database/schema.sql     MySQL schema (InnoDB, utf8mb4, paise BIGINTs)
install/index.php       One-time installer (delete after use)
config.example.php      Copy to config.php for production (never commit the live file)
demo/index.html         Interactive browser demo (static, sample data)
storage/                Demo SQLite (demo mode only)
tests/run.php           CLI test suite
```

---

## 🔐 Security Notes

- `password_hash`, session regeneration, HttpOnly/SameSite cookies, CSRF protection on
  every POST, login attempt cap, security headers
- Per-user data isolation with ownership checked on every record; PDO prepared
  statements everywhere; output escaping
- The admin role manages accounts and views the audit log — admins do **not** see other
  users' invoices
- Keep `config.php` and `storage/` non-web-accessible, serve over HTTPS, and back up
  the database and config together

---

## 🗺 Owner Setup Checklist / Roadmap

- [ ] Install on PHP/MySQL hosting with `public/` as document root, delete `install/`,
      and enable HTTPS
- [ ] Enter your real business details and GSTIN, and have a CA review tax treatment
      before issuing real invoices
- [ ] Connect GSTR filing, e-invoice IRN / e-way bill, a payment gateway, or email/SMS
      only via official authorized APIs — never fake an IRN or a payment
- [ ] Set real plan pricing and enforce plan limits before charging anyone
- [ ] Future work: recurring invoices, inventory, purchase/GST-input tracking,
      multi-branch/team roles, line-level credit-note returns

---

<div align="center">

Built by **Shubham Bagde** · Invoice & GST Billing Software

[🚀 Live Demo](https://shubhamgautambagde.github.io/invoice-and-gst-billing-software/demo/) ·
[💻 Source Code](https://github.com/shubhamgautambagde/invoice-and-gst-billing-software)

</div>
