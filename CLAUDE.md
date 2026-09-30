# CLAUDE.md

## Project

Hotel PMS (property management system) for **one hotel**, connected to Booking.com, Expedia, Airbnb and other OTAs through the **Channex** channel manager (REST/JSON API).

- Full requirements: see the PRD (Hotel PMS — Product Requirements Document, Version 1). Requirement IDs (FR-x.y, IR-x.y, NFR-x) come from it; reference them in commits and PRs.
- Current release: **Version 1** only. Do not build version 2–4 features (see "Out of scope").

## Tech stack

- **Framework:** Laravel 13 (requires PHP 8.3 or newer)
- **Database:** PostgreSQL
  - Use `numeric` / `decimal` columns for money, `jsonb` for raw Channex payloads, `daterange` for stays.
  - Enable the `btree_gist` extension for the overlapping-stay exclusion constraint (see rule 8).
- **Queues:** Laravel queues (database or Redis driver). Channex jobs run on their own `channex` queue.
- **Scheduler:** Laravel scheduler for the Channex feed check (every 15 minutes) and nightly full sync.
- **Frontend:** Inertia v2 + React 18, using the KadiFasta admin template: a plain-CSS design system in `hotel-pms/resources/css/admin.css` (Tailwind is imported only for its preflight reset)
- **Tests:** PHPUnit (`php artisan test`) on the PostgreSQL database `hotel_pms_test`; JS formatter tests with `npm run test:js`
- **Code style:** Laravel Pint
- **Hosting:** cloud, HTTPS on the hotel's own domain

### Environment variables

```dotenv
DB_CONNECTION=pgsql
CHANNEX_API_URL=https://staging.channex.io/api/v1   # production: https://secure.channex.io/api/v1
CHANNEX_API_KEY=
CHANNEX_WEBHOOK_SECRET=
CHANNEX_PROPERTY_ID=
```

Never commit `.env`. Read Channex settings only through `config/services.php`.

The Channex docs name only the staging host. The production host above is unconfirmed: get it from Channex when certification is passed.

## Commands

Run all commands from `hotel-pms/` (the Laravel app).

```bash
# install
composer install
npm install
cp .env.example .env && php artisan key:generate

# database
php artisan migrate --seed
php artisan migrate:fresh --seed        # local only: rebuild from scratch

# run locally
composer run dev                        # or: php artisan serve

# background workers
php artisan queue:work --queue=channex,default
php artisan schedule:work               # runs the feed check and nightly sync locally

# quality
php artisan test                        # needs the hotel_pms_test database; agents: prefix PAO_DISABLE=1 for plain output
npm run test:js
npm run build
./vendor/bin/pint
```

## Core domain rules (never break these)

1. **Availability is calculated, never typed in.** Available = rooms − booked − blocked, per room type per date. The PMS is the single source of truth.
2. **Every table has `hotel_id`.** Even with one hotel, all queries are scoped by hotel. This allows multiple hotels in version 4 without a rebuild. Exempt: `hotels` itself and the framework tables `migrations`, `cache`, `cache_locks`, `jobs`, `job_batches`, `failed_jobs`, `sessions`, `password_reset_tokens` and `staff_invitation_tokens` (SchemaTest checks this list).
3. **Money:** store as exact decimals with a currency code. Never use floats.
4. **Dates:** stay dates (arrival, departure, nightly rates) use the hotel's time zone; timestamps are stored in UTC.
5. **No card data.** Never store, log or display full card numbers or security codes. Strip card data from any Channex payload before saving it.
6. **Payments, invoices and cancellations are never deleted.** Corrections are made by reversal with a reason, and every change is written to the activity log.
7. **Permissions are checked on the server** for every action, not only hidden in the UI.
8. **No overbooking.** Booking creation and availability changes run inside database transactions with row locking (`lockForUpdate`), so two requests cannot sell the last room. In addition, a PostgreSQL exclusion constraint on assigned rooms (`room_id` + stay `daterange`, using `btree_gist`) stops two overlapping stays in the same room even if application code fails.

## Channex integration rules

- Use **staging** (staging.channex.io) for all development and tests. Production only after Channex certification.
- API key goes in the `user-api-key` header, is read from environment variables, and never reaches the browser or logs.
- Store the Channex ID next to every property, room type and rate plan in the PMS.
- **Outgoing (rates, availability, restrictions):**
  - Every change is written to a **sync queue** and sent by a background worker with automatic retries. Never call Channex inside a web request.
  - Batch changes into date ranges; respect Channex rate limits.
  - Support a **full sync of at least 365 days** (first connection, admin button, nightly job).
- **Incoming (bookings):**
  - Webhook endpoint: HTTPS, verify `X-Channex-Webhook-Secret`, return 200 OK quickly, then process in the background.
  - The webhook carries only a revision ID: fetch `GET /api/v1/booking_revisions/:id`, save the booking, update availability, then **acknowledge** the revision.
  - Every 15–20 minutes, check the booking revisions feed for unacknowledged revisions as a backup.
  - Processing must be **idempotent**: the same revision twice = one booking.
  - OTA bookings are read-only for dates and price in the PMS; changes come from the OTA.
- **Payment fields** from each booking: `payment_collect` (`ota` / `property` / null → treat null as hotel collects), `payment_type`, `ota_commission` (Booking.com and Airbnb only). Map them to PMS payment status.
- Log every message sent and received in the sync log; alert the admin on repeated failures or unmapped rooms/rates.
- Docs: https://docs.channex.io/

## Code conventions

- Keep the Channex integration in **one module** (client, queue jobs, webhook handler, mappers) so it can be tested and replaced in isolation.
- Business logic (pricing, availability, billing) lives in services, not in controllers or UI components.
- Validate all input on the server.
- All user-facing text goes through translation files (English first; more languages later).
- Small, focused commits referencing requirement IDs, e.g. `FR-4.2: receive OTA bookings from Channex`.

## Testing

Automated tests are required for:

- Price calculation (seasonal, weekend, derived rates, taxes, extras)
- Availability calculation and overbooking prevention (including concurrent bookings for the last room)
- Folio totals, payments, reversals and balances
- Channex: webhook handling, revision fetch/save/ack, idempotency, feed backup, queue retries, payment field mapping

Use recorded Channex staging responses as fixtures; never hit production in tests.

## Out of scope for version 1 (do not build)

- Self-service booking engine and online payment gateway (version 2)
- Restaurant/bar point of sale (version 3)
- Dynamic pricing, multiple hotels, online check-in, door lock and accounting integrations (version 4)
- OTA guest messaging and reviews
- Data import from other systems

## Glossary

- **ARI:** availability, rates and inventory sent to OTAs
- **Folio:** a guest's bill for one booking
- **Mapping:** linking PMS room types/rate plans to OTA rooms/rates in Channex
- **OTA:** online travel agency (Booking.com, Expedia, Airbnb…)
- **VCC:** virtual credit card an OTA uses to pay the hotel
- **ADR / RevPAR:** room revenue ÷ rooms sold / room revenue ÷ rooms available
