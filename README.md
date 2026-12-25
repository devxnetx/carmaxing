# CARMAXING

Bulgarian car classifieds platform built with Laravel 13. Inspired by mobile.bg search UX, with original design, social-only auth, company API, and BG/EN localization.

## Features

- **Social login only** — Google, Facebook, Apple (Laravel Socialite)
- **Onboarding wizard** — private person vs company/dealer
- **Private sellers** — phone only on listing page (no public profile)
- **Company profiles** — public dealer page with all listings
- **Search** — landing quick filters + extended search (features, series/model hierarchy like mobile.bg BMW 1 Series → 118, 120…)
- **Listing detail** — specs, features, gallery, contact, similar ads
- **Day / night mode** — light default, persisted per user
- **BG / EN** — Bulgarian default, switchable
- **Prepaid balance** — companies and private sellers top up by card or bank transfer and pay for sponsored ads, bumps, renewals and banners (banners are for companies)
- **Invoices and accounting** — invoices, credit notes, pro formas, refunds, VAT switch and a monthly package for the accountant
- **Dealer API** — API keys in settings, CRUD + archive (no hard delete), OpenAPI docs at `/docs/api`

## Requirements

- PHP 8.2+
- Composer
- Node.js 20.19+ (for Vite 8)
- SQLite (default) or MySQL/PostgreSQL

## Setup

```bash
cd autoclasi
composer install
cp .env.example .env   # if needed
php artisan key:generate
php artisan migrate:fresh --seed
npm install --legacy-peer-deps
npm run build
php artisan serve
```

Visit http://localhost:8000

## Background jobs (Mobile.bg import, email alerts)

Imports and other tasks use Laravel's queue. For **local development**, `.env.example` sets `QUEUE_CONNECTION=sync` so imports run immediately when you click the button.

For **production** with `QUEUE_CONNECTION=database`, run a persistent **background process** on Laravel Cloud:

```bash
php artisan queue:work database --sleep=3 --tries=1 --timeout=1800
```

Mobile.bg imports allow up to 30 minutes (`ImportMobileBgListings::$timeout = 1800`).

Enable the Laravel Cloud **Scheduler** separately for cron tasks only (`searches:notify` hourly, `tenders:close-expired` every minute) — not for `queue:work` when a background process is already running.

## Social auth credentials

Add to `.env`:

```
GOOGLE_CLIENT_ID=
GOOGLE_CLIENT_SECRET=
FACEBOOK_CLIENT_ID=
FACEBOOK_CLIENT_SECRET=
APPLE_CLIENT_ID=
APPLE_CLIENT_SECRET=
```

Redirect URIs: `{APP_URL}/auth/{provider}/callback`

## Dealer API

1. Register as company → complete onboarding
2. Settings → Generate API key
3. Use `Authorization: Bearer ac_...` or `X-API-Key: ac_...`
4. Docs: `/docs/api` and `/docs/openapi.yaml`

## Payments, invoices and VAT

Money enters the site in one place: a balance top-up. That is when the invoice is issued. Spending the balance never makes another invoice.

| Step | What happens |
| --- | --- |
| Card | Stripe Checkout → balance credited → numbered invoice by email |
| Bank transfer | Pro forma with transfer details → money arrives → balance credited → invoice by email |
| Refund | Admin → Packages → Invoices and payments → open the invoice. Only within 14 days of the payment (`withdrawal_days` in `config/invoicing.php`) and only unspent money, all or part. The credit note is automatic |
| Withdrawal | Private sellers have 14 days and an online button under Payment history. An admin sends the money with one click |

**Before the first real payment**

1. Admin → Packages → Company and VAT: fill in the company details, the e-shop number from the NRA (RF…) and the virtual POS number. With a live Stripe key, card top-ups stay closed until these are filled in.
2. Stripe → Payment methods: turn on *Bank transfers*. Or choose *To our own bank account* in the same admin page and confirm transfers by hand.
3. Stripe → Webhooks → `{APP_URL}/api/stripe/webhook` with these events: `checkout.session.completed`, `checkout.session.async_payment_succeeded`, `checkout.session.async_payment_failed`, `checkout.session.expired`, `payment_intent.succeeded`, `payment_intent.partially_funded`, `cash_balance.funds_available`, `charge.refunded`, `refund.failed`, `charge.dispute.created`, `charge.dispute.closed`, `payout.paid`.
4. The scheduler must run: it sends the monthly package and closes unpaid pro formas.

**VAT** is off by default (invoices carry чл. 113, ал. 9 ЗДДС). The switch has a start date. The page shows the year's turnover against the legal limit, which is in `config/invoicing.php` and has to be checked every January.

