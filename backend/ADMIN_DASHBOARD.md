# Fiesta Admin Dashboard

Admin dashboard for the Fiesta multi-vendor event-services marketplace.

- **Backend:** Laravel 12 REST API in `routes/api.php`, using Eloquent models and relationships.
- **Frontend:** plain HTML, CSS and vanilla JavaScript that call the API with `fetch()`.
- **Authentication:** Laravel Sanctum with session cookies and CSRF protection.
- **Database:** MySQL/MariaDB.

## Setup

```bash
composer install
cp .env.example .env          # set DB_DATABASE=fiesta and your DB credentials
php artisan key:generate
php artisan migrate
php artisan fiesta:create-admin   # prompts for name, email and a password (never hard-coded)
php artisan serve                 # http://127.0.0.1:8000/admin
```

Start MySQL first, for example from the XAMPP control panel.

**Local sample data (development only).** This creates fictional customers, vendors, orders, transactions and reviews:

```bash
php artisan migrate:fresh
php artisan db:seed --class=DevelopmentSeeder
```

The seeder refuses to run when `APP_ENV=production`. It creates the admin `admin@fiesta.test`; the password is in `database/seeders/DevelopmentSeeder.php`.

**Tests.** The tests use a separate `fiesta_testing` database, configured in `phpunit.xml`:

```bash
php artisan test
```

## How authentication works (Sanctum, same origin)

1. The login page calls `GET /sanctum/csrf-cookie`.
2. It then sends `POST /api/admin/login`. Laravel starts an HttpOnly session cookie.
3. JavaScript sends `X-XSRF-TOKEN` on every write. No token or secret is stored in `localStorage`.
4. Every `/api/admin/*` route except login requires `auth:sanctum` and the `admin` middleware. The middleware checks for an active account with `role = admin`.
5. The HTML pages are served by routes in `routes/web.php` behind `auth` + `admin`. A guest or non-admin cannot even load a page shell.
6. Login is rate-limited to 5 attempts per minute per email and IP.

## Pages

| Page | URL |
|---|---|
| Dashboard | `/admin/dashboard` |
| Customer accounts | `/admin/customers` |
| Vendor management | `/admin/vendors` |
| Categories & event types | `/admin/catalog` |
| Orders (read-only) | `/admin/orders` |
| Finance | `/admin/finance` |
| Reviews | `/admin/reviews` |
| Profile | `/admin/settings` |

## API endpoints (`/api/admin`)

| Method | Endpoint | Purpose |
|---|---|---|
| POST | `/login`, `/logout` | Session sign-in and sign-out |
| GET | `/me` | Signed-in admin and navigation counts |
| GET | `/dashboard?range=today\|7d\|30d\|90d\|custom&date_from&date_to` | Cards, charts and recent orders |
| GET | `/customers`, `/customers/{id}` | List (search, status, dates) and detail with order summary |
| PATCH | `/customers/{id}/status` | Activate or disable |
| GET | `/vendors?approval=pending\|approved\|rejected&status&search`, `/vendors/{id}`, `/vendors/options` | Vendor lists and detail |
| PATCH | `/vendors/{id}/approval` | Approve or reject (vendor role only) |
| PATCH | `/vendors/{id}/status` | Disable or reactivate an approved vendor |
| GET / POST / PUT / PATCH | `/categories`, `/categories/{id}`, `/categories/{id}/status` | List, create, edit, activate or deactivate (no delete) |
| GET / POST / PUT / PATCH | `/event-types`, `/event-types/{id}`, `/event-types/{id}/status` | Same, for event types |
| GET | `/orders`, `/orders/{id}` | Checkouts, and checkout detail with vendor suborders |
| GET | `/transactions` | Filters: type, status, vendor, dates, search. Includes totals per type |
| PATCH | `/transactions/{id}/payout` | Record a completed or failed vendor payout (reference required) |
| GET | `/reviews?visibility=visible\|hidden\|all` | Filters: rating, dates, search |
| DELETE | `/reviews/{id}` | Hide a review (soft delete) |
| PATCH | `/reviews/{id}/restore` | Restore a hidden review |
| PUT | `/profile`, `/profile/password` | The admin's own name, email, phone and password |

All list endpoints are paginated (`page`, `per_page`), and filtering happens on the server.

## Metric definitions

- **Paid sales:** the sum of **checkout** order totals with `payment_status = paid`, grouped by `paid_at`. Vendor suborders are never added, so each payment is counted once.
- **Orders needing follow-up:** paid **vendor suborders** that are not yet completed (not started, preparing, ready or delivered).
- **Fulfillment chart:** **vendor suborders**, not service lines, from checkouts paid in the selected period.
- **Checkout fulfillment status in lists:** the *least advanced* of the checkout's vendor suborders. A checkout is "Completed" only when every vendor has finished.

## Business rules enforced on the server

- Paid orders cannot be cancelled or edited. The admin API has no such endpoints.
- A review is accepted only from the customer who bought the item, only for that service, and only after the order line is `completed`. This is enforced in `App\Models\Review::booted()`.
- `role`, `is_active` and `vendor_approval_status` cannot be mass-assigned. Profile and customer endpoints ignore any `role` the browser sends.
- Categories and event types are deactivated, never deleted. Reviews are hidden with soft deletes.
- Recording a payout runs inside a database transaction with a row lock. It requires a transfer reference, a completion date that is not in the future, and an explicit confirmation.

## Commission

The fixed commission lives in **`config/fiesta.php`** (`FIESTA_COMMISSION_AMOUNT` in `.env`). No amount has been agreed yet, so it It is not shown or editable in the dashboard and is not stored in the database.

## Design notes

- **Palette:**
  - Warm paper canvas `#F6F3EE`.
  - Plum-ink navigation `#1A1620`.
  - One vermilion accent `#C8402A`, used only for primary actions, the active nav item and key data.
  - Status colours are muted tints: green for paid or active, amber for pending, red for failed or rejected.
  - Fulfillment stages use one five-step sequential scale, from light coral to deep brown.
- **Type:** *Bricolage Grotesque* for headings and figures, *Instrument Sans* for the interface, and tabular numerals for money.
- **Signature details:**
  - The KPI row is a single divided band rather than four floating cards.
  - Fulfillment status is shown as a five-step pipeline meter.
  - Finance totals double as type filters.
- **Accessibility:**
  - Skip link, labelled controls and visible focus rings.
  - Focus is trapped in dialogs and drawers, and Escape closes them.
  - Tabs can be used with the arrow keys.
  - Reduced-motion preferences are respected.
