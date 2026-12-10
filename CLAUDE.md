# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## Project

Gundam Store HUMG: a Vietnamese e-commerce site for Gunpla models, written in plain procedural PHP (no framework, no Composer, no npm, no build step) with MySQL through `mysqli`. It runs under XAMPP at `http://localhost/gundam/`. UI strings, comments and DB error messages are mostly in Vietnamese.

## Commands

There is no unit test suite or build step. The only automated test is a curl-based smoke test. Useful commands (Git Bash paths):

```bash
# Syntax-check one file / all PHP files
/c/xampp/php/php.exe -l public/checkout.php
find . -name '*.php' -exec /c/xampp/php/php.exe -l {} \; | grep -v '^No syntax errors'

# Smoke test (same as CI): start the built-in server, then hit the main pages/APIs
/c/xampp/php/php.exe -d display_errors=1 -d error_reporting=E_ALL -S 127.0.0.1:8765 -t . &
bash .github/scripts/smoke.sh http://127.0.0.1:8765

# Import the schema + data dump (database: gundam_store)
/c/xampp/mysql/bin/mysql.exe -u root gundam_store < a.sql

# Upsert seed categories/products (hard-coded root@localhost, no password)
/c/xampp/php/php.exe seed_more_data.php

# Print the live column layout of the main tables
/c/xampp/php/php.exe tmp_schema_check.php
```

`diagram.txt` is a DBML description of the schema. `a.sql` (MySQL 8 dump) is the authoritative one.

## CI/CD

`.github/workflows/ci-cd.yml` runs three jobs on every push or PR to `main`:

1. **lint:** `php -l` on every file, on PHP 8.1, 8.2 and 8.3.
2. **smoke:** MySQL 8 service plus an `a.sql` import, then `php -S` with `display_errors=1`, then `.github/scripts/smoke.sh`.
   - The smoke test fails on a wrong HTTP code or on any PHP `Warning`/`Notice`/`Deprecated`/`Fatal` printed into the HTML.
   - When you add a page, add a `check` line to `smoke.sh`.
   - The built-in server ignores `.htaccess`, so `smoke.sh` uses real file paths such as `public/product/list.php`, not the clean URLs.
3. **deploy:** FTP upload with `SamKirkland/FTP-Deploy-Action`. It runs only on pushes to `main`, after lint and smoke pass.
   - Secrets: `FTP_SERVER`, `FTP_USERNAME`, `FTP_PASSWORD`. Optional variables: `FTP_PROTOCOL` (default `ftps`), `FTP_PORT`, `FTP_SERVER_DIR` (default `./public_html/`). Without the secrets the job is skipped with a warning.
   - `a.sql`, the seed scripts, docs and `.github/` are excluded from the upload. Keep it that way: a SQL dump inside the web root can be downloaded by anyone.
   - `.env` is never deployed. It must be created by hand on the host.

## Configuration

- `config/db.php` builds the global `$conn` (mysqli, utf8mb4) from `getenv('DB_*')`, falling back to `localhost` / `root` / no password / `gundam_store` / port 3306.
- `config/gemini.php` returns an array with the API key, model (default `gemini-3.5-flash-lite`; `gemini-2.5-flash` returns 404 for new accounts) and the Vietnamese system prompt for the chatbot.
- `config/env.php` (required by both config files) loads the root `.env` into `getenv()`. It does not override variables already set in Apache/OS. `.env` holds the `DB_*` and `GEMINI_*` values and is git-ignored.

## Architecture

### Bootstrap

Almost every page starts with `require_once .../includes/auth.php`. That one include:
1. starts the session,
2. loads `config/db.php` (the global `$conn`), `includes/lang.php` and `includes/functions.php`,
3. runs `tryRememberLogin($conn)` (the `gs_remember` cookie holds a token whose SHA-256 hash is stored in `users.remember_token`).

Some `api/` endpoints skip `auth.php` and call `session_start()` plus `db.php` and `functions.php` directly.

### Directory roles