**Test payments** (Stripe test keys) get numbers that start with `T`, a stamp on the PDF, and never enter the real package or the turnover. While the test key is set, the admin totals show the test payments with a notice. With a live key they show only real ones.

**Missed webhooks**: `wallet:check-stripe` runs every hour and finishes top-ups that Stripe took but the site never heard about. The button *Check in Stripe* on the invoices page does the same at once and also looks at canceled orders. Payouts that were started by hand in Stripe are saved without a fee, because Stripe does not break them down.

**Monthly package**: PDFs, sales journal (CSV for Bulgarian Excel), balances by customer, Stripe payouts, and the NRA audit file (Annex 38 of Ordinance N-18). The accountant uploads the audit file by the 15th. It follows the published field list but has not been checked against the NRA's own schema yet.

| Setting in `.env` | Meaning |
| --- | --- |
| `STRIPE_BANK_TRANSFER_COUNTRY` | Country of the IBAN Stripe gives: DE, FR, IE or NL (default IE) |
| `NRA_CARD_PAYMENT_CODE` | Payment code for card sales in the audit file (default 4) |
| `NRA_PAYMENT_PROCESSOR` | Name of the payment processor in the audit file |

Code: `app/Services/Wallet` (top-ups, refunds, Stripe), `app/Services/Accounting` (documents, export, VAT turnover), tests in `BillingTest` and `WalletAccountingTest`.

## Deleting an account

`App\Services\AccountDeletion` does it for the website (`/account/delete`) and the app (`DELETE /api/app/account`). `/account/delete` also works without signing in first, because Google Play asks for such an address.

- The person confirms with a code sent by email, or with the password if the account has one (the app review accounts).
- Ads, photos, chats, bids, the company and personal details are deleted at once. Open auctions are ended and the bidders get an email.
- A private top-up from the last 14 days becomes a normal withdrawal, which an admin confirms in Billing. Any other balance is written off as `account_deleted`.
- Invoices and wallet records stay. Then the `users` row stays too, emptied and locked (`account_deleted_at`). Without such records the row is deleted.
- Admin accounts can't be deleted this way.

A new table with personal data must be added to `AccountDeletion`, and to `AccountData`, which makes the "Download my data" file.

## Catalog data

Brands/models and features are seeded from `database/data/`. Extend `CatalogSeeder` or add JSON importers for a full mobile.bg-scale catalog.

## Project structure

```
app/
  Enums/           AccountType, ListingStatus
  Http/Controllers/  Web + Api
  Models/          User, Company, Listing, VehicleBrand, VehicleModel, ...
  Services/        ListingSearchService
database/
  data/            regions.json, vehicle_features.json
  seeders/         CatalogSeeder, DemoSeeder
lang/bg|en/        UI strings
resources/views/   Blade + Alpine.js + Tailwind 4
routes/api.php     Dealer API v1
```

## Laravel Cloud deploy

`public/build` is committed so deploys work even before frontend build commands are configured. For the proper setup, add these **Build commands** in your environment → Settings → Deployments:

```bash
composer install --no-dev
npm ci
npm run build
php artisan config:cache
php artisan route:cache
php artisan view:cache
```

**Deploy commands:**

```bash
php artisan migrate --force
```

After that works, you can add `/public/build` back to `.gitignore` and let Cloud build assets on each deploy.

### Images and uploads (important)

Laravel Cloud uses an **ephemeral filesystem** — files in `storage/app/public` are **wiped on every deploy**. `php artisan storage:link` only recreates the symlink; it does not bring files back.

For listing photos, avatars, and company logos to survive deploys:

1. In Laravel Cloud → your environment → **Add bucket** → **Laravel Object Storage**
2. Choose **Public** visibility and set disk name to `public` (or leave default — the app switches the `public` disk to S3 when `AWS_BUCKET` is set)
3. Redeploy — Cloud injects `AWS_*` env vars automatically
4. Re-import listings or upload existing files from `storage/app/public/` via the bucket credentials (Cyberduck, etc.)

Locally, leave `AWS_BUCKET` empty and files stay on disk under `storage/app/public`.

Do **not** put `php artisan storage:link` in deploy commands — Cloud docs say it will not persist.

## Performance & SEO

- System font stack (no webfont downloads)
- CSS in `<head>`, JS deferred at end of `<body>`
- Lazy-loaded listing images with explicit dimensions (CLS-safe)
- SVG favicon (~450B) + PNG fallbacks
- Compact JSON-LD, `/sitemap.xml`, `robots.txt`
- Production: run `php artisan config:cache && php artisan route:cache && php artisan view:cache`

Regenerate raster icons after logo changes: `php scripts/generate-icons.php`

## Demo data

After seeding:
- Company demo: iCar (Porsche Cayenne listing)
- Private demo: BMW X3 listing
- 28+ brands with hierarchical BMW models