- `public/`: storefront pages. Newer pages are in subfolders (`public/product/list.php`, `public/product/detail.php`, `public/order/{history,detail,return,success}.php`). The flat files (`public/products.php`, `public/orders.php`, `public/order_detail.php`, etc.) and `orders/index.php` are legacy shims that include or redirect to the subfolder version. Edit the subfolder versions.
- `admin/`: back office. Each page sets `$basePath = '../'` and uses `includes/admin_nav.php`.
- `api/`: JSON endpoints called with AJAX from `assets/app.js` and `assets/script.js`. They respond through `jsonResponse($data, $code)`, which exits.
- `includes/`: `header.php` and `footer.php` (the header shows the admin nav instead of the store nav when the user is admin or employee), `chatbot.php` (chat widget), and the i18n files.

### Routing and URLs

- The root `.htaccess` maps clean URLs to `public/` files, e.g. `/cart` → `public/cart.php`, `/product/{id}` → `public/product/detail.php?id=`, `/orders` → `public/order/history.php`. Real directories (`public/`, `admin/`, `api/`, …) are passed through unchanged.
- Because the app can be served from any subfolder, links are built from `getAppBasePath()` / `getAppBaseUrl()`. These take the part of `SCRIPT_NAME` before the first `public|admin|api|config|includes|assets` segment. The header exposes this as `$basePath` and as `<body data-base-path>` for JavaScript.
- `redirect($url)` in `includes/functions.php` normalizes relative paths. A URL that starts with `admin/`, `api/`, etc. is resolved from the app root even when the caller is inside `public/`. It calls `exit()`.

### Roles and permissions

- `users.role` is `user`, `employee` or `admin`. `users.position` (for employees) is `order_manager`, `product_manager`, `staff` or `admin`.
- Page guards in `includes/auth.php`:
  - `requireLogin()`
  - `requireEmployee()`: role is admin or employee
  - `requireAdmin()`
  - `requirePermission($action)`: checks the position→actions map in `hasPermission()`. Admin passes every check.
- When adding an admin page, pick the guard that matches its feature area, or extend the `hasPermission()` map.

### i18n

`includes/lang.php` contains one large `$GLOBALS['_translations']` array with `vi` and `en` keys. The language comes from the `gs_lang` cookie (default `vi`). Use `__('key', ...$sprintfArgs)`, which falls back to the `vi` string and then to the key itself. Add every new UI string to both languages.

### Business rules (in `includes/functions.php`)

- Shipping: `calculateShippingFee()` is free from 2,000,000đ, otherwise 30,000đ. The same rule is written into the Gemini system prompt; keep the two in sync.
- Coupons: `validateCoupon()` / `incrementCouponUsage()` handle percent or fixed discounts, a minimum order, `max_uses` and a date window.
- Checkout (`public/checkout.php`) runs in one transaction. It only uses cart rows with `cart.selected = 1`, decrements stock with a conditional `UPDATE ... WHERE stock >= ?`, increments coupon usage, and deletes the purchased cart rows.
- Order statuses: `pending → processing → shipped → completed`, or `cancelled`. Cancelling an order calls `restockOrderItems()`, whether the customer cancels (`api/cancel_order.php`) or an admin does (`admin/order_detail.php`). `admin/returns.php` does not restock. Status changes notify the customer with `notifyOrderStatusChange()` / `sendUserNotification()`, which write to the `notifications` and `notification_users` tables.
- Order codes come from `generateOrderCode()`. Prices are formatted with `formatPrice()`.

### Runtime schema patches

Some code changes the schema when it runs: `ensureRememberColumns()` (`users.remember_*`), `ensureCartSelectedColumn()` (`cart.selected`), and `api/chat.php` (`CREATE TABLE IF NOT EXISTS chat_sessions/chat_messages`). `ensureCouponsTable()` is a no-op kept so older callers don't break. If you change one of these tables, also update `a.sql`.

### AI features

- `api/chat.php` is the customer chatbot. It stores history per user in `chat_sessions` / `chat_messages` and calls the Gemini REST API with cURL.
- `api/admin_ai_chat.php` (admin only) backs `admin/ai_strategy.php`.
- Both read `config/gemini.php`.

### Conventions

- New queries use prepared statements (`$conn->prepare` + `bind_param`). Dynamic filters are built as `$where[]` / `$params[]` / `$types` arrays, as in `public/product/list.php`.
- Flash messages: `setFlash($key, $msg, $type)` and `getFlash($key)`.
- Excel export (`admin/export_excel.php`) writes an HTML table served as `.xls`; it uses no library.
- The theme (dark by default, light optional) is stored in `localStorage['theme']` and applied in `header.php` before CSS loads.
